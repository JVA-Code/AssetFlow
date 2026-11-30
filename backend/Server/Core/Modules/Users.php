<?php

namespace Core\Modules;

use Core\Helpers\ActivityLog;
use Core\Helpers\Password;
use Core\Helpers\Validator;
use Core\Security\JWToken;
use Core\System\Main;

/**
 * Class Users
 *
 *   GET    /users                        List (search, role_id, status, page, rows_per_page, sort_by, descending)
 *   GET    /users?available_employees=1  Active employees without an account (for the create form)
 *   GET    /users/{id}                   One user
 *   POST   /users                        Create account { employee_id, username, role_id }
 *                                        -> returns a one-time temporary password
 *   PUT    /users/{id}                   Update { username, role_id, is_active } or { unlock: true }
 *   DELETE /users/{id}                   Archive account (frees the employee and username)
 *
 * Guards:
 *   - Only a Super Admin can create, edit or assign the Super Admin role
 *   - You cannot change your own role, deactivate or archive yourself
 *   - The last active Super Admin cannot be demoted, deactivated or archived
 *
 * @package Core\Modules
 */
class Users extends Main implements ModuleInterface
{
    const GET_PERMISSION_ALIAS = 'user.view';
    const POST_PERMISSION_ALIAS = 'user.manage';
    const PUT_PERMISSION_ALIAS = 'user.manage';
    const DELETE_PERMISSION_ALIAS = 'user.manage';
    const FILE_UPLOAD_PERMISSION_ALIAS = null;

    private const TABLE = 'tbl_users';

    private const SUPER_ADMIN = 'super_admin';

    private const COLUMNS = "
        u.id, u.username, u.employee_id, e.employee_no,
        COALESCE(NULLIF(TRIM(CONCAT_WS(' ', e.first_name, e.middle_name, e.last_name, e.suffix)), ''), u.username) AS full_name,
        e.email, e.position, d.department_name,
        u.role_id, r.role_code, r.role_name,
        u.is_active, u.must_change_password,
        (u.locked_until IS NOT NULL AND u.locked_until > NOW()) AS is_locked,
        u.last_login_at, u.created_at, u.updated_at
    ";

    public function __construct()
    {
        parent::__construct();
    }

    /**
     * @inheritDoc
     */
    public function httpGet(array $payload)
    {
        if (!empty($payload['available_employees'])) {
            return $this->Messages->jsonSuccessResponse($this->availableEmployees());
        }

        if (!empty($payload['id'])) {
            $user = $this->find((int)$payload['id']);

            return $user
                ? $this->Messages->jsonSuccessResponse($user)
                : $this->Messages->jsonErrorNotFound('User');
        }

        $this->joins();
        $this->db->where('u.deleted_at', null, 'IS');

        if (!empty($payload['role_id'])) {
            $this->db->where('u.role_id', (int)$payload['role_id']);
        }

        switch ($payload['status'] ?? '') {
            case 'active':
                $this->db->where('u.is_active', 1);
                break;
            case 'inactive':
                $this->db->where('u.is_active', 0);
                break;
            case 'locked':
                $this->db->where('u.locked_until > NOW()');
                break;
        }

        $this->whereSearch($payload['search'] ?? null, [
            'u.username', 'e.employee_no', 'e.first_name', 'e.last_name', 'e.email',
        ]);

        $result = $this->paginate('tbl_users u', self::COLUMNS, [
            'username' => 'u.username',
            'full_name' => 'e.last_name',
            'role_name' => 'r.role_name',
            'department_name' => 'd.department_name',
            'is_active' => 'u.is_active',
            'last_login_at' => 'u.last_login_at',
        ], 'username', $payload);

        return $this->hasDbError()
            ? $this->Messages->jsonInternalError()
            : $this->Messages->jsonSuccessResponse($result);
    }

    /**
     * Create an account for an employee with a temporary password
     *
     * @inheritDoc
     */
    public function httpPost(array $payload)
    {
        $data = $this->clean($payload, ['employee_id', 'username', 'role_id']);

        $errors = (new Validator())->validate($data, [
            'employee_id' => 'required|int|exists:tbl_employees,id',
            'username' => 'required|min:4|max:60|unique:tbl_users,username',
            'role_id' => 'required|int',
        ]);

        $errors += $this->usernameFormatError($data);
        $errors += $this->roleError($data);

        if (empty($errors['employee_id']) && !empty($data['employee_id'])) {
            $this->db->where('employee_id', (int)$data['employee_id']);
            if ($this->db->has(self::TABLE)) {
                $errors['employee_id'] = 'This employee already has an account.';
            }
        }

        if ($errors) {
            return $this->Messages->jsonErrorValidation($errors);
        }

        $temporary = Password::temporary();

        $id = $this->db->insert(self::TABLE, $data + [
            'password_hash' => Password::hash($temporary),
            'must_change_password' => 1,
            'is_active' => 1,
            'created_by' => $this->auth('user_id'),
        ]);

        if (!$id || $this->hasDbError()) {
            return $this->Messages->jsonInternalError();
        }

        (new ActivityLog())->log('create', 'user', $id, "Created account {$data['username']}", null, $data);

        return $this->Messages->jsonSuccessResponse([
            'user' => $this->find($id),
            'temporary_password' => $temporary,
        ], 'Account created.');
    }

    /**
     * @inheritDoc
     */
    public function httpPut($identity, array $payload)
    {
        $id = (int)$identity;
        $old = $this->find($id);

        if (!$old) {
            return $this->Messages->jsonErrorNotFound('User');
        }

        if ($denied = $this->protectSuperAdmin($old)) {
            return $denied;
        }

        // Unlock only
        if (!empty($payload['unlock'])) {
            $this->db->where('id', $id);
            $this->db->update(self::TABLE, ['failed_attempts' => 0, 'locked_until' => null]);

            if ($this->hasDbError()) {
                return $this->Messages->jsonInternalError();
            }

            (new ActivityLog())->log('unlock', 'user', $id, "Unlocked account {$old['username']}");

            return $this->Messages->jsonSuccessResponse($this->find($id), 'Account unlocked.');
        }

        $data = $this->clean($payload, ['username', 'role_id', 'is_active']);
        $data['is_active'] = isset($data['is_active'])
            ? (int)filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN)
            : (int)$old['is_active'];

        $errors = (new Validator())->validate($data, [
            'username' => 'required|min:4|max:60|unique:tbl_users,username,' . $id,
            'role_id' => 'required|int',
        ]);

        $errors += $this->usernameFormatError($data);
        $errors += $this->roleError($data);

        $is_self = $id === (int)$this->auth('user_id');

        if ($is_self && (int)$data['role_id'] !== (int)$old['role_id']) {
            $errors['role_id'] = 'You cannot change your own role.';
        }

        if ($is_self && $data['is_active'] === 0) {
            $errors['is_active'] = 'You cannot deactivate your own account.';
        }

        $leaves_super_admin = $old['role_code'] === self::SUPER_ADMIN
            && ($data['is_active'] === 0 || (int)$data['role_id'] !== (int)$old['role_id']);

        if ($leaves_super_admin && empty($errors['role_id']) && empty($errors['is_active'])
            && $this->activeSuperAdminCount() <= 1) {
            $errors['role_id'] = 'At least one active Super Admin is required.';
        }

        if ($errors) {
            return $this->Messages->jsonErrorValidation($errors);
        }

        $this->db->where('id', $id);
        $this->db->update(self::TABLE, $data);

        if ($this->hasDbError()) {
            return $this->Messages->jsonInternalError();
        }

        // Deactivated: sign out everywhere now
        if ($data['is_active'] === 0 && (int)$old['is_active'] === 1) {
            (new JWToken())->revokeAllUserTokens($id);
        }

        (new ActivityLog())->log('update', 'user', $id, "Updated account {$data['username']}", $old, $data);

        return $this->Messages->jsonSuccessResponse($this->find($id), 'Account updated.');
    }

    /**
     * Archive account. Username and employee link are released so the
     * employee can get a new account later; the audit log keeps the history.
     *
     * @inheritDoc
     */
    public function httpDel($identity, array $payload)
    {
        $id = (int)$identity;
        $user = $this->find($id);

        if (!$user) {
            return $this->Messages->jsonErrorNotFound('User');
        }

        if ($denied = $this->protectSuperAdmin($user)) {
            return $denied;
        }

        if ($id === (int)$this->auth('user_id')) {
            return $this->Messages->jsonFailResponse('You cannot archive your own account.', 409);
        }

        if ($user['role_code'] === self::SUPER_ADMIN && $user['is_active'] && $this->activeSuperAdminCount() <= 1) {
            return $this->Messages->jsonFailResponse('At least one active Super Admin is required.', 409);
        }

        $this->db->where('id', $id);
        $this->db->update(self::TABLE, [
            'deleted_at' => $this->db->now(),
            'is_active' => 0,
            'employee_id' => null,
            'username' => substr($user['username'], 0, 45) . '~' . $id,
        ]);

        if ($this->hasDbError()) {
            return $this->Messages->jsonInternalError();
        }

        (new JWToken())->revokeAllUserTokens($id);
        (new ActivityLog())->log('archive', 'user', $id, "Archived account {$user['username']}", $user);

        return $this->Messages->jsonSuccessResponse(['id' => $id], 'Account archived.');
    }

    /**
     * @inheritDoc
     */
    public function httpFileUpload($identity, array $payload)
    {
        return $this->Messages->jsonErrorRequestMethodNotServed();
    }

    /**
     * Non-Super Admins cannot touch Super Admin accounts
     *
     * @return string|null Error response, or null if allowed
     */
    public function protectSuperAdmin(array $user): ?string
    {
        if ($user['role_code'] === self::SUPER_ADMIN && $this->auth('role_code') !== self::SUPER_ADMIN) {
            return $this->Messages->jsonErrorForbidden();
        }

        return null;
    }

    /**
     * Find non-archived user
     */
    public function find(int $id): ?array
    {
        $this->joins();
        $this->db->where('u.id', $id);
        $this->db->where('u.deleted_at', null, 'IS');

        return $this->db->getOne('tbl_users u', self::COLUMNS) ?: null;
    }

    private function joins(): void
    {
        $this->db->join('tbl_roles r', 'r.id = u.role_id');
        $this->db->join('tbl_employees e', 'e.id = u.employee_id', 'LEFT');
        $this->db->join('tbl_departments d', 'd.id = e.department_id', 'LEFT');
    }

    private function availableEmployees(): array
    {
        $this->db->where('e.deleted_at', null, 'IS');
        $this->db->where('e.employment_status', ['active', 'on_leave'], 'IN');
        $this->db->where('NOT EXISTS (SELECT 1 FROM tbl_users u WHERE u.employee_id = e.id AND u.deleted_at IS NULL)');
        $this->db->orderBy('e.last_name', 'ASC');
        $this->db->orderBy('e.first_name', 'ASC');

        return $this->db->get('tbl_employees e', null, "
            e.id, e.employee_no, e.email, e.first_name, e.last_name,
            TRIM(CONCAT_WS(' ', e.first_name, e.middle_name, e.last_name, e.suffix)) AS full_name
        ") ?: [];
    }

    private function activeSuperAdminCount(): int
    {
        $this->db->join('tbl_roles r', 'r.id = u.role_id');
        $this->db->where('r.role_code', self::SUPER_ADMIN);
        $this->db->where('u.is_active', 1);
        $this->db->where('u.deleted_at', null, 'IS');

        return (int)$this->db->getValue('tbl_users u', 'COUNT(*)');
    }

    private function clean(array $payload, array $fields): array
    {
        $data = $this->trimPayload($this->onlyAccepted($payload, $fields));

        if (isset($data['username'])) {
            $data['username'] = strtolower($data['username']);
        }

        return $data;
    }

    private function usernameFormatError(array $data): array
    {
        $username = $data['username'] ?? null;

        if ($username !== null && !preg_match('/^[a-z0-9][a-z0-9._-]*$/', $username)) {
            return ['username' => 'Use letters, numbers, dot, dash or underscore only.'];
        }

        return [];
    }

    /**
     * Role must exist; only a Super Admin can assign the Super Admin role
     */
    private function roleError(array $data): array
    {
        if (empty($data['role_id'])) {
            return [];
        }

        $this->db->where('id', (int)$data['role_id']);
        $role_code = $this->db->getValue('tbl_roles', 'role_code');

        if (!$role_code) {
            return ['role_id' => 'Selected role does not exist.'];
        }

        if ($role_code === self::SUPER_ADMIN && $this->auth('role_code') !== self::SUPER_ADMIN) {
            return ['role_id' => 'Only a Super Admin can assign this role.'];
        }

        return [];
    }
}
