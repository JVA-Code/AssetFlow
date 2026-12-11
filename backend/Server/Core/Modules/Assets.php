<?php

namespace Core\Modules;

use Core\Helpers\ActivityLog;
use Core\Helpers\Settings;
use Core\Helpers\Validator;
use Core\Security\Permissions;
use Core\System\Main;

/**
 * Class Assets
 *
 *   GET    /assets                 List (search, category_id, status, condition_status,
 *                                  department_id, location_id, page, rows_per_page, sort_by, descending)
 *   GET    /assets?summary=1       Counts per status (respects data scope)
 *   GET    /assets?code=LAP-2026-00001   One asset by its code (used by the mobile QR scanner)
 *   GET    /assets/{id}            One asset with its status history
 *   POST   /assets                 Create; asset code is generated (e.g. LAP-2026-00001)
 *   PUT    /assets/{id}            Update details; optional status + remarks
 *   DELETE /assets/{id}            Archive (blocked while assigned)
 *
 * Status rules:
 *   - New assets start as "available"
 *   - Manual changes: available / under_maintenance / lost
 *   - "assigned" and "disposed" are set only by the Assignments and Disposal modules,
 *     and an assigned asset cannot be changed by hand
 *
 * @package Core\Modules
 */
class Assets extends Main implements ModuleInterface
{
    const GET_PERMISSION_ALIAS = 'asset.view';
    const POST_PERMISSION_ALIAS = 'asset.create';
    const PUT_PERMISSION_ALIAS = 'asset.update';
    const DELETE_PERMISSION_ALIAS = 'asset.archive';
    const FILE_UPLOAD_PERMISSION_ALIAS = null;

    private const TABLE = 'tbl_assets';

    private const CONDITIONS = 'new,good,fair,poor,damaged';
    private const MANUAL_STATUSES = 'available,under_maintenance,lost';

    private const COLUMNS = "
        a.id, a.asset_code, a.category_id, c.category_name, c.category_code,
        a.asset_name, a.brand, a.model, a.serial_no, a.description,
        a.purchase_date, a.purchase_cost, a.supplier, a.warranty_expiry,
        a.condition_status, a.status,
        a.department_id, d.department_name,
        a.location_id, l.location_name,
        a.custodian_employee_id,
        TRIM(CONCAT_WS(' ', e.first_name, e.last_name)) AS custodian_name,
        a.created_at, a.updated_at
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
        if (!empty($payload['summary'])) {
            return $this->summary();
        }

        if (!empty($payload['id']) || !empty($payload['code'])) {
            // The mobile app looks an asset up by the code printed in its QR label
            $asset = !empty($payload['id'])
                ? $this->find((int)$payload['id'])
                : $this->findByCode((string)$payload['code']);

            if (!$asset) {
                return $this->Messages->jsonErrorNotFound('Asset');
            }

            $asset['history'] = $this->history((int)$asset['id']);

            return $this->Messages->jsonSuccessResponse($asset);
        }

        $this->joins();
        $this->db->where('a.deleted_at', null, 'IS');
        (new Permissions())->applyScope('a.department_id', 'a.custodian_employee_id');

        foreach (['category_id', 'department_id', 'location_id'] as $filter) {
            if (!empty($payload[$filter])) {
                $this->db->where("a.$filter", (int)$payload[$filter]);
            }
        }

        foreach (['status', 'condition_status'] as $filter) {
            if (!empty($payload[$filter])) {
                $this->db->where("a.$filter", $payload[$filter]);
            }
        }

        $this->whereSearch($payload['search'] ?? null, [
            'a.asset_code', 'a.asset_name', 'a.serial_no', 'a.brand', 'a.model',
        ]);

        $result = $this->paginate('tbl_assets a', self::COLUMNS, [
            'asset_code' => 'a.asset_code',
            'asset_name' => 'a.asset_name',
            'category_name' => 'c.category_name',
            'department_name' => 'd.department_name',
            'location_name' => 'l.location_name',
            'condition_status' => 'a.condition_status',
            'status' => 'a.status',
            'purchase_date' => 'a.purchase_date',
            'created_at' => 'a.created_at',
        ], 'created_at', $payload);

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
        $errors += $this->categoryError($data);
        $errors += $this->serialError($data);

        if ($errors) {
            return $this->Messages->jsonErrorValidation($errors);
        }

        $this->db->startTransaction();

        $this->db->where('id', (int)$data['category_id']);
        $prefix = $this->db->getValue('tbl_asset_categories', 'category_code');

        $code = $this->nextCode($prefix);

        if (!$code) {
            $this->db->rollback();
            return $this->Messages->jsonInternalError();
        }

        $id = $this->db->insert(self::TABLE, $data + [
            'asset_code' => $code,
            'status' => 'available',
            'created_by' => $this->auth('user_id'),
        ]);

        if (!$id || !$this->logStatus($id, null, 'available', 'Asset registered')) {
            $this->db->rollback();
            $this->hasDbError();
            return $this->Messages->jsonInternalError();
        }

        $this->db->commit();

        (new ActivityLog())->log('create', 'asset', $id, "Registered asset $code ({$data['asset_name']})", null, $data + ['asset_code' => $code]);

        return $this->Messages->jsonSuccessResponse($this->find($id), "Asset $code registered.");
    }

    /**
     * @inheritDoc
     */
    public function httpPut($identity, array $payload)
    {
        $id = (int)$identity;
        $old = $this->find($id);

        if (!$old) {
            return $this->Messages->jsonErrorNotFound('Asset');
        }

        $data = $this->clean($payload);

        // Category sets the code prefix, so it cannot change after registration
        $data['category_id'] = $old['category_id'];

        $errors = (new Validator())->validate($data, $this->rules($id));
        $errors += $this->serialError($data, $id);

        // Optional status change
        $new_status = $this->trimPayload($payload['status'] ?? null) ?? $old['status'];
        $remarks = $this->trimPayload($payload['remarks'] ?? null);

        if ($new_status !== $old['status']) {
            if (in_array($old['status'], ['assigned', 'disposed'], true)) {
                $errors['status'] = $old['status'] === 'assigned'
                    ? 'This asset is assigned. Return it first.'
                    : 'Disposed assets cannot be changed.';
            } elseif (!in_array($new_status, explode(',', self::MANUAL_STATUSES), true)) {
                $errors['status'] = 'Status is invalid. Assignments and disposal are handled in their own modules.';
            } elseif ($remarks !== null && mb_strlen($remarks) > 255) {
                $errors['remarks'] = 'Remarks must be at most 255 characters.';
            }
        }

        if ($errors) {
            return $this->Messages->jsonErrorValidation($errors);
        }

        $this->db->startTransaction();

        $this->db->where('id', $id);
        $this->db->update(self::TABLE, $data + ['status' => $new_status]);

        if ($this->hasDbError()
            || ($new_status !== $old['status'] && !$this->logStatus($id, $old['status'], $new_status, $remarks))) {
            $this->db->rollback();
            return $this->Messages->jsonInternalError();
        }

        $this->db->commit();

        (new ActivityLog())->log('update', 'asset', $id, "Updated asset {$old['asset_code']}", $old, $data + ['status' => $new_status]);

        $asset = $this->find($id);
        $asset['history'] = $this->history($id);

        return $this->Messages->jsonSuccessResponse($asset, 'Asset updated.');
    }

    /**
     * @inheritDoc
     */
    public function httpDel($identity, array $payload)
    {
        $id = (int)$identity;
        $asset = $this->find($id);

        if (!$asset) {
            return $this->Messages->jsonErrorNotFound('Asset');
        }

        if ($asset['status'] === 'assigned') {
            return $this->Messages->jsonFailResponse('Cannot archive an assigned asset. Return it first.', 409);
        }

        $this->db->where('id', $id);
        $this->db->update(self::TABLE, ['deleted_at' => $this->db->now()]);

        if ($this->hasDbError()) {
            return $this->Messages->jsonInternalError();
        }

        (new ActivityLog())->log('archive', 'asset', $id, "Archived asset {$asset['asset_code']}", $asset);

        return $this->Messages->jsonSuccessResponse(['id' => $id], 'Asset archived.');
    }

    /**
     * @inheritDoc
     */
    public function httpFileUpload($identity, array $payload)
    {
        return $this->Messages->jsonErrorRequestMethodNotServed();
    }

    /**
     * Counts per status within the user's data scope
     */
    private function summary()
    {
        $this->db->where('a.deleted_at', null, 'IS');
        (new Permissions())->applyScope('a.department_id', 'a.custodian_employee_id');
        $this->db->groupBy('a.status');
        $rows = $this->db->get('tbl_assets a', null, 'a.status, COUNT(*) AS total');

        if ($this->hasDbError()) {
            return $this->Messages->jsonInternalError();
        }

        $counts = ['available' => 0, 'assigned' => 0, 'under_maintenance' => 0, 'lost' => 0, 'disposed' => 0];

        foreach ($rows as $row) {
            $counts[$row['status']] = (int)$row['total'];
        }

        return $this->Messages->jsonSuccessResponse(['total' => array_sum($counts)] + $counts);
    }

    /**
     * Find a non-archived asset the user is allowed to see
     */
    private function find(int $id): ?array
    {
        $this->joins();
        $this->db->where('a.id', $id);
        $this->db->where('a.deleted_at', null, 'IS');
        (new Permissions())->applyScope('a.department_id', 'a.custodian_employee_id');

        return $this->db->getOne('tbl_assets a', self::COLUMNS) ?: null;
    }

    /**
     * Find a non-archived asset by its asset code (QR label content)
     */
    private function findByCode(string $code): ?array
    {
        $this->joins();
        $this->db->where('a.asset_code', strtoupper(trim($code)));
        $this->db->where('a.deleted_at', null, 'IS');
        (new Permissions())->applyScope('a.department_id', 'a.custodian_employee_id');

        return $this->db->getOne('tbl_assets a', self::COLUMNS) ?: null;
    }

    private function joins(): void
    {
        $this->db->join('tbl_asset_categories c', 'c.id = a.category_id');
        $this->db->join('tbl_departments d', 'd.id = a.department_id', 'LEFT');
        $this->db->join('tbl_locations l', 'l.id = a.location_id', 'LEFT');
        $this->db->join('tbl_employees e', 'e.id = a.custodian_employee_id', 'LEFT');
    }

    private function history(int $asset_id): array
    {
        $this->db->join('tbl_users u', 'u.id = h.changed_by', 'LEFT');
        $this->db->where('h.asset_id', $asset_id);
        $this->db->orderBy('h.id', 'DESC');

        return $this->db->get('tbl_asset_status_history h', null, 'h.id, h.from_status, h.to_status, h.remarks, h.created_at, u.username AS changed_by') ?: [];
    }

    private function logStatus(int $asset_id, ?string $from, string $to, ?string $remarks): bool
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

    /**
     * Next asset code from the "asset_code_format" setting, e.g. {PREFIX}-{YYYY}-{SEQ5}.
     * The counter row is bumped atomically so two users never get the same number.
     * (Raw SQL here: the builder has no LAST_INSERT_ID(expr) upsert.)
     */
    private function nextCode(string $prefix): ?string
    {
        $year = (int)date('Y');

        $this->db->rawQuery(
            'INSERT INTO tbl_asset_sequences (prefix, year, last_seq) VALUES (?, ?, LAST_INSERT_ID(1))
             ON DUPLICATE KEY UPDATE last_seq = LAST_INSERT_ID(last_seq + 1)',
            [$prefix, $year]
        );

        if ($this->hasDbError()) {
            return null;
        }

        $seq = (int)($this->db->rawQueryOne('SELECT LAST_INSERT_ID() AS seq')['seq'] ?? 0);
        $format = (new Settings())->get('asset_code_format', '{PREFIX}-{YYYY}-{SEQ5}');

        $code = str_replace(['{PREFIX}', '{YYYY}'], [$prefix, (string)$year], $format);

        return preg_replace_callback('/\{SEQ(\d+)\}/', fn ($m) => str_pad((string)$seq, (int)$m[1], '0', STR_PAD_LEFT), $code);
    }

    private function clean(array $payload): array
    {
        $data = $this->trimPayload($this->onlyAccepted($payload, [
            'category_id', 'asset_name', 'brand', 'model', 'serial_no', 'description',
            'purchase_date', 'purchase_cost', 'supplier', 'warranty_expiry',
            'condition_status', 'department_id', 'location_id',
        ]));

        $data['condition_status'] = $data['condition_status'] ?? 'new';

        // Every column is always written so clearing a field in the form really clears it
        foreach (['brand', 'model', 'serial_no', 'description', 'purchase_date', 'purchase_cost',
                  'supplier', 'warranty_expiry', 'department_id', 'location_id'] as $nullable) {
            $data[$nullable] = $data[$nullable] ?? null;
        }

        return $data;
    }

    private function rules(?int $id = null): array
    {
        return [
            'category_id' => 'required|int|exists:tbl_asset_categories,id',
            'asset_name' => 'required|max:150',
            'brand' => 'nullable|max:80',
            'model' => 'nullable|max:80',
            'serial_no' => 'nullable|max:100',
            'purchase_date' => 'nullable|date',
            'purchase_cost' => 'nullable|decimal',
            'supplier' => 'nullable|max:120',
            'warranty_expiry' => 'nullable|date',
            'condition_status' => 'required|in:' . self::CONDITIONS,
            'department_id' => 'nullable|int|exists:tbl_departments,id',
            'location_id' => 'nullable|int|exists:tbl_locations,id',
        ];
    }

    /**
     * New assets can only use an active category
     */
    private function categoryError(array $data): array
    {
        if (empty($data['category_id'])) {
            return [];
        }

        $this->db->where('id', (int)$data['category_id']);
        $this->db->where('is_active', 1);

        return $this->db->has('tbl_asset_categories') ? [] : ['category_id' => 'This category is inactive.'];
    }

    /**
     * Serial numbers should be unique among live assets
     */
    private function serialError(array $data, ?int $id = null): array
    {
        if (empty($data['serial_no'])) {
            return [];
        }

        $this->db->where('serial_no', $data['serial_no']);
        $this->db->where('deleted_at', null, 'IS');
        if ($id) {
            $this->db->where('id', $id, '<>');
        }

        return $this->db->has(self::TABLE) ? ['serial_no' => 'Another asset already has this serial number.'] : [];
    }
}
