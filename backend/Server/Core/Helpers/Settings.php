<?php

namespace Core\Helpers;

use Core\System\Main;

/**
 * Class Settings
 *
 * Reads tbl_system_settings (cached per request).
 *
 * @package Core\Helpers
 */
class Settings extends Main
{
    private static ?array $cache = null;

    /**
     * Get a setting value cast to its value_type
     *
     * @param string $key
     * @param mixed $default
     * @return mixed
     */
    public function get(string $key, $default = null)
    {
        if (self::$cache === null) {
            self::$cache = [];

            $rows = $this->db->get('tbl_system_settings', null, 'setting_key, setting_value, value_type');

            foreach ($rows ?: [] as $row) {
                self::$cache[$row['setting_key']] = $row;
            }
        }

        if (!isset(self::$cache[$key])) {
            return $default;
        }

        $value = self::$cache[$key]['setting_value'];

        switch (self::$cache[$key]['value_type']) {
            case 'int':
                return (int)$value;
            case 'bool':
                return filter_var($value, FILTER_VALIDATE_BOOLEAN);
            case 'json':
                return json_decode($value, true);
            default:
                return $value;
        }
    }
}
