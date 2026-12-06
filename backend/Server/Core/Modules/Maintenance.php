<?php

namespace Core\Modules;

use Core\Helpers\ActivityLog;
use Core\Helpers\Validator;
use Core\Security\Permissions;
use Core\System\Main;

/**
 * Class Maintenance
 *
 *   GET  /maintenance                 List (search, status, maintenance_type, asset_id,
 *                                     page, rows_per_page, sort_by, descending)
 *   GET  /maintenance?summary=1       Counts: open, in_progress, overdue, completed
 *   GET  /maintenance?assets=1        Assets a ticket can be raised for
 *   GET  /maintenance/{id}            One ticket
 *   POST /maintenance                 Create { asset_id, maintenance_type, title, description?,
 *                                      scheduled_date?, technician? }
 *   PUT  /maintenance/{id}            Edit details, or change state with "action":
 *          (no action)  edit title, type, description, scheduled_date, technician, cost
 *          start        asset must be available or under_maintenance; asset -> under_maintenance
 *          complete     { resolution, cost?, asset_condition } asset -> available
 *          cancel       an in-progress ticket puts the asset back to its earlier status
 *
 * A ticket stays "open" (scheduled) without touching the asset until work starts.
 * Only one ticket per asset can be open or in progress at a time.
 *
 * @package Core\Modules
 */
class Maintenance extends Main implements ModuleInterface
{
    const GET_PERMISSION_ALIAS = 'maintenance.view';
    const POST_PERMISSION_ALIAS = 'maintenance.manage';
    const PUT_PERMISSION_ALIAS = 'maintenance.manage';
    const DELETE_PERMISSION_ALIAS = null;
    const FILE_UPLOAD_PERMISSION_ALIAS = null;

    private const TYPES = 'preventive,corrective,inspection';
    private const CONDITIONS = 'new,good,fair,poor,damaged';

    private const COLUMNS = "
        m.id, CONCAT('MNT-', LPAD(m.id, 5, '0')) AS ticket_no,
        m.asset_id, a.asset_code, a.asset_name, a.status AS asset_status, a.condition_status AS asset_condition,
        m.maintenance_type, m.title, m.description, m.scheduled_date, m.technician, m.status,
        m.started_at, m.completed_at, m.cost, m.resolution, m.created_at,
        u.username AS created_by,
        (m.status = 'open' AND m.scheduled_date IS NOT NULL AND m.scheduled_date < CURDATE()) AS is_overdue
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
        if (!empty($payload['assets'])) {
            return $this->eligibleAssets();
        }

        if (!empty($payload['summary'])) {
            return $this->summary();
        }

        if (!empty($payload['id'])) {
            $row = $this->find((int)$payload['id']);

            return $row
                ? $this->Messages->jsonSuccessResponse($row)
                : $this->Messages->jsonErrorNotFound('Ticket');
        }

        $this->joins();
        $this->scope();

        foreach (['status', 'maintenance_type'] as $filter) {
            if (!empty($payload[$filter])) {
                $this->db->where("m.$filter", $payload[$filter]);
            }
        }

        if (!empty($payload['asset_id'])) {
            $this->db->where('m.asset_id', (int)$payload['asset_id']);
        }

        if (($payload['state'] ?? '') === 'overdue') {
            $this->db->where('m.status', 'open');
            $this->db->where('m.scheduled_date < CURDATE()');
        }

        $this->whereSearch($payload['search'] ?? null, [
            'a.asset_code', 'a.asset_name', 'm.title', 'm.technician',
        ]);

        $result = $this->paginate('tbl_maintenance_records m', self::COLUMNS, [
            'ticket_no' => 'm.id',
            'asset_code' => 'a.asset_code',
            'title' => 'm.title',
            'scheduled_date' => 'm.scheduled_date',
            'status' => 'm.status',
            'cost' => 'm.cost',
            'created_at' => 'm.id',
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
            'asset_id', 'maintenance_type', 'title', 'description', 'scheduled_date', 'technician',
        ]));
        $data['maintenance_type'] = $data['maintenance_type'] ?? 'corrective';

        $errors = (new Validator())->validate($data, [
            'asset_id' => 'required|int|exists:tbl_assets,id',
            'maintenance_type' => 'required|in:' . self::TYPES,
            'title' => 'required|max:150',
            'description' => 'nullable|max:500',
            'scheduled_date' => 'nullable|date',
            'technician' => 'nullable|max:120',
        ]);

        if (empty($errors['asset_id'])) {
            $this->db->where('id', (int)$data['asset_id']);
            $status = $this->db->getValue('tbl_assets', 'status');

            if (in_array($status, ['lost', 'disposed'], true)) {
                $errors['asset_id'] = 'A ' . $status . ' asset cannot be serviced.';
            } elseif ($this->hasLiveTicket((int)$data['asset_id'])) {
                $errors['asset_id'] = 'This asset already has an open or in-progress ticket.';
            }
        }

        if ($errors) {
            return $this->Messages->jsonErrorValidation($errors);
        }

        $id = $this->db->insert('tbl_maintenance_records', $data + [
            'created_by' => $this->auth('user_id'),
        ]);

        if (!$id) {
            $this->hasDbError();
            return $this->Messages->jsonInternalError();
        }

        $row = $this->find($id);

        (new ActivityLog())->log('create', 'maintenance', $id, "Opened {$row['ticket_no']} for {$row['asset_code']}", null, $data);

        return $this->Messages->jsonSuccessResponse($row, "{$row['ticket_no']} created.");
    }

    /**
     * @inheritDoc
     */
    public function httpPut($identity, array $payload)
    {
        $id = (int)$identity;
        $action = $payload['action'] ?? 'update';

        if (!in_array($action, ['update', 'start', 'complete', 'cancel'], true)) {
            return $this->Messages->jsonErrorValidation(['action' => 'Unknown action.']);
        }

        $this->db->startTransaction();

        $this->db->where('id', $id);
        $this->db->setQueryOption('FOR UPDATE');
        $ticket = $this->db->getOne('tbl_maintenance_records');

        if (!$ticket) {
            $this->db->rollback();
            return $this->Messages->jsonErrorNotFound('Ticket');
        }

        if (in_array($ticket['status'], ['completed', 'cancelled'], true)) {
            $this->db->rollback();
            return $this->Messages->jsonFailResponse("This ticket is already {$ticket['status']}.", 409);
        }

        $this->db->where('id', (int)$ticket['asset_id']);
        $this->db->setQueryOption('FOR UPDATE');
        $asset = $this->db->getOne('tbl_assets', 'id, asset_code, status');

        $result = $this->{'do' . ucfirst($action)}($ticket, $asset, $payload);

        if ($result !== true) {
            $this->db->rollback();
            return $result;
        }

        $this->db->commit();

        $row = $this->find($id);

        (new ActivityLog())->log($action, 'maintenance', $id, ucfirst($action) . " {$row['ticket_no']} ({$row['asset_code']})", $ticket, $payload);

        return $this->Messages->jsonSuccessResponse($row, $this->doneMessage($action, $row));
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

    // ---- actions: each returns true on success, or a ready response to send back ----

    private function doUpdate(array $ticket, array $asset, array $payload)
    {
        $data = $this->trimPayload($this->onlyAccepted($payload, [
            'maintenance_type', 'title', 'description', 'scheduled_date', 'technician', 'cost',
        ]));
        $data['maintenance_type'] = $data['maintenance_type'] ?? $ticket['maintenance_type'];

        foreach (['description', 'scheduled_date', 'technician', 'cost'] as $nullable) {
            $data[$nullable] = $data[$nullable] ?? null;
        }

        $errors = (new Validator())->validate($data, [
            'maintenance_type' => 'required|in:' . self::TYPES,
            'title' => 'required|max:150',
            'description' => 'nullable|max:500',
            'scheduled_date' => 'nullable|date',
            'technician' => 'nullable|max:120',
            'cost' => 'nullable|decimal',
        ]);

        if ($errors) {
            return $this->Messages->jsonErrorValidation($errors);
        }

        $this->db->where('id', (int)$ticket['id']);
        $this->db->update('tbl_maintenance_records', $data);

        return $this->hasDbError() ? $this->Messages->jsonInternalError() : true;
    }

    private function doStart(array $ticket, array $asset, array $payload)
    {
        if ($ticket['status'] !== 'open') {
            return $this->Messages->jsonFailResponse('Only an open ticket can be started.', 409);
        }

        if (!in_array($asset['status'], ['available', 'under_maintenance'], true)) {
            return $this->Messages->jsonErrorValidation([
                'status' => $asset['status'] === 'assigned'
                    ? 'The asset is assigned. Return it before starting work.'
                    : "A {$asset['status']} asset cannot be serviced.",
            ]);
        }

        $this->db->where('id', (int)$ticket['id']);
        $this->db->update('tbl_maintenance_records', [
            'status' => 'in_progress',
            'started_at' => $this->db->now(),
            'previous_status' => $asset['status'],
        ]);

        return !$this->hasDbError()
            && $this->moveAsset($asset, 'under_maintenance', null, "Maintenance #{$ticket['id']} started")
            ? true
            : $this->Messages->jsonInternalError();
    }

    private function doComplete(array $ticket, array $asset, array $payload)
    {
        $data = $this->trimPayload($this->onlyAccepted($payload, ['resolution', 'cost', 'asset_condition']));
        $data['cost'] = $data['cost'] ?? ($ticket['cost'] ?? null);

        $errors = (new Validator())->validate($data, [
            'resolution' => 'required|max:500',
            'cost' => 'nullable|decimal',
            'asset_condition' => 'required|in:' . self::CONDITIONS,
        ]);

        if ($errors) {
            return $this->Messages->jsonErrorValidation($errors);
        }

        // Work can be recorded on a ticket that was never formally started
        $this->db->where('id', (int)$ticket['id']);
        $this->db->update('tbl_maintenance_records', [
            'status' => 'completed',
            'started_at' => $ticket['started_at'] ?? $this->db->now(),
            'completed_at' => $this->db->now(),
            'resolution' => $data['resolution'],
            'cost' => $data['cost'],
        ]);

        if ($this->hasDbError()) {
            return $this->Messages->jsonInternalError();
        }

        // An asset out on assignment keeps its status; only the condition is updated
        $back = $asset['status'] === 'under_maintenance' ? 'available' : $asset['status'];

        return $this->moveAsset($asset, $back, $data['asset_condition'], "Maintenance #{$ticket['id']} completed")
            ? true
            : $this->Messages->jsonInternalError();
    }

    private function doCancel(array $ticket, array $asset, array $payload)
    {
        $this->db->where('id', (int)$ticket['id']);
        $this->db->update('tbl_maintenance_records', ['status' => 'cancelled']);

        if ($this->hasDbError()) {
            return $this->Messages->jsonInternalError();
        }

        if ($ticket['status'] === 'in_progress' && $asset['status'] === 'under_maintenance') {
            $back = $ticket['previous_status'] ?: 'available';

            // Returned-damaged assets were already under maintenance before the ticket
            return $this->moveAsset($asset, $back, null, "Maintenance #{$ticket['id']} cancelled")
                ? true
                : $this->Messages->jsonInternalError();
        }

        return true;
    }

    // ---- helpers ----

    private function moveAsset(array $asset, string $to, ?string $condition, string $remarks): bool
    {
        $fields = ['status' => $to];

        if ($condition !== null) {
            $fields['condition_status'] = $condition;
        }

        $this->db->where('id', (int)$asset['id']);
        $this->db->update('tbl_assets', $fields);

        if ($this->hasDbError()) {
            return false;
        }

        if ($to !== $asset['status']) {
            $this->db->insert('tbl_asset_status_history', [
                'asset_id' => (int)$asset['id'],
                'from_status' => $asset['status'],
                'to_status' => $to,
                'remarks' => $remarks,
                'changed_by' => $this->auth('user_id'),
            ]);
        }

        return !$this->hasDbError();
    }

    private function doneMessage(string $action, array $row): string
    {
        return [
            'update' => "{$row['ticket_no']} updated.",
            'start' => "{$row['ticket_no']} started. {$row['asset_code']} is now Under Maintenance.",
            'complete' => "{$row['ticket_no']} completed.",
            'cancel' => "{$row['ticket_no']} cancelled.",
        ][$action];
    }

    private function hasLiveTicket(int $asset_id): bool
    {
        $this->db->where('asset_id', $asset_id);
        $this->db->where('status', ['open', 'in_progress'], 'IN');

        return $this->db->has('tbl_maintenance_records');
    }

    private function summary()
    {
        $this->db->join('tbl_assets a', 'a.id = m.asset_id');
        $this->scope();

        $row = $this->db->getOne('tbl_maintenance_records m', "
            COALESCE(SUM(m.status = 'open'), 0) AS open_count,
            COALESCE(SUM(m.status = 'in_progress'), 0) AS in_progress,
            COALESCE(SUM(m.status = 'open' AND m.scheduled_date IS NOT NULL AND m.scheduled_date < CURDATE()), 0) AS overdue,
            COALESCE(SUM(m.status = 'completed'), 0) AS completed
        ");

        return $this->hasDbError()
            ? $this->Messages->jsonInternalError()
            : $this->Messages->jsonSuccessResponse([
                'open' => (int)$row['open_count'],
                'in_progress' => (int)$row['in_progress'],
                'overdue' => (int)$row['overdue'],
                'completed' => (int)$row['completed'],
            ]);
    }

    private function eligibleAssets()
    {
        $this->db->where('a.deleted_at', null, 'IS');
        $this->db->where('a.status', ['lost', 'disposed'], 'NOT IN');
        $this->scope();
        $this->db->orderBy('a.asset_code', 'ASC');

        $rows = $this->db->get('tbl_assets a', null, 'a.id, a.asset_code, a.asset_name, a.status');

        return $this->hasDbError()
            ? $this->Messages->jsonInternalError()
            : $this->Messages->jsonSuccessResponse($rows);
    }

    private function find(int $id): ?array
    {
        $this->joins();
        $this->scope();
        $this->db->where('m.id', $id);

        return $this->db->getOne('tbl_maintenance_records m', self::COLUMNS) ?: null;
    }

    private function joins(): void
    {
        $this->db->join('tbl_assets a', 'a.id = m.asset_id');
        $this->db->join('tbl_users u', 'u.id = m.created_by', 'LEFT');
    }

    private function scope(): void
    {
        (new Permissions())->applyScope('a.department_id', 'a.custodian_employee_id');
    }
}
