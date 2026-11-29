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
     * Paginated, sorted SELECT for list pages (matches Quasar QTable).
     * Set joins/wheres on $this->db first, then call this.
     *
     * Payload: page (1-based), rows_per_page (0 = all, max 100), sort_by, descending
     *
     * @param string $table Table with alias, e.g. 'tbl_employees e'
     * @param string $columns SELECT columns
     * @param array<string, string> $sortable sort_by key => column
     * @param string $default_sort Key in $sortable
     * @param array $payload Request payload
     * @return array{rows: array, total: int, page: int, rows_per_page: int}
     */
    public function paginate(string $table, string $columns, array $sortable, string $default_sort, array $payload): array
    {
        $page = max(1, (int)($payload['page'] ?? 1));
        $per_page = (int)($payload['rows_per_page'] ?? 10);
        $per_page = $per_page <= 0 ? 0 : min($per_page, 100);

        $sort_key = $payload['sort_by'] ?? $default_sort;
        $sort_column = $sortable[$sort_key] ?? $sortable[$default_sort];
        $direction = filter_var($payload['descending'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 'DESC' : 'ASC';

        $this->db->orderBy($sort_column, $direction);

        $limit = $per_page === 0 ? null : [($page - 1) * $per_page, $per_page];
        $rows = $this->db->withTotalCount()->get($table, $limit, $columns);

        return [
            'rows' => $rows ?: [],
            'total' => (int)$this->db->totalCount,
            'page' => $page,
            'rows_per_page' => $per_page,
        ];
    }

    /**
     * Add a LIKE search across several columns to the next query
     *
     * @param string|null $search
     * @param string[] $columns
     * @return void
     */
    public function whereSearch(?string $search, array $columns): void
    {
        $search = trim((string)$search);

        if ($search === '') {
            return;
        }

        $like = '%' . addcslashes($search, '%_\\') . '%';
        $conditions = implode(' OR ', array_map(fn ($c) => "$c LIKE ?", $columns));

        $this->db->where("($conditions)", array_fill(0, count($columns), $like));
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
