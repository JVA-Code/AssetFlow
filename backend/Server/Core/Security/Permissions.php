<?php

namespace Core\Security;

use Core\System\Main;

/**
 * Class Permissions
 *
 * Role-based access: tbl_roles -> tbl_role_permissions -> tbl_permissions.
 * Super Admin passes every check.
 *
 * @package Core\Security
 */
class Permissions extends Main
{
    /**
     * Permission codes of the logged-in user (cached per request)
     *
     * @var string[]|null
     */
    private static ?array $granted = null;

    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Get permission codes for a role
     *
     * @param int $role_id
     * @return string[]
     */
    public function getPermissions(int $role_id): array
    {
        $this->db->join('tbl_permissions p', 'p.id = rp.permission_id');
        $this->db->where('rp.role_id', $role_id);
        $this->db->orderBy('p.module', 'ASC');
        $this->db->orderBy('p.permission_code', 'ASC');

        $rows = $this->db->get('tbl_role_permissions rp', null, 'p.permission_code');

        return array_column($rows ?: [], 'permission_code');
    }

    /**
     * Check if the logged-in user has a permission
     *
     * @param string $permission_code e.g. asset.create
     * @return bool
     */
    public function checkPermission(string $permission_code): bool
    {
        $role_id = $this->auth('role_id');

        if ($role_id === null) {
            return false;
        }

        if ($this->auth('role_code') === 'super_admin') {
            return true;
        }

        if (self::$granted === null) {
            self::$granted = $this->getPermissions((int)$role_id);
        }

        if (!in_array($permission_code, self::$granted, true)) {
            $this->Logger->logWarning("{$this->auth('username')} tried to access [$permission_code].");
            return false;
        }

        return true;
    }

    /**
     * Add the user's data-scope WHERE to the next builder query.
     * The DB connection is shared, so call this right before get().
     *
     * Usage:
     *   $this->db->where('e.deleted_at', null, 'IS');
     *   (new Permissions())->applyScope('e.department_id', 'e.id');
     *   $rows = $this->db->get('tbl_employees e');
     *
     * @param string $department_column Column holding department_id
     * @param string|null $employee_column Column holding employee_id (for 'self' scope)
     * @return void
     */
    public function applyScope(string $department_column, ?string $employee_column = null): void
    {
        switch ($this->auth('data_scope')) {
            case 'all':
                return;
            case 'department':
                $this->db->where($department_column, (int)$this->auth('department_id'));
                return;
            default:
                $employee_column
                    ? $this->db->where($employee_column, (int)$this->auth('employee_id'))
                    : $this->db->where('1 = 0');
        }
    }
}
