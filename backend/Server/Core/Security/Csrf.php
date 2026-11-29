<?php

namespace Core\Security;

use Core\System\Config;

/**
 * Class Csrf
 *
 * Origin check + CORS headers. Browser requests must come from an origin
 * listed in CORS_ALLOWED_ORIGINS (.env). Requests without an Origin header
 * (Postman, curl, server-to-server) are allowed; they still need a token.
 *
 * @package Core\Security
 */
class Csrf
{
    private Config $Config;

    public function __construct()
    {
        $this->Config = new Config();
    }

    /**
     * Set Access-Control-Allow-Origin header
     *
     * @return bool False if the origin is not allowed
     */
    public function setAccessControlAllowOrigin(): bool
    {
        $origin = $_SERVER['HTTP_ORIGIN'] ?? null;

        if ($origin !== null) {
            if (!in_array($origin, $this->Config->allowedOrigins(), true)) {
                return false;
            }

            header("Access-Control-Allow-Origin: $origin");
            header('Access-Control-Allow-Credentials: true');
            header('Access-Control-Max-Age: 3600');
            header('Vary: Origin');
        }

        // Preflight
        if (strtoupper($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
            header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
            header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
            http_response_code(204);
            exit(0);
        }

        return true;
    }
}
