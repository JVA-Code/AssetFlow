<?php

namespace Core\Modules;

use Core\Helpers\ActivityLog;
use Core\Helpers\Validator;
use Core\System\Main;

/**
 * Class Roles
 *
 *   GET    /roles                 All roles with user and permission counts
 *   GET    /roles?options=1       Roles for dropdowns (Super Admin hidden from non-Super Admins)
 *   GET    /roles?permissions=1   Permission catalog grouped by module
 *   GET    /roles/{id}            One role with its permission codes
 *   POST   /roles                 Create custom role { role_code, role_name, description, data_scope, permissions[] }
 *   PUT    /roles/{id}            Update { role_name, description, data_scope, permissions[] }
 *   DELETE /roles/{id}            Delete custom role with no users
 *
 * System roles keep their code and data scope; Super Admin cannot be edited.
 *
 * @package Core\Modules
 */
class Roles extends Main implements ModuleInterface
{
    const GET_PERMISSION_ALIAS = 'user.view';
    const POST_PERMISSION_ALIAS = 'role.manage';
    const PUT_PERMISSION_ALIAS = 'role.manage';
    const DELETE_PERMISSION_ALIAS = 'role.manage';
    const FILE_UPLOAD_PERMISSION_ALIAS = null;

    private const TABLE = 'tbl_roles';

    private const SUPER_ADMIN = 'super_admin';

    private const SCOPES = 'all,department,self';

    private const COLUMNS = '
        r.id, r.role_code, r.role_name, r.description, r.data_scope, r.is_system,
        (SELECT COUNT(*) FROM tbl_users u
          WHERE u.role_id = r.id AND u.deleted_at IS NULL) AS user_count,
        (SELECT COUNT(*) FROM tbl_role_permissions rp
          WHERE rp.role_id = r.id) AS permission_count
    ';

    public function __construct()
    {
        parent::__construct();
    }

    /**
     * @inheritDoc
     */
    public function httpGet(array $payload)
    {
        if (!empty($payload['options'])) {
            if ($this->auth('role_code') !== self::SUPER_ADMIN) {
                $this->db->where('role_code', self::SUPER_ADMIN, '<>');
            }
            $this->db->orderBy('id', 'ASC');

            return $this->Messages->jsonSuccessResponse(
                $this->db->get(self::TABLE, null, 'id, role_code, role_name, data_scope')
            );
        }

        if (!empty($payload['permissions'])) {
            $this->db->orderBy('module', 'ASC');
            $this->db->orderBy('id', 'ASC');

            return $this->Messages->jsonSuccessResponse(
                $this->db->get('tbl_permissions', null, 'id, permission_code, module, description')
            );
        }

        if (!empty($payload['id'])) {
            $role = $this->find((int)$payload['id']);

            return $role
                ? $this->Messages->jsonSuccessResponse($role)
                : $this->Messages->jsonErrorNotFound('Role');
        }

        $this->db->orderBy('r.id', 'ASC');
        $roles = $this->db->get('tbl_roles r', null, self::COLUMNS);

        return $this->hasDbError()
            ? $this->Messages->jsonInternalError()
            : $this->Messages->jsonSuccessResponse($roles ?: []);
    }

    /**
     * @inheritDoc
     */
    public function httpPost(array $payload)
    {
        $data = $this->clean($payload, ['role_code', 'role_name', 'description', 'data_scope']);

        if (isset($data['role_code'])) {
            $data['role_code'] = strtolower(preg_replace('/[\s-]+/', '_', $data['role_code']));
        }

        $errors = (new Validator())->validate($data, [
            'role_code' => 'required|min:3|max:30|unique:tbl_roles,role_code',
            'role_name' => 'required|max:60',
            'description' => 'nullable|max:255',
            'data_scope' => 'required|in:' . self::SCOPES,
        ]);

        if (empty($errors['role_code']) && !preg_match('/^[a-z][a-z0-9_]*$/', $data['role_code'])) {
            $errors['role_code'] = 'Use lowercase letters, numbers and underscores only.';
        }

        [$permission_ids, $permission_error] = $this->resolvePermissions($payload['permissions'] ?? []);
        if ($permission_error) {
            $errors['permissions'] = $permission_error;
        }

        if ($errors) {
            return $this->Messages->jsonErrorValidation($errors);
        }

        $this->db->startTransaction();

        $id = $this->db->insert(self::TABLE, $data + ['is_system' => 0]);

        if (!$id || !$this->savePermissions($id, $permission_ids)) {
            $this->db->rollback();
            $this->hasDbError();
            return $this->Messages->jsonInternalError();
        }

        $this->db->commit();

        $role = $this->find($id);
        (new ActivityLog())->log('create', 'role', $id, "Created role {$data['role_name']}", null, $role);

        return $this->Messages->jsonSuccessResponse($role, 'Role created.');
    }

    /**
     * @inheritDoc
     */
    public function httpPut($identity, array $payload)
    {
        $id = (int)$identity;
        $old = $this->find($id);

        if (!$old) {
            return $this->Messages->jsonErrorNotFound('Role');
        }

        if ($old['role_code'] === self::SUPER_ADMIN) {
            return $this->Messages->jsonFailResponse('Super Admin always has every permission and cannot be edited.', 409);
        }

        if ($id === (int)$this->auth('role_id')) {
            return $this->Messages->jsonFailResponse('You cannot edit your own role.', 409);
        }

        $data = $this->clean($payload, ['role_name', 'description', 'data_scope']);

        // System roles keep their data scope (other modules rely on it)
        if ((int)$old['is_system'] === 1) {
            $data['data_scope'] = $old['data_scope'];
        }

        $errors = (new Validator())->validate($data, [
            'role_name' => 'required|max:60',
            'description' => 'nullable|max:255',
            'data_scope' => 'required|in:' . self::SCOPES,
        ]);

        [$permission_ids, $permission_error] = $this->resolvePermissions($payload['permissions'] ?? $old['permissions']);
        if ($permission_error) {
            $errors['permissions'] = $permission_error;
        }

        if ($errors) {
            return $this->Messages->jsonErrorValidation($errors);
        }

        $this->db->startTransaction();

        $this->db->where('id', $id);
        $this->db->update(self::TABLE, $data);

        if ($this->hasDbError() || !$this->savePermissions($id, $permission_ids)) {
            $this->db->rollback();
            return $this->Messages->jsonInternalError();
        }

        $this->db->commit();

        $role = $this->find($id);
        (new ActivityLog())->log('update', 'role', $id, "Updated role {$role['role_name']}", $old, $role);

        return $this->Messages->jsonSuccessResponse($role, 'Role updated.');
    }

    /**
     * @inheritDoc
     */
    public function httpDel($identity, array $payload)
    {
        $id = (int)$identity;
        $role = $this->find($id);

        if (!$role) {
            return $this->Messages->jsonErrorNotFound('Role');
        }

        if ((int)$role['is_system'] === 1) {
            return $this->Messages->jsonFailResponse('System roles cannot be deleted.', 409);
        }

        // Archived accounts still reference the role (FK), so count them too
        $this->db->where('role_id', $id);
        if ($this->db->has('tbl_users')) {
            return $this->Messages->jsonFailResponse('Cannot delete: move its users to another role first.', 409);
        }

        $this->db->where('id', $id);
        $this->db->delete(self::TABLE);

        if ($this->hasDbError()) {
            return $this->Messages->jsonInternalError();
        }

        (new ActivityLog())->log('delete', 'role', $id, "Deleted role {$role['role_name']}", $role);

        return $this->Messages->jsonSuccessResponse(['id' => $id], 'Role deleted.');
    }

    /**
     * @inheritDoc
     */
    public function httpFileUpload($identity, array $payload)
    {
        return $this->Messages->jsonErrorRequestMethodNotServed();
    }

    private function find(int $id): ?array
    {
        $this->db->where('r.id', $id);
        $role = $this->db->getOne('tbl_roles r', self::COLUMNS);

        if (!$role) {
            return null;
        }

        $this->db->join('tbl_permissions p', 'p.id = rp.permission_id');
        $this->db->where('rp.role_id', $id);
        $this->db->orderBy('p.permission_code', 'ASC');
        $role['permissions'] = $this->db->getValue('tbl_role_permissions rp', 'p.permission_code', null) ?: [];

        return $role;
    }

    /**
     * Map permission codes to ids
     *
     * @return array{0: int[], 1: string|null}
     */
    private function resolvePermissions($codes): array
    {
        if (!is_array($codes)) {
            return [[], 'Permissions must be a list.'];
        }

        $codes = array_values(array_unique(array_filter($codes, 'is_string')));

        if (!$codes) {
            return [[], null];
        }

        $this->db->where('permission_code', $codes, 'IN');
        $rows = $this->db->get('tbl_permissions', null, 'id, permission_code');

        if (count($rows) !== count($codes)) {
            $unknown = array_diff($codes, array_column($rows, 'permission_code'));
            return [[], 'Unknown permission: ' . implode(', ', $unknown)];
        }

        return [array_map('intval', array_column($rows, 'id')), null];
    }

    /**
     * Replace a role's permissions (call inside a transaction)
     */
    private function savePermissions(int $role_id, array $permission_ids): bool
    {
        $this->db->where('role_id', $role_id);
        $this->db->delete('tbl_role_permissions');

        if ($this->hasDbError()) {
            return false;
        }

        if ($permission_ids) {
            $rows = array_map(fn ($pid) => ['role_id' => $role_id, 'permission_id' => $pid], $permission_ids);
            $this->db->insertMulti('tbl_role_permissions', $rows);
        }

        return !$this->hasDbError();
    }

    private function clean(array $payload, array $fields): array
    {
        return $this->trimPayload($this->onlyAccepted($payload, $fields));
    }
}
