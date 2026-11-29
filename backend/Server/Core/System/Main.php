<?php

namespace Core\System;

use Core\Security\Logger;
use MysqliDb;

/**
 * Class Main
 *
 * Base class for every module, helper and security class.
 * Queries use the MysqliDb builder (ThingEngineer):
 *   $this->db->where('id', $id);
 *   $user = $this->db->getOne('tbl_users');
 *
 * @package Core\System
 */
class Main
{
    /**
     * Shared DB connection (one per request)
     *
     * @var MysqliDb|null
     */
    private static ?MysqliDb $connection = null;

    /**
     * Authenticated user for this request (set by Api after token check)
     *
     * Keys: user_id, employee_id, username, role_id, role_code,
     *       data_scope, department_id, token_id
     *
     * @var array|null
     */
    protected static ?array $auth = null;

    public ?MysqliDb $db = null;

    protected Config $Config;

    protected Messages $Messages;

    protected Logger $Logger;

    /**
     * Main constructor.
     *
     * @param bool $initialize_db
     */
    public function __construct(bool $initialize_db = true)
    {
        $this->Config = new Config();
        $this->Messages = new Messages();
        $this->Logger = new Logger();

        if ($initialize_db) {
            if (self::$connection === null) {
                self::$connection = new MysqliDb($this->Config->dbConnection());

                // Keep MySQL NOW() in the same timezone as PHP (APP_TIMEZONE)
                self::$connection->rawQuery('SET time_zone = ?', [date('P')]);
            }

            $this->db = self::$connection;
        }
    }

    /**
     * Set authenticated user (called by Api)
     *
     * @param array|null $user
     * @return void
     */
    public static function setAuth(?array $user): void
    {
        self::$auth = $user;
    }

    /**
     * Get authenticated user, or one field of it
     *
     * @param string|null $key
     * @return mixed
     */
    public function auth(?string $key = null)
    {
        if ($key === null) {
            return self::$auth;
        }

        return self::$auth[$key] ?? null;
    }

    /**
     * Trim payload recursively; empty strings become null
     *
     * @param mixed $payload
     * @return mixed
     */
    public function trimPayload($payload)
    {
        if (is_array($payload)) {
            return array_map([$this, 'trimPayload'], $payload);
        }

        if (is_string($payload)) {
            $payload = trim($payload);
            return $payload === '' ? null : $payload;
        }

        return $payload;
    }

    /**
     * Return the names of required fields that are missing/empty
     *
     * @param array $payload
     * @param string[] $required
     * @return string[]
     */
    public function missingFields(array $payload, array $required): array
    {
        return array_values(array_filter($required, function ($field) use ($payload) {
            return !isset($payload[$field]) || $payload[$field] === '' || $payload[$field] === null;
        }));
    }

    /**
     * Keep only accepted keys
     *
     * @param array $payload
     * @param string[] $accepted
     * @return array
     */
    public function onlyAccepted(array $payload, array $accepted): array
    {
        return array_intersect_key($payload, array_flip($accepted));
    }

    /**
     * Last DB error check + log
     *
     * @return bool True if the last query failed
     */
    public function hasDbError(): bool
    {
        if ($this->db->getLastErrno() > 0) {
            $this->Logger->logError('[DB] ' . $this->db->getLastError(), ['query' => $this->db->getLastQuery()]);
            return true;
        }

        return false;
    }

    /**
     * Client IP address
     *
     * @return string
     */
    public function clientIp(): string
    {
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }

    /**
     * Client user agent (trimmed to column size)
     *
     * @return string|null
     */
    public function userAgent(): ?string
    {
        return isset($_SERVER['HTTP_USER_AGENT']) ? substr($_SERVER['HTTP_USER_AGENT'], 0, 255) : null;
    }
}
