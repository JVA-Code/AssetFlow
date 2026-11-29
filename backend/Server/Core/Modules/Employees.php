<?php

namespace Core\Modules;

use Core\Helpers\ActivityLog;
use Core\Helpers\Validator;
use Core\Security\Permissions;
use Core\System\Main;

/**
 * Class Employees
 *
 *   GET    /employees            List (search, department_id, location_id, employment_status,
 *                                      page, rows_per_page, sort_by, descending)
 *   GET    /employees?options=1  Active employees for dropdowns (optional department_id)
 *   GET    /employees/{id}       One employee
 *   POST   /employees            Create
 *   PUT    /employees/{id}       Update
 *   DELETE /employees/{id}       Archive (soft delete)
 *
 * Rows are limited by the user's data scope (all / department / self).
 *
 * @package Core\Modules
 */
class Employees extends Main implements ModuleInterface
{
    const GET_PERMISSION_ALIAS = 'employee.view';
    const POST_PERMISSION_ALIAS = 'employee.manage';
    const PUT_PERMISSION_ALIAS = 'employee.manage';
    const DELETE_PERMISSION_ALIAS = 'employee.manage';
    const FILE_UPLOAD_PERMISSION_ALIAS = null;

    private const TABLE = 'tbl_employees';

    private const STATUSES = 'active,on_leave,resigned,retired,terminated';

    private const COLUMNS = "
        e.id, e.employee_no, e.first_name, e.middle_name, e.last_name, e.suffix,
        TRIM(CONCAT_WS(' ', e.first_name, e.middle_name, e.last_name, e.suffix)) AS full_name,
        e.email, e.contact_no, e.position,
        e.department_id, d.department_name, e.location_id, l.location_name,
        e.employment_status, e.created_at, e.updated_at,
        (SELECT COUNT(*) FROM tbl_users u
          WHERE u.employee_id = e.id AND u.deleted_at IS NULL) AS has_account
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
        if (!empty($payload['options'])) {
            $this->db->where('e.deleted_at', null, 'IS');
            $this->db->where('e.employment_status', 'active');

            if (!empty($payload['department_id'])) {
                $this->db->where('e.department_id', (int)$payload['department_id']);
            }

            (new Permissions())->applyScope('e.department_id', 'e.id');
            $this->db->orderBy('e.last_name', 'ASC');
            $this->db->orderBy('e.first_name', 'ASC');

            return $this->Messages->jsonSuccessResponse($this->db->get('tbl_employees e', null, "
                e.id, e.employee_no, e.department_id,
                TRIM(CONCAT_WS(' ', e.first_name, e.middle_name, e.last_name, e.suffix)) AS full_name
            "));
        }

        if (!empty($payload['id'])) {
            $employee = $this->find((int)$payload['id']);

            return $employee
                ? $this->Messages->jsonSuccessResponse($employee)
                : $this->Messages->jsonErrorNotFound('Employee');
        }

        $this->joins();
        $this->db->where('e.deleted_at', null, 'IS');

        foreach (['department_id', 'location_id'] as $filter) {
            if (!empty($payload[$filter])) {
                $this->db->where("e.$filter", (int)$payload[$filter]);
            }
        }

        if (!empty($payload['employment_status'])) {
            $this->db->where('e.employment_status', $payload['employment_status']);
        }

        $this->whereSearch($payload['search'] ?? null, [
            'e.employee_no', 'e.first_name', 'e.last_name', 'e.email', 'e.position',
        ]);

        (new Permissions())->applyScope('e.department_id', 'e.id');

        $result = $this->paginate('tbl_employees e', self::COLUMNS, [
            'employee_no' => 'e.employee_no',
            'full_name' => 'e.last_name',
            'position' => 'e.position',
            'department_name' => 'd.department_name',
            'location_name' => 'l.location_name',
            'employment_status' => 'e.employment_status',
        ], 'full_name', $payload);

        return $this->hasDbError()
            ? $this->Messages->jsonInternalError()
            : $this->Messages->jsonSuccessResponse($result);
    }

    /**
     * @inheritDoc
     */
    public function httpPost(array $payload)
    {
        $data = $this->clean($payload);

        $errors = (new Validator())->validate($data, $this->rules());
        if ($errors) {
            return $this->Messages->jsonErrorValidation($errors);
        }

        $id = $this->db->insert(self::TABLE, $data);

        if (!$id || $this->hasDbError()) {
            return $this->Messages->jsonInternalError();
        }

        $employee = $this->find($id);
        (new ActivityLog())->log('create', 'employee', $id, "Created employee {$data['employee_no']}", null, $data);

        return $this->Messages->jsonSuccessResponse($employee, 'Employee created.');
    }

    /**
     * @inheritDoc
     */
    public function httpPut($identity, array $payload)
    {
        $id = (int)$identity;
        $old = $this->find($id);

        if (!$old) {
            return $this->Messages->jsonErrorNotFound('Employee');
        }

        $data = $this->clean($payload);

        $errors = (new Validator())->validate($data, $this->rules($id));
        if ($errors) {
            return $this->Messages->jsonErrorValidation($errors);
        }

        $this->db->where('id', $id);
        $this->db->update(self::TABLE, $data);

        if ($this->hasDbError()) {
            return $this->Messages->jsonInternalError();
        }

        (new ActivityLog())->log('update', 'employee', $id, "Updated employee {$data['employee_no']}", $old, $data);

        return $this->Messages->jsonSuccessResponse($this->find($id), 'Employee updated.');
    }

    /**
     * Archive employee (blocked while a user account is linked)
     *
     * @inheritDoc
     */
    public function httpDel($identity, array $payload)
    {
        $id = (int)$identity;
        $employee = $this->find($id);

        if (!$employee) {
            return $this->Messages->jsonErrorNotFound('Employee');
        }

        if ((int)$employee['has_account'] > 0) {
            return $this->Messages->jsonFailResponse('Cannot archive: remove the linked user account first.', 409);
        }

        $this->db->startTransaction();

        // No longer head of any department
        $this->db->where('head_employee_id', $id);
        $this->db->update('tbl_departments', ['head_employee_id' => null]);

        $this->db->where('id', $id);
        $this->db->update(self::TABLE, ['deleted_at' => $this->db->now()]);

        if ($this->hasDbError()) {
            $this->db->rollback();
            return $this->Messages->jsonInternalError();
        }

        $this->db->commit();

        (new ActivityLog())->log('archive', 'employee', $id, "Archived employee {$employee['employee_no']}", $employee);

        return $this->Messages->jsonSuccessResponse(['id' => $id], 'Employee archived.');
    }

    /**
     * @inheritDoc
     */
    public function httpFileUpload($identity, array $payload)
    {
        return $this->Messages->jsonErrorRequestMethodNotServed();
    }

    private function joins(): void
    {
        $this->db->join('tbl_departments d', 'd.id = e.department_id', 'LEFT');
        $this->db->join('tbl_locations l', 'l.id = e.location_id', 'LEFT');
    }

    /**
     * Find non-archived employee within the user's scope
     */
    private function find(int $id): ?array
    {
        $this->joins();
        $this->db->where('e.id', $id);
        $this->db->where('e.deleted_at', null, 'IS');
        (new Permissions())->applyScope('e.department_id', 'e.id');

        return $this->db->getOne('tbl_employees e', self::COLUMNS) ?: null;
    }

    private function clean(array $payload): array
    {
        $data = $this->trimPayload($this->onlyAccepted($payload, [
            'employee_no', 'first_name', 'middle_name', 'last_name', 'suffix',
            'email', 'contact_no', 'position', 'department_id', 'location_id', 'employment_status',
        ]));

        if (isset($data['employee_no'])) {
            $data['employee_no'] = strtoupper($data['employee_no']);
        }

        if (isset($data['email'])) {
            $data['email'] = strtolower($data['email']);
        }

        $data['employment_status'] = $data['employment_status'] ?? 'active';

        return $data;
    }

    private function rules(?int $id = null): array
    {
        return [
            'employee_no' => 'required|max:30|unique:tbl_employees,employee_no,' . $id,
            'first_name' => 'required|max:60',
            'middle_name' => 'nullable|max:60',
            'last_name' => 'required|max:60',
            'suffix' => 'nullable|max:10',
            'email' => 'nullable|email|max:120|unique:tbl_employees,email,' . $id,
            'contact_no' => 'nullable|max:30',
            'position' => 'nullable|max:100',
            'department_id' => 'nullable|int|exists:tbl_departments,id',
            'location_id' => 'nullable|int|exists:tbl_locations,id',
            'employment_status' => 'required|in:' . self::STATUSES,
        ];
    }
}
