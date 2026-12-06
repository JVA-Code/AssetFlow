<?php

namespace Core\Modules;

use Core\Helpers\ActivityLog;
use Core\Helpers\Validator;
use Core\Security\Permissions;
use Core\System\Main;

/**
 * Class Assignments
 *
 *   GET  /assignments                 List (search, state=active|overdue|returned, employee_id,
 *                                     page, rows_per_page, sort_by, descending)
 *   GET  /assignments?summary=1       Counts: active, overdue, returned
 *   GET  /assignments?assignable=1    Available assets + active employees for the assign form
 *   GET  /assignments/{id}            One assignment
 *   POST /assignments                 Assign { asset_id, employee_id, expected_return?, remarks? }
 *   PUT  /assignments/{id}            Return  { return_condition, return_remarks? }
 *
 * Assigning sets the asset to "assigned" and records the custodian; returning clears
 * the custodian and sets the asset back to "available", or "under_maintenance" when it
 * comes back damaged. Every change is written to the asset's status history.
 * Assignments are never deleted: they are the custody record.
 *
 * @package Core\Modules
 */
class Assignments extends Main implements ModuleInterface
{
    const GET_PERMISSION_ALIAS = 'assignment.view';
    const POST_PERMISSION_ALIAS = 'assignment.process';
    const PUT_PERMISSION_ALIAS = 'assignment.process';
    const DELETE_PERMISSION_ALIAS = null;
    const FILE_UPLOAD_PERMISSION_ALIAS = null;

    private const CONDITIONS = 'new,good,fair,poor,damaged';

    private const COLUMNS = "
        n.id, n.asset_id, n.employee_id, n.assigned_at, n.expected_return, n.remarks,
        n.returned_at, n.return_condition, n.return_remarks,
        a.asset_code, a.asset_name, c.category_name,
        TRIM(CONCAT_WS(' ', e.first_name, e.last_name)) AS employee_name,
        e.employee_no, d.department_name,
        u.username AS assigned_by, r.username AS received_by,
        (n.returned_at IS NULL AND n.expected_return IS NOT NULL AND n.expected_return < CURDATE()) AS is_overdue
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
        if (!empty($payload['assignable'])) {
            return $this->assignable();
        }

        if (!empty($payload['summary'])) {
            return $this->summary();
        }

        if (!empty($payload['id'])) {
            $row = $this->find((int)$payload['id']);

            return $row
                ? $this->Messages->jsonSuccessResponse($row)
                : $this->Messages->jsonErrorNotFound('Assignment');
        }

        $this->joins();
        $this->scope();

        if (!empty($payload['employee_id'])) {
            $this->db->where('n.employee_id', (int)$payload['employee_id']);
        }

        switch ($payload['state'] ?? '') {
            case 'active':
                $this->db->where('n.returned_at', null, 'IS');
                break;
            case 'overdue':
                $this->db->where('n.returned_at', null, 'IS');
                $this->db->where('n.expected_return', null, 'IS NOT');
                $this->db->where('n.expected_return < CURDATE()');
                break;
            case 'returned':
                $this->db->where('n.returned_at', null, 'IS NOT');
                break;
        }

        $this->whereSearch($payload['search'] ?? null, [
            'a.asset_code', 'a.asset_name', 'e.employee_no', 'e.first_name', 'e.last_name',
        ]);

        $result = $this->paginate('tbl_asset_assignments n', self::COLUMNS, [
            'assigned_at' => 'n.id',
            'asset_code' => 'a.asset_code',
            'employee_name' => 'e.last_name',
            'expected_return' => 'n.expected_return',
        ], 'assigned_at', $payload + ['descending' => $payload['descending'] ?? 'true']);

        return $this->hasDbError()
            ? $this->Messages->jsonInternalError()
            : $this->Messages->jsonSuccessResponse($result);
    }

    /**
     * Assign an asset to an employee.
     *
     * @inheritDoc
     */
    public function httpPost(array $payload)
    {
        $data = $this->trimPayload($this->onlyAccepted($payload, [
            'asset_id', 'employee_id', 'expected_return', 'remarks',
        ]));

        $errors = (new Validator())->validate($data, [
            'asset_id' => 'required|int|exists:tbl_assets,id',
            'employee_id' => 'required|int|exists:tbl_employees,id',
            'expected_return' => 'nullable|date',
            'remarks' => 'nullable|max:255',
        ]);

        if (empty($errors['expected_return']) && !empty($data['expected_return'])
            && $data['expected_return'] < date('Y-m-d')) {
            $errors['expected_return'] = 'Expected return cannot be in the past.';
        }

        if (empty($errors['employee_id'])) {
            $this->db->where('id', (int)$data['employee_id']);
            if ($this->db->getValue('tbl_employees', 'employment_status') !== 'active') {
                $errors['employee_id'] = 'Employee is not active.';
            }
        }

        if ($errors) {
            return $this->Messages->jsonErrorValidation($errors);
        }

        $asset_id = (int)$data['asset_id'];

        // Lock the asset so two people cannot assign it at the same moment
        $this->db->startTransaction();

        $this->db->where('id', $asset_id);
        $this->db->where('deleted_at', null, 'IS');
        $this->db->setQueryOption('FOR UPDATE');
        $asset = $this->db->getOne('tbl_assets', 'id, asset_code, status');

        if (!$asset || $asset['status'] !== 'available') {
            $this->db->rollback();

            return $this->Messages->jsonErrorValidation([
                'asset_id' => 'Asset is not available for assignment.',
            ]);
        }

        $id = $this->db->insert('tbl_asset_assignments', [
            'asset_id' => $asset_id,
            'employee_id' => (int)$data['employee_id'],
            'expected_return' => $data['expected_return'] ?? null,
            'remarks' => $data['remarks'] ?? null,
            'assigned_by' => $this->auth('user_id'),
        ]);

        $ok = $id
            && $this->setAsset($asset_id, ['status' => 'assigned', 'custodian_employee_id' => (int)$data['employee_id']])
            && $this->logStatus($asset_id, 'available', 'assigned', $data['remarks'] ?? null);

        if (!$ok) {
            $this->db->rollback();
            $this->hasDbError();
            return $this->Messages->jsonInternalError();
        }

        $this->db->commit();

        $row = $this->find($id);

        (new ActivityLog())->log('assign', 'asset', $asset_id, "Assigned {$asset['asset_code']} to {$row['employee_name']}", null, $data);

        return $this->Messages->jsonSuccessResponse($row, "{$asset['asset_code']} assigned to {$row['employee_name']}.");
    }

    /**
     * Return an assigned asset.
     *
     * @inheritDoc
     */
    public function httpPut($identity, array $payload)
    {
        $id = (int)$identity;
        $data = $this->trimPayload($this->onlyAccepted($payload, ['return_condition', 'return_remarks']));

        $errors = (new Validator())->validate($data, [
            'return_condition' => 'required|in:' . self::CONDITIONS,
            'return_remarks' => 'nullable|max:255',
        ]);

        if ($errors) {
            return $this->Messages->jsonErrorValidation($errors);
        }

        $this->db->startTransaction();

        $this->db->where('id', $id);
        $this->db->setQueryOption('FOR UPDATE');
        $assignment = $this->db->getOne('tbl_asset_assignments', 'id, asset_id, employee_id, returned_at');

        if (!$assignment) {
            $this->db->rollback();
            return $this->Messages->jsonErrorNotFound('Assignment');
        }

        if ($assignment['returned_at'] !== null) {
            $this->db->rollback();
            return $this->Messages->jsonFailResponse('This asset has already been returned.', 409);
        }

        $next = in_array($data['return_condition'], ['poor', 'damaged'], true) ? 'under_maintenance' : 'available';

        $this->db->where('id', $id);
        $this->db->update('tbl_asset_assignments', [
            'returned_at' => $this->db->now(),
            'return_condition' => $data['return_condition'],
            'return_remarks' => $data['return_remarks'] ?? null,
            'received_by' => $this->auth('user_id'),
        ]);

        $ok = !$this->hasDbError()
            && $this->setAsset((int)$assignment['asset_id'], [
                'status' => $next,
                'custodian_employee_id' => null,
                'condition_status' => $data['return_condition'],
            ])
            && $this->logStatus((int)$assignment['asset_id'], 'assigned', $next, $data['return_remarks'] ?? 'Returned');

        if (!$ok) {
            $this->db->rollback();
            return $this->Messages->jsonInternalError();
        }

        $this->db->commit();

        $row = $this->find($id);

        (new ActivityLog())->log('return', 'asset', (int)$assignment['asset_id'], "Returned {$row['asset_code']} from {$row['employee_name']}", null, $data);

        return $this->Messages->jsonSuccessResponse(
            $row,
            $next === 'under_maintenance'
                ? "{$row['asset_code']} returned and marked Under Maintenance."
                : "{$row['asset_code']} returned."
        );
    }

    /**
     * @inheritDoc
     */
    public function httpDel($identity, array $payload)
    {
        return $this->Messages->jsonErrorRequestMethodNotServed();
    }

    /**
     * @inheritDoc
     */
    public function httpFileUpload($identity, array $payload)
    {
        return $this->Messages->jsonErrorRequestMethodNotServed();
    }

    private function summary()
    {
        $this->db->join('tbl_employees e', 'e.id = n.employee_id');
        $this->scope();

        $row = $this->db->getOne('tbl_asset_assignments n', '
            COALESCE(SUM(n.returned_at IS NULL), 0) AS active,
            COALESCE(SUM(n.returned_at IS NULL AND n.expected_return IS NOT NULL AND n.expected_return < CURDATE()), 0) AS overdue,
            COALESCE(SUM(n.returned_at IS NOT NULL), 0) AS returned
        ');

        return $this->hasDbError()
            ? $this->Messages->jsonInternalError()
            : $this->Messages->jsonSuccessResponse([
                'active' => (int)$row['active'],
                'overdue' => (int)$row['overdue'],
                'returned' => (int)$row['returned'],
            ]);
    }

    private function assignable()
    {
        $this->db->where('deleted_at', null, 'IS');
        $this->db->where('status', 'available');
        $this->db->orderBy('asset_code', 'ASC');
        $assets = $this->db->get('tbl_assets', null, 'id, asset_code, asset_name');

        $this->db->where('deleted_at', null, 'IS');
        $this->db->where('employment_status', 'active');
        $this->db->orderBy('last_name', 'ASC');
        $employees = $this->db->get(
            'tbl_employees',
            null,
            "id, employee_no, TRIM(CONCAT_WS(' ', first_name, last_name)) AS employee_name"
        );

        return $this->hasDbError()
            ? $this->Messages->jsonInternalError()
            : $this->Messages->jsonSuccessResponse(['assets' => $assets, 'employees' => $employees]);
    }

    private function find(int $id): ?array
    {
        $this->joins();
        $this->scope();
        $this->db->where('n.id', $id);

        return $this->db->getOne('tbl_asset_assignments n', self::COLUMNS) ?: null;
    }

    private function joins(): void
    {
        $this->db->join('tbl_assets a', 'a.id = n.asset_id');
        $this->db->join('tbl_asset_categories c', 'c.id = a.category_id', 'LEFT');
        $this->db->join('tbl_employees e', 'e.id = n.employee_id');
        $this->db->join('tbl_departments d', 'd.id = e.department_id', 'LEFT');
        $this->db->join('tbl_users u', 'u.id = n.assigned_by', 'LEFT');
        $this->db->join('tbl_users r', 'r.id = n.received_by', 'LEFT');
    }

    /** Department heads see their department's custody; employees see only their own. */
    private function scope(): void
    {
        (new Permissions())->applyScope('e.department_id', 'n.employee_id');
    }

    private function setAsset(int $asset_id, array $fields): bool
    {
        $this->db->where('id', $asset_id);
        $this->db->update('tbl_assets', $fields);

        return !$this->hasDbError();
    }

    private function logStatus(int $asset_id, string $from, string $to, ?string $remarks): bool
    {
        $this->db->insert('tbl_asset_status_history', [
            'asset_id' => $asset_id,
            'from_status' => $from,
            'to_status' => $to,
            'remarks' => $remarks,
            'changed_by' => $this->auth('user_id'),
        ]);

        return !$this->hasDbError();
    }
}
