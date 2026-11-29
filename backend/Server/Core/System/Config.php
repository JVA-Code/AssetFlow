<?php

namespace Core\System;

/**
 * Class Config
 *
 * Reads settings from the .env file in the backend root.
 * Never hardcode credentials or secrets in this class.
 *
 * @package Core\System
 */
class Config
{
    /**
     * Loaded .env values
     *
     * @var array<string, string>
     */
    private static array $env = [];

    /**
     * Load .env file (KEY=VALUE per line, # for comments)
     *
     * @param string $path Absolute path to .env
     * @return void
     */
    public static function load(string $path): void
    {
        if (!is_file($path)) {
            return;
        }

        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);

            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }

            [$key, $value] = array_map('trim', explode('=', $line, 2));
            self::$env[$key] = trim($value, "\"'");
        }
    }

    /**
     * Get a .env value
     *
     * @param string $key
     * @param mixed $default
     * @return mixed
     */
    public static function get(string $key, $default = null)
    {
        return self::$env[$key] ?? getenv($key) ?: $default;
    }

    /**
     * Database connection array for MysqliDb
     *
     * @return array
     */
    public function dbConnection(): array
    {
        return [
            'host' => self::get('DB_HOST', 'localhost'),
            'username' => self::get('DB_USERNAME', 'root'),
            'password' => self::get('DB_PASSWORD', ''),
            'db' => self::get('DB_DATABASE', 'ams_db'),
            'port' => (int)self::get('DB_PORT', 3306),
            'prefix' => '',
            'charset' => 'utf8mb4',
        ];
    }

    /**
     * JWT signing key
     *
     * @return string
     */
    public function secretKey(): string
    {
        return (string)self::get('JWT_SECRET', '');
    }

    /**
     * Allowed CORS origins
     *
     * @return string[]
     */
    public function allowedOrigins(): array
    {
        return array_filter(array_map('trim', explode(',', (string)self::get('CORS_ALLOWED_ORIGINS', ''))));
    }

    /**
     * Debug mode flag
     *
     * @return bool
     */
    public function isDebug(): bool
    {
        return self::get('APP_DEBUG', 'false') === 'true';
    }
}
