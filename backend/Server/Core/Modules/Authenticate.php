<?php

namespace Core\Modules;

use Core\Helpers\ActivityLog;
use Core\Helpers\Settings;
use Core\Security\JWToken;
use Core\Security\Permissions;
use Core\System\Main;

/**
 * Class Authenticate
 *
 *   POST   /authenticate  Login (public)
 *   GET    /authenticate  Current user profile + permissions
 *   DELETE /authenticate  Logout (revokes current access token and given refresh token)
 *
 * @package Core\Modules
 */
class Authenticate extends Main implements ModuleInterface
{
    const GET_PERMISSION_ALIAS = '*';
    const POST_PERMISSION_ALIAS = null;   // public route (see Api::PUBLIC_ROUTES)
    const PUT_PERMISSION_ALIAS = null;
    const DELETE_PERMISSION_ALIAS = '*';
    const FILE_UPLOAD_PERMISSION_ALIAS = null;

    /**
     * Used when the username does not exist, so the response time
     * matches a real password check (prevents username guessing).
     */
    private const DUMMY_HASH = '$2y$12$0M6pM9LECbu5.tkt7rD6CuirgVbZtb4IucHsq9paCBgG7kaWYO1aW';

    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Current user profile
     *
     * @inheritDoc
     */
    public function httpGet(array $payload)
    {
        $profile = $this->getProfile((int)$this->auth('user_id'));

        if ($profile === null) {
            return $this->Messages->jsonErrorInvalidToken();
        }

        return $this->Messages->jsonSuccessResponse($profile);
    }

    /**
     * Login
     *
     * Payload: { username, password, client?: 'web'|'mobile', device_name? }
     *
     * @inheritDoc
     */
    public function httpPost(array $payload)
    {
        $payload = $this->trimPayload($payload);

        $missing = $this->missingFields($payload, ['username', 'password']);
        if ($missing) {
            return $this->Messages->jsonErrorMissingParameters(implode(', ', $missing));
        }

        $Settings = new Settings();
        $max_attempts = $Settings->get('max_login_attempts', 5);
        $lockout_minutes = $Settings->get('lockout_minutes', 15);

        $username = strtolower((string)$payload['username']);
        $ip = $this->clientIp();

        // 1. Throttle by IP (covers guessing many usernames)
        $this->db->where('ip_address', $ip);
        $this->db->where('is_success', 0);
        $this->db->where('attempted_at > NOW() - INTERVAL ? MINUTE', [$lockout_minutes]);
        $ip_failures = $this->db->getValue('tbl_login_attempts', 'COUNT(*)');

        if ((int)$ip_failures >= $max_attempts * 4) {
            return $this->Messages->jsonErrorTooManyAttempts();
        }

        // 2. Find user
        $this->db->where('username', $username);
        $this->db->where('deleted_at', null, 'IS');
        $user = $this->db->getOne('tbl_users', '
            id, username, password_hash, is_active, failed_attempts, locked_until,
            locked_until > NOW() AS is_locked,
            CEIL(TIMESTAMPDIFF(SECOND, NOW(), locked_until) / 60) AS locked_minutes
        ');

        if ($this->hasDbError()) {
            return $this->Messages->jsonInternalError();
        }

        if (empty($user)) {
            password_verify((string)$payload['password'], self::DUMMY_HASH);
            $this->recordAttempt($username, false);
            return $this->Messages->jsonErrorInvalidCredentials();
        }

        // 3. Locked?
        if ((int)$user['is_locked'] === 1) {
            $this->recordAttempt($username, false);
            return $this->Messages->jsonErrorAccountLocked(max(1, (int)$user['locked_minutes']));
        }

        // 4. Wrong password -> count, lock when limit reached
        if (!password_verify((string)$payload['password'], $user['password_hash'])) {
            $failed = (int)$user['failed_attempts'] + 1;

            $this->db->where('id', $user['id']);

            if ($failed >= $max_attempts) {
                $this->db->update('tbl_users', [
                    'failed_attempts' => 0,
                    'locked_until' => $this->db->now("+{$lockout_minutes}m"),
                ]);
                (new ActivityLog())->log('lockout', 'user', (int)$user['id'], 'Account locked after failed logins', null, null, (int)$user['id']);
            } else {
                $this->db->update('tbl_users', ['failed_attempts' => $failed]);
            }

            $this->recordAttempt($username, false);
            return $this->Messages->jsonErrorInvalidCredentials();
        }

        // 5. Correct password but deactivated (only revealed after a correct password)
        if ((int)$user['is_active'] !== 1) {
            $this->recordAttempt($username, false);
            return $this->Messages->jsonErrorAccountInactive();
        }

        // 6. Success
        $new_hash = password_needs_rehash($user['password_hash'], PASSWORD_BCRYPT, ['cost' => 12])
            ? password_hash((string)$payload['password'], PASSWORD_BCRYPT, ['cost' => 12])
            : $user['password_hash'];

        $this->db->where('id', $user['id']);
        $this->db->update('tbl_users', [
            'failed_attempts' => 0,
            'locked_until' => null,
            'last_login_at' => $this->db->now(),
            'password_hash' => $new_hash,
        ]);

        $tokens = (new JWToken())->issueTokenPair(
            $user,
            ($payload['client'] ?? 'web') === 'mobile' ? 'mobile' : 'web',
            $payload['device_name'] ?? null
        );

        $this->recordAttempt($username, true);
        (new ActivityLog())->log('login', 'user', (int)$user['id'], 'User logged in', null, null, (int)$user['id']);

        return $this->Messages->jsonSuccessLogin(array_merge($tokens, [
            'user' => $this->getProfile((int)$user['id']),
        ]));
    }

    /**
     * @inheritDoc
     */
    public function httpPut($identity, array $payload)
    {
        return $this->Messages->jsonErrorRequestMethodNotServed();
    }

    /**
     * Logout
     *
     * Payload (optional): { refresh_token }
     *
     * @inheritDoc
     */
    public function httpDel($identity, array $payload)
    {
        $JWToken = new JWToken();
        $JWToken->revokeTokenById((int)$this->auth('token_id'));

        if (!empty($payload['refresh_token'])) {
            $JWToken->revokeRefreshToken((int)$this->auth('user_id'), (string)$payload['refresh_token']);
        }

        (new ActivityLog())->log('logout', 'user', (int)$this->auth('user_id'), 'User logged out');

        return $this->Messages->jsonSuccessLogout();
    }

    /**
     * @inheritDoc
     */
    public function httpFileUpload($identity, array $payload)
    {
        return $this->Messages->jsonErrorRequestMethodNotServed();
    }

    /**
     * Profile returned on login and GET /authenticate
     *
     * @param int $user_id
     * @return array|null
     */
    public function getProfile(int $user_id): ?array
    {
        $this->db->join('tbl_roles r', 'r.id = u.role_id');
        $this->db->join('tbl_employees e', 'e.id = u.employee_id', 'LEFT');
        $this->db->join('tbl_departments d', 'd.id = e.department_id', 'LEFT');
        $this->db->where('u.id', $user_id);
        $this->db->where('u.deleted_at', null, 'IS');

        $profile = $this->db->getOne('tbl_users u', "
            u.id, u.username, u.employee_id, u.must_change_password, u.last_login_at,
            TRIM(CONCAT_WS(' ', e.first_name, e.middle_name, e.last_name, e.suffix)) AS full_name,
            e.email, e.position, e.department_id, d.department_name,
            r.id AS role_id, r.role_code, r.role_name, r.data_scope
        ");

        if (empty($profile)) {
            return null;
        }

        if ($profile['full_name'] === '') {
            $profile['full_name'] = $profile['username'];
        }

        $profile['must_change_password'] = (bool)$profile['must_change_password'];
        if ($profile['role_code'] === 'super_admin') {
            $this->db->orderBy('module', 'ASC');
            $this->db->orderBy('permission_code', 'ASC');
            $profile['permissions'] = $this->db->getValue('tbl_permissions', 'permission_code', null) ?: [];
        } else {
            $profile['permissions'] = (new Permissions())->getPermissions((int)$profile['role_id']);
        }

        return $profile;
    }

    /**
     * Save login attempt for throttling
     */
    private function recordAttempt(string $username, bool $success): void
    {
        $this->db->insert('tbl_login_attempts', [
            'username' => substr($username, 0, 60),
            'ip_address' => $this->clientIp(),
            'is_success' => $success ? 1 : 0,
        ]);
    }
}
