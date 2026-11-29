<?php

namespace Core\Modules;

use Core\Helpers\ActivityLog;
use Core\Helpers\Validator;
use Core\System\Main;

/**
 * Class Departments
 *
 *   GET    /departments            List (search, is_active, page, rows_per_page, sort_by, descending)
 *   GET    /departments?options=1  Active departments for dropdowns
 *   GET    /departments/{id}       One department
 *   POST   /departments            Create
 *   PUT    /departments/{id}       Update
 *   DELETE /departments/{id}       Archive (soft delete)
 *
 * @package Core\Modules
 */
class Departments extends Main implements ModuleInterface
{
    const GET_PERMISSION_ALIAS = 'department.view';
    const POST_PERMISSION_ALIAS = 'department.manage';
    const PUT_PERMISSION_ALIAS = 'department.manage';
    const DELETE_PERMISSION_ALIAS = 'department.manage';
    const FILE_UPLOAD_PERMISSION_ALIAS = null;

    private const TABLE = 'tbl_departments';

    private const COLUMNS = "
        d.id, d.department_code, d.department_name, d.head_employee_id, d.is_active,
        d.created_at, d.updated_at,
        TRIM(CONCAT_WS(' ', h.first_name, h.last_name)) AS head_name,
        (SELECT COUNT(*) FROM tbl_employees e
          WHERE e.department_id = d.id AND e.deleted_at IS NULL) AS employee_count,
        (SELECT COUNT(*) FROM tbl_locations l
          WHERE l.department_id = d.id AND l.deleted_at IS NULL) AS location_count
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
        // Dropdown options
        if (!empty($payload['options'])) {
            $this->db->where('deleted_at', null, 'IS');
            $this->db->where('is_active', 1);
            $this->db->orderBy('department_name', 'ASC');

            return $this->Messages->jsonSuccessResponse(
                $this->db->get(self::TABLE, null, 'id, department_code, department_name')
            );
        }

        // Single record
        if (!empty($payload['id'])) {
            $department = $this->find((int)$payload['id']);

            return $department
                ? $this->Messages->jsonSuccessResponse($department)
                : $this->Messages->jsonErrorNotFound('Department');
        }

        // List
        $this->db->join('tbl_employees h', 'h.id = d.head_employee_id', 'LEFT');
        $this->db->where('d.deleted_at', null, 'IS');

        if (isset($payload['is_active']) && $payload['is_active'] !== '') {
            $this->db->where('d.is_active', (int)$payload['is_active']);
        }

        $this->whereSearch($payload['search'] ?? null, ['d.department_code', 'd.department_name']);

        $result = $this->paginate('tbl_departments d', self::COLUMNS, [
            'department_code' => 'd.department_code',
            'department_name' => 'd.department_name',
            'head_name' => 'head_name',
            'employee_count' => 'employee_count',
            'is_active' => 'd.is_active',
        ], 'department_name', $payload);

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

        $department = $this->find($id);
        (new ActivityLog())->log('create', 'department', $id, "Created department {$data['department_name']}", null, $data);

        return $this->Messages->jsonSuccessResponse($department, 'Department created.');
    }

    /**
     * @inheritDoc
     */
    public function httpPut($identity, array $payload)
    {
        $id = (int)$identity;
        $old = $this->find($id);

        if (!$old) {
            return $this->Messages->jsonErrorNotFound('Department');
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

        (new ActivityLog())->log('update', 'department', $id, "Updated department {$data['department_name']}", $old, $data);

        return $this->Messages->jsonSuccessResponse($this->find($id), 'Department updated.');
    }

    /**
     * Archive department (only when it has no employees or locations)
     *
     * @inheritDoc
     */
    public function httpDel($identity, array $payload)
    {
        $id = (int)$identity;
        $department = $this->find($id);

        if (!$department) {
            return $this->Messages->jsonErrorNotFound('Department');
        }

        if ((int)$department['employee_count'] > 0 || (int)$department['location_count'] > 0) {
            return $this->Messages->jsonFailResponse(
                'Cannot archive: move its employees and locations to another department first.',
                409
            );
        }

        $this->db->where('id', $id);
        $this->db->update(self::TABLE, ['deleted_at' => $this->db->now(), 'is_active' => 0]);

        if ($this->hasDbError()) {
            return $this->Messages->jsonInternalError();
        }

        (new ActivityLog())->log('archive', 'department', $id, "Archived department {$department['department_name']}", $department);

        return $this->Messages->jsonSuccessResponse(['id' => $id], 'Department archived.');
    }

    /**
     * @inheritDoc
     */
    public function httpFileUpload($identity, array $payload)
    {
        return $this->Messages->jsonErrorRequestMethodNotServed();
    }

    /**
     * Find non-archived department
     */
    private function find(int $id): ?array
    {
        $this->db->join('tbl_employees h', 'h.id = d.head_employee_id', 'LEFT');
        $this->db->where('d.id', $id);
        $this->db->where('d.deleted_at', null, 'IS');

        return $this->db->getOne('tbl_departments d', self::COLUMNS) ?: null;
    }

    /**
     * Accepted fields, trimmed and normalized
     */
    private function clean(array $payload): array
    {
        $data = $this->trimPayload($this->onlyAccepted($payload, [
            'department_code', 'department_name', 'head_employee_id', 'is_active',
        ]));

        if (isset($data['department_code'])) {
            $data['department_code'] = strtoupper($data['department_code']);
        }

        $data['is_active'] = isset($data['is_active']) ? (int)filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN) : 1;

        return $data;
    }

    private function rules(?int $id = null): array
    {
        return [
            'department_code' => 'required|max:20|unique:tbl_departments,department_code,' . $id,
            'department_name' => 'required|max:120',
            'head_employee_id' => 'nullable|int|exists:tbl_employees,id',
        ];
    }
}
