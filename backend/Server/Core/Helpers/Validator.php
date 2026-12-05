<?php

namespace Core\Helpers;

use Core\System\Main;

/**
 * Class Validator
 *
 * Rules (pipe-separated):
 *   required, nullable, string, int, decimal, date, email, max:N, min:N,
 *   in:a,b,c, exists:table,column, unique:table,column[,ignore_id]
 *
 * Usage:
 *   $errors = (new Validator())->validate($payload, [
 *       'department_code' => 'required|max:20|unique:tbl_departments,department_code,' . $id,
 *       'department_id'   => 'nullable|int|exists:tbl_departments,id',
 *   ]);
 *
 * @package Core\Helpers
 */
class Validator extends Main
{
    /**
     * @param array $payload
     * @param array<string, string> $rules
     * @return array<string, string> field => first error message
     */
    public function validate(array $payload, array $rules): array
    {
        $errors = [];

        foreach ($rules as $field => $rule_string) {
            $rules_list = explode('|', $rule_string);
            $value = $payload[$field] ?? null;
            $is_empty = $value === null || $value === '';
            $label = ucfirst(str_replace('_', ' ', preg_replace('/_id$/', '', $field)));

            if ($is_empty) {
                if (in_array('required', $rules_list, true)) {
                    $errors[$field] = "$label is required.";
                }
                continue;
            }

            foreach ($rules_list as $rule) {
                [$name, $param] = array_pad(explode(':', $rule, 2), 2, null);
                $error = $this->check($name, $param, $value, $label);

                if ($error !== null) {
                    $errors[$field] = $error;
                    break;
                }
            }
        }

        return $errors;
    }

    /**
     * Run one rule; return message or null
     */
    private function check(string $name, ?string $param, $value, string $label): ?string
    {
        switch ($name) {
            case 'string':
                return is_string($value) ? null : "$label must be text.";

            case 'int':
                return filter_var($value, FILTER_VALIDATE_INT) !== false ? null : "$label must be a whole number.";

            case 'decimal':
                return is_numeric($value) && (float)$value >= 0 && (float)$value < 1e12
                    ? null
                    : "$label must be a positive number.";

            case 'date':
                $d = \DateTime::createFromFormat('Y-m-d', (string)$value);
                return $d && $d->format('Y-m-d') === (string)$value ? null : "$label must be a valid date (YYYY-MM-DD).";

            case 'email':
                return filter_var($value, FILTER_VALIDATE_EMAIL) ? null : "$label must be a valid email address.";

            case 'max':
                return mb_strlen((string)$value) <= (int)$param ? null : "$label must be at most $param characters.";

            case 'min':
                return mb_strlen((string)$value) >= (int)$param ? null : "$label must be at least $param characters.";

            case 'in':
                return in_array((string)$value, explode(',', $param), true) ? null : "$label is invalid.";

            case 'exists':
                [$table, $column] = explode(',', $param);
                $this->db->where($column, $value);
                $this->db->where('deleted_at', null, 'IS');
                return $this->db->has($table) ? null : "Selected $label does not exist.";

            case 'unique':
                [$table, $column, $ignore_id] = array_pad(explode(',', $param), 3, null);
                $this->db->where($column, $value);
                if ($ignore_id) {
                    $this->db->where('id', (int)$ignore_id, '<>');
                }
                return $this->db->has($table) ? "$label is already taken." : null;

            default:
                return null;
        }
    }
}
