<?php

namespace Core\Security;

use Core\Helpers\Settings;
use Core\System\Main;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;

/**
 * Class JWToken
 *
 * Access token  = short-lived JWT (HS256) whose jti is stored hashed in
 *                 tbl_user_tokens, so it can be revoked on logout.
 * Refresh token = random string, stored hashed, rotated on every use.
 *
 * Stateless (no PHP session), so it works for both web and mobile.
 *
 * @package Core\Security
 */
class JWToken extends Main
{
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Issue an access + refresh token pair
     *
     * @param array $user Row from tbl_users (needs id)
     * @param string $client web|mobile
     * @param string|null $device_name
     * @return array{access_token: string, refresh_token: string, token_type: string, expires_in: int}
     */
    public function issueTokenPair(array $user, string $client = 'web', ?string $device_name = null): array
    {
        $Settings = new Settings();
        $access_ttl = $Settings->get('access_token_ttl_minutes', 60) * 60;
        $refresh_ttl = $Settings->get('refresh_token_ttl_days', 7) * 86400;

        $now = time();
        $jti = bin2hex(random_bytes(16));

        $access_token = JWT::encode([
            'iss' => $_SERVER['HTTP_HOST'] ?? 'assetflow',
            'iat' => $now,
            'nbf' => $now - 1,
            'exp' => $now + $access_ttl,
            'jti' => $jti,
            'sub' => (int)$user['id'],
        ], $this->Config->secretKey(), 'HS256');

        $refresh_token = bin2hex(random_bytes(32));

        $this->storeToken((int)$user['id'], $jti, 'access', $client, $device_name, $now + $access_ttl);
        $this->storeToken((int)$user['id'], $refresh_token, 'refresh', $client, $device_name, $now + $refresh_ttl);

        return [
            'access_token' => $access_token,
            'refresh_token' => $refresh_token,
            'token_type' => 'Bearer',
            'expires_in' => $access_ttl,
        ];
    }

    /**
     * Save hashed token
     */
    private function storeToken(int $user_id, string $raw, string $type, string $client, ?string $device_name, int $expires_at): void
    {
        $this->db->insert('tbl_user_tokens', [
            'user_id' => $user_id,
            'token_hash' => hash('sha256', $raw),
            'token_type' => $type,
            'client' => in_array($client, ['web', 'mobile'], true) ? $client : 'web',
            'device_name' => $device_name ? substr($device_name, 0, 120) : null,
            'ip_address' => $this->clientIp(),
            'user_agent' => $this->userAgent(),
            'expires_at' => date('Y-m-d H:i:s', $expires_at),
        ]);
    }

    /**
     * Validate access token
     *
     * @param string|null $bearer_token
     * @return array|null Auth context, or null if invalid/expired/revoked
     */
    public function validateToken(?string $bearer_token): ?array
    {
        if (empty($bearer_token)) {
            return null;
        }

        try {
            $claims = JWT::decode($bearer_token, new Key($this->Config->secretKey(), 'HS256'));
        } catch (\Throwable $e) {
            return null;
        }

        if (empty($claims->jti) || empty($claims->sub)) {
            return null;
        }

        $this->db->join('tbl_users u', 'u.id = t.user_id');
        $this->db->join('tbl_roles r', 'r.id = u.role_id');
        $this->db->join('tbl_employees e', 'e.id = u.employee_id', 'LEFT');
        $this->db->where('t.token_hash', hash('sha256', $claims->jti));
        $this->db->where('t.token_type', 'access');
        $this->db->where('t.user_id', (int)$claims->sub);
        $this->db->where('t.revoked_at', null, 'IS');
        $this->db->where('t.expires_at > NOW()');
        $this->db->where('u.is_active', 1);
        $this->db->where('u.deleted_at', null, 'IS');

        $user = $this->db->getOne('tbl_user_tokens t', '
            t.id AS token_id, u.id AS user_id, u.employee_id, u.username, u.role_id,
            r.role_code, r.data_scope, e.department_id
        ');

        if ($this->hasDbError() || empty($user)) {
            return null;
        }

        return $user;
    }

    /**
     * Rotate a refresh token: revoke it and issue a new pair.
     * A revoked token being reused means it leaked, so all the
     * user's tokens are revoked.
     *
     * @param string $refresh_token
     * @return array|null [user row, token pair] or null if invalid
     */
    public function rotateRefreshToken(string $refresh_token): ?array
    {
        $this->db->join('tbl_users u', 'u.id = t.user_id');
        $this->db->where('t.token_hash', hash('sha256', $refresh_token));
        $this->db->where('t.token_type', 'refresh');

        $token = $this->db->getOne('tbl_user_tokens t', '
            t.id, t.user_id, t.client, t.device_name, t.revoked_at,
            t.expires_at > NOW() AS is_valid, u.is_active, u.deleted_at
        ');

        if (empty($token)) {
            return null;
        }

        if ($token['revoked_at'] !== null) {
            $this->Logger->logWarning('[JWTOKEN] Revoked refresh token reused. Revoking all tokens.', ['user_id' => $token['user_id']]);
            $this->revokeAllUserTokens((int)$token['user_id']);
            return null;
        }

        if (!$token['is_valid'] || !$token['is_active'] || $token['deleted_at'] !== null) {
            return null;
        }

        $this->db->where('id', $token['id']);
        $this->db->update('tbl_user_tokens', ['revoked_at' => $this->db->now()]);

        $pair = $this->issueTokenPair(['id' => $token['user_id']], $token['client'], $token['device_name']);

        return ['user_id' => (int)$token['user_id'], 'tokens' => $pair];
    }

    /**
     * Revoke one token by id
     */
    public function revokeTokenById(int $token_id): void
    {
        $this->db->where('id', $token_id);
        $this->db->where('revoked_at', null, 'IS');
        $this->db->update('tbl_user_tokens', ['revoked_at' => $this->db->now()]);
    }

    /**
     * Revoke a raw refresh token owned by the user
     */
    public function revokeRefreshToken(int $user_id, string $refresh_token): void
    {
        $this->db->where('user_id', $user_id);
        $this->db->where('token_hash', hash('sha256', $refresh_token));
        $this->db->where('token_type', 'refresh');
        $this->db->where('revoked_at', null, 'IS');
        $this->db->update('tbl_user_tokens', ['revoked_at' => $this->db->now()]);
    }

    /**
     * Revoke every active token of a user (password change, deactivation, token theft)
     */
    public function revokeAllUserTokens(int $user_id, ?int $except_token_id = null): void
    {
        $this->db->where('user_id', $user_id);
        $this->db->where('revoked_at', null, 'IS');

        if ($except_token_id !== null) {
            $this->db->where('id', $except_token_id, '<>');
        }

        $this->db->update('tbl_user_tokens', ['revoked_at' => $this->db->now()]);
    }

    /**
     * Get access token from header
     *
     * @return string|null
     */
    public function getBearerToken(): ?string
    {
        $header = trim((string)$this->getAuthorizationHeader());

        if ($header !== '' && preg_match('/Bearer\s(\S+)/', $header, $matches)) {
            return $matches[1];
        }

        return null;
    }

    /**
     * Get authorization header (Apache, Nginx/FastCGI, built-in server)
     *
     * @return string|null
     */
    public function getAuthorizationHeader(): ?string
    {
        if (isset($_SERVER['Authorization'])) {
            return trim($_SERVER['Authorization']);
        }

        if (isset($_SERVER['HTTP_AUTHORIZATION'])) {
            return trim($_SERVER['HTTP_AUTHORIZATION']);
        }

        if (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
            return trim($_SERVER['REDIRECT_HTTP_AUTHORIZATION']);
        }

        if (function_exists('apache_request_headers')) {
            $headers = array_change_key_case(apache_request_headers(), CASE_LOWER);
            return isset($headers['authorization']) ? trim($headers['authorization']) : null;
        }

        return null;
    }
}
