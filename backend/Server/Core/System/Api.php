<?php

namespace Core\System;

use Core\Security\Csrf;
use Core\Security\JWToken;
use Core\Security\Logger;
use Core\Security\Permissions;

/**
 * Class Api
 *
 * Routes every request:  /{module}/{identity?}
 *   GET    /employees        -> Employees::httpGet($_GET)
 *   GET    /employees/5      -> Employees::httpGet(['id' => 5] + $_GET)
 *   POST   /employees        -> Employees::httpPost($payload)   (multipart -> httpFileUpload)
 *   PUT    /employees/5      -> Employees::httpPut(5, $payload)
 *   DELETE /employees/5      -> Employees::httpDel(5, $payload)
 *
 * Each module declares one permission alias per method, e.g.
 *   const GET_PERMISSION_ALIAS = 'employee.view';
 *   null  -> method not served
 *   '*'   -> any logged-in user
 *
 * @package Core\System
 */
class Api
{
    /**
     * Module methods reachable without a token
     */
    private const PUBLIC_ROUTES = [
        'authenticate' => ['httpPost'],
        'refreshToken' => ['httpPost'],
    ];

    private const METHOD_ALIASES = [
        'httpGet' => 'GET_PERMISSION_ALIAS',
        'httpPost' => 'POST_PERMISSION_ALIAS',
        'httpPut' => 'PUT_PERMISSION_ALIAS',
        'httpDel' => 'DELETE_PERMISSION_ALIAS',
        'httpFileUpload' => 'FILE_UPLOAD_PERMISSION_ALIAS',
    ];

    private Messages $Messages;

    protected Logger $Logger;

    /**
     * Api constructor.
     */
    public function __construct()
    {
        $this->Messages = new Messages();
        $this->Logger = new Logger();

        // CORS / origin check (also answers OPTIONS preflight)
        if (!(new Csrf())->setAccessControlAllowOrigin()) {
            exit($this->terminate($this->Messages->jsonErrorCSRFDetected()));
        }
    }

    /**
     * Handle incoming request(s)
     *
     * @return string
     */
    public function handleIncomingRequests()
    {
        $URI = $this->parseUrl();

        // Health check: GET /
        if (empty($URI['module'])) {
            try {
                return $this->terminate((new Main())->db->ping()
                    ? $this->Messages->jsonPing()
                    : $this->Messages->jsonFailedPing());
            } catch (\Throwable $e) {
                return $this->terminate($this->Messages->jsonFailedPing());
            }
        }

        $method = $this->resolveMethod();

        if ($method === null) {
            return $this->terminate($this->Messages->jsonErrorRequestMethodNotServed());
        }

        // Public routes skip token validation
        $is_public = in_array($method, self::PUBLIC_ROUTES[$URI['module']] ?? [], true);

        if (!$is_public) {
            $JWToken = new JWToken();
            $user = $JWToken->validateToken($JWToken->getBearerToken());

            if ($user === null) {
                return $this->terminate($this->Messages->jsonErrorInvalidToken());
            }

            Main::setAuth($user);
        }

        return $this->terminate($this->validateApiRequests($URI, $method, $is_public));
    }

    /**
     * Parse URL into [module, identity]
     *
     * Works both under a sub-folder (http://localhost/AMS/.../backend/authenticate)
     * and on its own port (http://localhost:8081/authenticate).
     *
     * @return array
     */
    public function parseUrl(): array
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');

        if ($base !== '' && str_starts_with($path, $base)) {
            $path = substr($path, strlen($base));
        }

        $segments = array_values(array_filter(explode('/', $path), 'strlen'));

        if (($segments[0] ?? null) === 'index.php') {
            array_shift($segments);
        }

        return [
            'module' => $segments[0] ?? null,
            'identity' => isset($segments[1]) ? urldecode($segments[1]) : null,
        ];
    }

    /**
     * Map HTTP verb to module method
     *
     * @return string|null
     */
    private function resolveMethod(): ?string
    {
        switch (strtoupper($_SERVER['REQUEST_METHOD'] ?? '')) {
            case 'GET':
                return 'httpGet';
            case 'POST':
                return str_contains(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data')
                    ? 'httpFileUpload'
                    : 'httpPost';
            case 'PUT':
            case 'PATCH':
                return 'httpPut';
            case 'DELETE':
                return 'httpDel';
            default:
                return null;
        }
    }

    /**
     * Validate API Request
     *
     * Checks the module exists, serves this method, and that the
     * user holds the module's permission alias.
     *
     * @param array $URI
     * @param string $method
     * @param bool $is_public
     * @return false|string
     */
    public function validateApiRequests(array $URI, string $method, bool $is_public)
    {
        // Only allow safe module names (letters/numbers)
        if (!preg_match('/^[a-zA-Z][a-zA-Z0-9]*$/', $URI['module'])) {
            return $this->Messages->jsonErrorModuleNotExist($URI);
        }

        $module_path = 'Core\\Modules\\' . ucfirst($URI['module']);

        if (!class_exists($module_path) || !method_exists($module_path, $method)) {
            return $this->Messages->jsonErrorModuleNotExist($URI);
        }

        $alias_constant = "$module_path::" . self::METHOD_ALIASES[$method];
        $alias = defined($alias_constant) ? constant($alias_constant) : null;

        // Module does not serve this method
        if ($alias === null && !$is_public) {
            return $this->Messages->jsonErrorRequestMethodNotServed();
        }

        // Permission check ('*' = any logged-in user)
        if (!$is_public && $alias !== '*') {
            if (!(new Permissions())->checkPermission($alias)) {
                return $this->Messages->jsonErrorForbidden($alias);
            }
        }

        $URIClass = new $module_path();
        $payload = $this->parseContentReceived();

        switch ($method) {
            case 'httpGet':
                $query = $_GET;

                if ($URI['identity'] !== null) {
                    $query['id'] = $URI['identity'];
                }

                return $URIClass->httpGet($query);

            case 'httpPost':
                return $URIClass->httpPost($payload);

            default:
                // PUT / DELETE / FILE UPLOAD need an identity, except Authenticate logout
                if ($URI['identity'] === null && !($URI['module'] === 'authenticate' && $method === 'httpDel')) {
                    return $this->Messages->jsonErrorInvalidParameters('identity not set.');
                }

                return $URIClass->$method($URI['identity'], $payload);
        }
    }

    /**
     * Parse content received
     *
     * @return array
     */
    public function parseContentReceived(): array
    {
        $content_type = strtolower($_SERVER['CONTENT_TYPE'] ?? '');

        if (str_contains($content_type, 'multipart/form-data')) {
            return ['payload' => $_POST, 'form_data' => $_FILES];
        }

        if (str_contains($content_type, 'application/json')) {
            $decoded = json_decode(file_get_contents('php://input'), true);
            return is_array($decoded) ? $decoded : [];
        }

        return [];
    }

    /**
     * Bounce JSON response back up to the entry point
     *
     * @param mixed $response
     * @param string $content_type
     * @return string
     */
    public function terminate($response = '', string $content_type = 'application/json')
    {
        header('Content-Type: ' . $content_type);

        return (string)$response;
    }
}
