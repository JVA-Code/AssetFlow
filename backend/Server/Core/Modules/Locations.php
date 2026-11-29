<?php

namespace Core\Modules;

use Core\Helpers\ActivityLog;
use Core\Helpers\Validator;
use Core\System\Main;

/**
 * Class Locations
 *
 *   GET    /locations            List (search, department_id, is_active, page, rows_per_page, sort_by, descending)
 *   GET    /locations?options=1  Active locations for dropdowns
 *   GET    /locations/{id}       One location
 *   POST   /locations            Create
 *   PUT    /locations/{id}       Update
 *   DELETE /locations/{id}       Archive (soft delete)
 *
 * @package Core\Modules
 */
class Locations extends Main implements ModuleInterface
{
    const GET_PERMISSION_ALIAS = 'location.view';
    const POST_PERMISSION_ALIAS = 'location.manage';
    const PUT_PERMISSION_ALIAS = 'location.manage';
    const DELETE_PERMISSION_ALIAS = 'location.manage';
    const FILE_UPLOAD_PERMISSION_ALIAS = null;

    private const TABLE = 'tbl_locations';

    private const COLUMNS = '
        l.id, l.location_code, l.location_name, l.building, l.floor, l.room,
        l.department_id, d.department_name, l.is_active, l.created_at, l.updated_at,
        (SELECT COUNT(*) FROM tbl_employees e
          WHERE e.location_id = l.id AND e.deleted_at IS NULL) AS employee_count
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
            $this->db->where('deleted_at', null, 'IS');
            $this->db->where('is_active', 1);
            $this->db->orderBy('location_name', 'ASC');

            return $this->Messages->jsonSuccessResponse(
                $this->db->get(self::TABLE, null, 'id, location_code, location_name, department_id')
            );
        }

        if (!empty($payload['id'])) {
            $location = $this->find((int)$payload['id']);

            return $location
                ? $this->Messages->jsonSuccessResponse($location)
                : $this->Messages->jsonErrorNotFound('Location');
        }

        $this->db->join('tbl_departments d', 'd.id = l.department_id', 'LEFT');
        $this->db->where('l.deleted_at', null, 'IS');

        if (!empty($payload['department_id'])) {
            $this->db->where('l.department_id', (int)$payload['department_id']);
        }

        if (isset($payload['is_active']) && $payload['is_active'] !== '') {
            $this->db->where('l.is_active', (int)$payload['is_active']);
        }

        $this->whereSearch($payload['search'] ?? null, ['l.location_code', 'l.location_name', 'l.building', 'l.room']);

        $result = $this->paginate('tbl_locations l', self::COLUMNS, [
            'location_code' => 'l.location_code',
            'location_name' => 'l.location_name',
            'building' => 'l.building',
            'department_name' => 'd.department_name',
            'is_active' => 'l.is_active',
        ], 'location_name', $payload);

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

        (new ActivityLog())->log('create', 'location', $id, "Created location {$data['location_name']}", null, $data);

        return $this->Messages->jsonSuccessResponse($this->find($id), 'Location created.');
    }

    /**
     * @inheritDoc
     */
    public function httpPut($identity, array $payload)
    {
        $id = (int)$identity;
        $old = $this->find($id);

        if (!$old) {
            return $this->Messages->jsonErrorNotFound('Location');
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

        (new ActivityLog())->log('update', 'location', $id, "Updated location {$data['location_name']}", $old, $data);

        return $this->Messages->jsonSuccessResponse($this->find($id), 'Location updated.');
    }

    /**
     * Archive location (only when no employees are based there)
     *
     * @inheritDoc
     */
    public function httpDel($identity, array $payload)
    {
        $id = (int)$identity;
        $location = $this->find($id);

        if (!$location) {
            return $this->Messages->jsonErrorNotFound('Location');
        }

        if ((int)$location['employee_count'] > 0) {
            return $this->Messages->jsonFailResponse('Cannot archive: move the employees based here first.', 409);
        }

        $this->db->where('id', $id);
        $this->db->update(self::TABLE, ['deleted_at' => $this->db->now(), 'is_active' => 0]);

        if ($this->hasDbError()) {
            return $this->Messages->jsonInternalError();
        }

        (new ActivityLog())->log('archive', 'location', $id, "Archived location {$location['location_name']}", $location);

        return $this->Messages->jsonSuccessResponse(['id' => $id], 'Location archived.');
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
        $this->db->join('tbl_departments d', 'd.id = l.department_id', 'LEFT');
        $this->db->where('l.id', $id);
        $this->db->where('l.deleted_at', null, 'IS');

        return $this->db->getOne('tbl_locations l', self::COLUMNS) ?: null;
    }

    private function clean(array $payload): array
    {
        $data = $this->trimPayload($this->onlyAccepted($payload, [
            'location_code', 'location_name', 'building', 'floor', 'room', 'department_id', 'is_active',
        ]));

        if (isset($data['location_code'])) {
            $data['location_code'] = strtoupper($data['location_code']);
        }

        $data['is_active'] = isset($data['is_active']) ? (int)filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN) : 1;

        return $data;
    }

    private function rules(?int $id = null): array
    {
        return [
            'location_code' => 'required|max:20|unique:tbl_locations,location_code,' . $id,
            'location_name' => 'required|max:120',
            'building' => 'nullable|max:80',
            'floor' => 'nullable|max:20',
            'room' => 'nullable|max:40',
            'department_id' => 'nullable|int|exists:tbl_departments,id',
        ];
    }
}
