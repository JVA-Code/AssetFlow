<?php

namespace Core\Modules;

use Core\Helpers\ActivityLog;
use Core\Helpers\Validator;
use Core\Security\Permissions;
use Core\System\Main;

/**
 * Class Requests
 *
 *   GET  /requests                       List (search, status, request_type, page, rows_per_page,
 *                                        sort_by, descending)
 *   GET  /requests?summary=1             Counts: pending, approved, fulfilled, rejected
 *   GET  /requests?options=1             Categories and supply items for the request form
 *   GET  /requests?available_assets=1&request_id=N   Available assets matching an asset request
 *   GET  /requests/{id}                  One request
 *   POST /requests                       Create { request_type: asset|supply, category_id | item_id,
 *                                         quantity, purpose, needed_by?, employee_id? }
 *   PUT  /requests/{id}                  { action: cancel | approve | reject | fulfill, ... }
 *          cancel   the requester (or an all-data user), while pending or approved
 *          approve  request.approve; not a request you filed or that is for you
 *          reject   request.approve; { remarks } required
 *          fulfill  request.fulfill; asset request: { asset_id } -> creates an assignment
 *                   supply request: issues stock out to the requester's department
 *
 * Flow: pending -> approved -> fulfilled   (or rejected / cancelled)
 * Fulfilling reuses Assignments and StockMovements, so their rules and history apply.
 *
 * @package Core\Modules
 */
class Requests extends Main implements ModuleInterface
{
    const GET_PERMISSION_ALIAS = 'request.view';
    const POST_PERMISSION_ALIAS = 'request.create';
    const PUT_PERMISSION_ALIAS = 'request.view'; // each action checks its own permission below
    const DELETE_PERMISSION_ALIAS = null;
    const FILE_UPLOAD_PERMISSION_ALIAS = null;

    private const COLUMNS = "
        r.id, CONCAT('REQ-', LPAD(r.id, 5, '0')) AS request_no,
        r.requester_employee_id, TRIM(CONCAT_WS(' ', e.first_name, e.last_name)) AS requester_name,
        e.department_id, d.department_name,
        r.request_type, r.category_id, c.category_name, r.item_id, i.item_name, i.item_code, i.unit,
        r.quantity, r.purpose, r.needed_by, r.status,
        r.decided_at, r.decision_remarks, du.username AS decided_by,
        r.fulfilled_at, fu.username AS fulfilled_by, r.assignment_id,
        a.asset_code AS fulfilled_asset_code,
        r.created_by AS filed_by_id, r.created_at,
        (r.status IN ('pending','approved') AND r.needed_by IS NOT NULL AND r.needed_by < CURDATE()) AS is_overdue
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
            return $this->formOptions();
        }

        if (!empty($payload['available_assets'])) {
            return $this->availableAssets((int)($payload['request_id'] ?? 0));
        }

        if (!empty($payload['summary'])) {
            return $this->summary();
        }

        if (!empty($payload['id'])) {
            $row = $this->find((int)$payload['id']);

            return $row
                ? $this->Messages->jsonSuccessResponse($row)
                : $this->Messages->jsonErrorNotFound('Request');
        }

        $this->joins();
        $this->scope();

        foreach (['status', 'request_type'] as $filter) {
            if (!empty($payload[$filter])) {
                $this->db->where("r.$filter", $payload[$filter]);
            }
        }

        $this->whereSearch($payload['search'] ?? null, [
            'e.first_name', 'e.last_name', 'r.purpose', 'c.category_name', 'i.item_name',
        ]);

        $result = $this->paginate('tbl_requests r', self::COLUMNS, [
            'request_no' => 'r.id',
            'requester_name' => 'e.last_name',
            'needed_by' => 'r.needed_by',
            'status' => 'r.status',
            'created_at' => 'r.id',
        ], 'created_at', $payload + ['descending' => $payload['descending'] ?? 'true']);

        return $this->hasDbError()
            ? $this->Messages->jsonInternalError()
            : $this->Messages->jsonSuccessResponse($result);
    }

    /**
     * @inheritDoc
     */
    public function httpPost(array $payload)
    {
        $data = $this->trimPayload($this->onlyAccepted($payload, [
            'request_type', 'category_id', 'item_id', 'quantity', 'purpose', 'needed_by', 'employee_id',
        ]));

        $type = $data['request_type'] ?? '';

        if ($type === 'asset') {
            $data['quantity'] = 1;
            $data['item_id'] = null;
        } else {
            $data['category_id'] = null;
        }

        $errors = (new Validator())->validate($data, [
            'request_type' => 'required|in:asset,supply',
            'category_id' => ($type === 'asset' ? 'required|' : 'nullable|') . 'int|exists:tbl_asset_categories,id',
            'item_id' => ($type === 'supply' ? 'required|' : 'nullable|') . 'int|exists:tbl_inventory_items,id',
            'quantity' => 'required|int',
            'purpose' => 'required|max:255',
            'needed_by' => 'nullable|date',
        ]);

        if (empty($errors['quantity']) && ((int)$data['quantity'] < 1 || (int)$data['quantity'] > 100000)) {
            $errors['quantity'] = 'Quantity must be between 1 and 100000.';
        }

        if (empty($errors['needed_by']) && !empty($data['needed_by']) && $data['needed_by'] < date('Y-m-d')) {
            $errors['needed_by'] = 'Needed-by date cannot be in the past.';
        }

        // Users file for themselves; an all-data user (admin) may file for an employee
        $employee_id = (int)$this->auth('employee_id');

        if ($this->auth('data_scope') === 'all' && !empty($data['employee_id'])) {
            $employee_id = (int)$data['employee_id'];
        }

        if ($employee_id <= 0) {
            $errors['employee_id'] = $this->auth('data_scope') === 'all'
                ? 'Choose the employee this request is for.'
                : 'Your account is not linked to an employee record.';
        } else {
            $this->db->where('id', $employee_id);
            $this->db->where('deleted_at', null, 'IS');
            if ($this->db->getValue('tbl_employees', 'employment_status') !== 'active') {
                $errors['employee_id'] = 'Employee is not active.';
            }
        }

        if ($errors) {
            return $this->Messages->jsonErrorValidation($errors);
        }

        $id = $this->db->insert('tbl_requests', [
            'requester_employee_id' => $employee_id,
            'request_type' => $type,
            'category_id' => $data['category_id'] ?? null,
            'item_id' => $data['item_id'] ?? null,
            'quantity' => (int)$data['quantity'],
            'purpose' => $data['purpose'],
            'needed_by' => $data['needed_by'] ?? null,
            'created_by' => $this->auth('user_id'),
        ]);

        if (!$id) {
            $this->hasDbError();
            return $this->Messages->jsonInternalError();
        }

        $row = $this->find($id);

        (new ActivityLog())->log('create', 'request', $id, "Filed {$row['request_no']}", null, $data);

        return $this->Messages->jsonSuccessResponse($row, "{$row['request_no']} submitted.");
    }

    /**
     * @inheritDoc
     */
    public function httpPut($identity, array $payload)
    {
        $id = (int)$identity;
        $action = $payload['action'] ?? '';

        $needs = [
            'cancel' => 'request.create',
            'approve' => 'request.approve',
            'reject' => 'request.approve',
            'fulfill' => 'request.fulfill',
        ];

        if (!isset($needs[$action])) {
            return $this->Messages->jsonErrorValidation(['action' => 'Unknown action.']);
        }

        if (!(new Permissions())->checkPermission($needs[$action])) {
            return $this->Messages->jsonErrorForbidden($needs[$action]);
        }

        $request = $this->find($id); // already limited to what this user may see

        if (!$request) {
            return $this->Messages->jsonErrorNotFound('Request');
        }

        $result = $this->{'do' . ucfirst($action)}($request, $payload);

        if ($result !== true) {
            return $result;
        }

        $row = $this->find($id);

        (new ActivityLog())->log($action, 'request', $id, ucfirst($action) . " {$row['request_no']}", $request, $payload);

        return $this->Messages->jsonSuccessResponse($row, "{$row['request_no']} {$this->pastTense($action)}.");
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

    // ---- actions: true on success, otherwise a ready response ----

    private function doCancel(array $request, array $payload)
    {
        $own = (int)$request['requester_employee_id'] === (int)$this->auth('employee_id');

        if (!$own && $this->auth('data_scope') !== 'all') {
            return $this->Messages->jsonErrorForbidden('request.create');
        }

        return $this->move($request, ['pending', 'approved'], ['status' => 'cancelled']);
    }

    private function doApprove(array $request, array $payload)
    {
        if ($this->filedByMe($request)) {
            return $this->Messages->jsonFailResponse('You cannot approve a request you filed or that is for you.', 403);
        }

        return $this->move($request, ['pending'], $this->decision('approved', $payload));
    }

    private function doReject(array $request, array $payload)
    {
        $remarks = trim((string)($payload['remarks'] ?? ''));

        if ($remarks === '') {
            return $this->Messages->jsonErrorValidation(['remarks' => 'Give a reason for rejecting.']);
        }

        if (mb_strlen($remarks) > 255) {
            return $this->Messages->jsonErrorValidation(['remarks' => 'Remarks may not exceed 255 characters.']);
        }

        if ($this->filedByMe($request)) {
            return $this->Messages->jsonFailResponse('You cannot reject a request you filed or that is for you.', 403);
        }

        return $this->move($request, ['pending'], $this->decision('rejected', $payload));
    }

    private function doFulfill(array $request, array $payload)
    {
        // Claim the request first. Only one caller can flip approved -> fulfilled,
        // so a double click or two officers cannot issue it twice.
        $claim = $this->move($request, ['approved'], [
            'status' => 'fulfilled',
            'fulfilled_by' => $this->auth('user_id'),
            'fulfilled_at' => $this->db->now(),
        ]);

        if ($claim !== true) {
            return $claim;
        }

        $outcome = $request['request_type'] === 'asset'
            ? $this->issueAsset($request, $payload)
            : $this->issueSupply($request);

        if (!is_array($outcome)) {
            $this->release($request);
            return $outcome; // validation / failure response
        }

        if (!empty($outcome['assignment_id'])) {
            $this->db->where('id', (int)$request['id']);
            $this->db->update('tbl_requests', ['assignment_id' => (int)$outcome['assignment_id']]);
        }

        return true;
    }

    private function issueAsset(array $request, array $payload)
    {
        $asset_id = (int)($payload['asset_id'] ?? 0);

        if ($asset_id <= 0) {
            return $this->Messages->jsonErrorValidation(['asset_id' => 'Choose the asset to hand over.']);
        }

        $this->db->where('id', $asset_id);
        $this->db->where('deleted_at', null, 'IS');
        $category = $this->db->getValue('tbl_assets', 'category_id');

        if ((int)$category !== (int)$request['category_id']) {
            return $this->Messages->jsonErrorValidation([
                'asset_id' => "Asset must be in the requested category ({$request['category_name']}).",
            ]);
        }

        $res = json_decode((new Assignments())->httpPost([
            'asset_id' => $asset_id,
            'employee_id' => (int)$request['requester_employee_id'],
            'remarks' => "Request {$request['request_no']}",
        ]), true);

        if (($res['status'] ?? '') !== 'success') {
            return $this->Messages->jsonErrorValidation([
                'asset_id' => $res['data']['errors']['asset_id'] ?? ($res['message'] ?? 'Could not assign the asset.'),
            ]);
        }

        return ['assignment_id' => $res['data']['id']];
    }

    private function issueSupply(array $request)
    {
        $res = json_decode((new StockMovements())->httpPost([
            'item_id' => (int)$request['item_id'],
            'movement_type' => 'out',
            'quantity' => (int)$request['quantity'],
            'department_id' => $request['department_id'],
            'reference_no' => $request['request_no'],
            'remarks' => "Issued to {$request['requester_name']}",
        ]), true);

        if (($res['status'] ?? '') !== 'success') {
            return $this->Messages->jsonErrorValidation([
                'quantity' => $res['data']['errors']['quantity'] ?? ($res['message'] ?? 'Could not issue the stock.'),
            ]);
        }

        return ['issued' => true];
    }

    // ---- helpers ----

    /**
     * Separation of duties: the person who filed a request, or who it is for,
     * cannot be the one who decides it.
     */
    private function filedByMe(array $request): bool
    {
        $employee_id = (int)$this->auth('employee_id');

        return (int)$request['filed_by_id'] === (int)$this->auth('user_id')
            || ($employee_id > 0 && (int)$request['requester_employee_id'] === $employee_id);
    }

    /**
     * Atomically change status only if the request is still in one of $from.
     */
    private function move(array $request, array $from, array $fields)
    {
        $this->db->where('id', (int)$request['id']);
        $this->db->where('status', $from, 'IN');
        $this->db->update('tbl_requests', $fields);

        if ($this->hasDbError()) {
            return $this->Messages->jsonInternalError();
        }

        if ($this->db->count < 1) {
            return $this->Messages->jsonFailResponse(
                "This request is no longer {$this->describe($from)}. Refresh and check its status.",
                409
            );
        }

        return true;
    }

    private function release(array $request): void
    {
        $this->db->where('id', (int)$request['id']);
        $this->db->update('tbl_requests', [
            'status' => 'approved', 'fulfilled_by' => null, 'fulfilled_at' => null, 'assignment_id' => null,
        ]);
    }

    private function decision(string $status, array $payload): array
    {
        $remarks = trim((string)($payload['remarks'] ?? ''));

        return [
            'status' => $status,
            'decided_by' => $this->auth('user_id'),
            'decided_at' => $this->db->now(),
            'decision_remarks' => $remarks !== '' ? $remarks : null,
        ];
    }

    private function describe(array $from): string
    {
        return implode(' or ', $from);
    }

    private function pastTense(string $action): string
    {
        return ['cancel' => 'cancelled', 'approve' => 'approved', 'reject' => 'rejected', 'fulfill' => 'fulfilled'][$action];
    }

    private function formOptions()
    {
        $this->db->where('deleted_at', null, 'IS');
        $this->db->where('is_active', 1);
        $this->db->orderBy('category_name', 'ASC');
        $categories = $this->db->get('tbl_asset_categories', null, 'id, category_name');

        $this->db->where('deleted_at', null, 'IS');
        $this->db->where('is_active', 1);
        $this->db->orderBy('item_name', 'ASC');
        $items = $this->db->get('tbl_inventory_items', null, 'id, item_code, item_name, unit');

        return $this->hasDbError()
            ? $this->Messages->jsonInternalError()
            : $this->Messages->jsonSuccessResponse(['categories' => $categories, 'items' => $items]);
    }

    private function availableAssets(int $request_id)
    {
        $request = $this->find($request_id);

        if (!$request || $request['request_type'] !== 'asset') {
            return $this->Messages->jsonErrorNotFound('Asset request');
        }

        $this->db->where('deleted_at', null, 'IS');
        $this->db->where('status', 'available');
        $this->db->where('category_id', (int)$request['category_id']);
        $this->db->orderBy('asset_code', 'ASC');

        return $this->Messages->jsonSuccessResponse(
            $this->db->get('tbl_assets', null, 'id, asset_code, asset_name') ?: []
        );
    }

    private function summary()
    {
        $this->db->join('tbl_employees e', 'e.id = r.requester_employee_id');
        $this->scope();

        $row = $this->db->getOne('tbl_requests r', "
            COALESCE(SUM(r.status = 'pending'), 0) AS pending,
            COALESCE(SUM(r.status = 'approved'), 0) AS approved,
            COALESCE(SUM(r.status = 'fulfilled'), 0) AS fulfilled,
            COALESCE(SUM(r.status = 'rejected'), 0) AS rejected
        ");

        return $this->hasDbError()
            ? $this->Messages->jsonInternalError()
            : $this->Messages->jsonSuccessResponse(array_map('intval', $row));
    }

    private function find(int $id): ?array
    {
        $this->joins();
        $this->scope();
        $this->db->where('r.id', $id);

        return $this->db->getOne('tbl_requests r', self::COLUMNS) ?: null;
    }

    private function joins(): void
    {
        $this->db->join('tbl_employees e', 'e.id = r.requester_employee_id');
        $this->db->join('tbl_departments d', 'd.id = e.department_id', 'LEFT');
        $this->db->join('tbl_asset_categories c', 'c.id = r.category_id', 'LEFT');
        $this->db->join('tbl_inventory_items i', 'i.id = r.item_id', 'LEFT');
        $this->db->join('tbl_users du', 'du.id = r.decided_by', 'LEFT');
        $this->db->join('tbl_users fu', 'fu.id = r.fulfilled_by', 'LEFT');
        $this->db->join('tbl_asset_assignments n', 'n.id = r.assignment_id', 'LEFT');
        $this->db->join('tbl_assets a', 'a.id = n.asset_id', 'LEFT');
    }

    /** Department heads see their department; employees see only their own requests. */
    private function scope(): void
    {
        (new Permissions())->applyScope('e.department_id', 'r.requester_employee_id');
    }
}
