<?php

namespace Core\Modules;

use Core\Helpers\ActivityLog;
use Core\Helpers\Validator;
use Core\System\Main;

/**
 * Class StockMovements
 *
 *   GET  /stockMovements?item_id=1   History of one item (page, rows_per_page)
 *   POST /stockMovements             Record a movement
 *          { item_id, movement_type: in|out|adjust, quantity, unit_cost?, department_id?,
 *            reference_no?, remarks? }
 *
 * in / out: quantity is a positive number; out cannot exceed stock on hand.
 * adjust:   quantity is signed and non-zero (e.g. -3 after a recount); remarks required.
 * Movements are never edited or deleted. Correct a mistake with an adjustment.
 *
 * @package Core\Modules
 */
class StockMovements extends Main implements ModuleInterface
{
    const GET_PERMISSION_ALIAS = 'asset.view';
    const POST_PERMISSION_ALIAS = 'asset.update';
    const PUT_PERMISSION_ALIAS = null;
    const DELETE_PERMISSION_ALIAS = null;
    const FILE_UPLOAD_PERMISSION_ALIAS = null;

    public function __construct()
    {
        parent::__construct();
    }

    /**
     * @inheritDoc
     */
    public function httpGet(array $payload)
    {
        if (empty($payload['item_id'])) {
            return $this->Messages->jsonErrorMissingParameters('item_id');
        }

        $this->db->join('tbl_users u', 'u.id = m.created_by', 'LEFT');
        $this->db->join('tbl_departments d', 'd.id = m.department_id', 'LEFT');
        $this->db->where('m.item_id', (int)$payload['item_id']);

        $result = $this->paginate('tbl_stock_movements m', '
            m.id, m.movement_type, m.quantity, m.unit_cost, m.reference_no, m.remarks, m.created_at,
            d.department_name, u.username AS created_by
        ', ['created_at' => 'm.id'], 'created_at', $payload + ['descending' => $payload['descending'] ?? 'true']);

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
            'item_id', 'movement_type', 'quantity', 'unit_cost', 'department_id', 'reference_no', 'remarks',
        ]));

        $errors = (new Validator())->validate($data, [
            'item_id' => 'required|int|exists:tbl_inventory_items,id',
            'movement_type' => 'required|in:in,out,adjust',
            'quantity' => 'required|int',
            'unit_cost' => 'nullable|decimal',
            'department_id' => 'nullable|int|exists:tbl_departments,id',
            'reference_no' => 'nullable|max:60',
            'remarks' => 'nullable|max:255',
        ]);

        $quantity = (int)($data['quantity'] ?? 0);
        $type = $data['movement_type'] ?? '';

        if (empty($errors['quantity'])) {
            if (in_array($type, ['in', 'out'], true) && $quantity <= 0) {
                $errors['quantity'] = 'Quantity must be greater than 0.';
            } elseif ($type === 'adjust' && $quantity === 0) {
                $errors['quantity'] = 'Adjustment cannot be 0.';
            } elseif (abs($quantity) > 1000000) {
                $errors['quantity'] = 'Quantity is too large.';
            }
        }

        if ($type === 'adjust' && empty($data['remarks'])) {
            $errors['remarks'] = 'Remarks are required for an adjustment.';
        }

        if ($errors) {
            return $this->Messages->jsonErrorValidation($errors);
        }

        $signed = $type === 'out' ? -$quantity : $quantity;

        // Lock the item row so two simultaneous issues cannot both pass the stock check
        $this->db->startTransaction();

        $this->db->where('id', (int)$data['item_id']);
        $this->db->setQueryOption('FOR UPDATE');
        $this->db->getOne('tbl_inventory_items', 'id');

        $this->db->where('item_id', (int)$data['item_id']);
        $on_hand = (int)$this->db->getValue('tbl_stock_movements', 'COALESCE(SUM(quantity), 0)');

        if ($on_hand + $signed < 0) {
            $this->db->rollback();

            return $this->Messages->jsonErrorValidation([
                'quantity' => $type === 'out'
                    ? "Only $on_hand in stock."
                    : "Stock cannot go below 0 (on hand: $on_hand).",
            ]);
        }

        $id = $this->db->insert('tbl_stock_movements', [
            'item_id' => (int)$data['item_id'],
            'movement_type' => $type,
            'quantity' => $signed,
            'unit_cost' => $type === 'in' ? ($data['unit_cost'] ?? null) : null,
            'department_id' => $type === 'out' ? ($data['department_id'] ?? null) : null,
            'reference_no' => $data['reference_no'] ?? null,
            'remarks' => $data['remarks'] ?? null,
            'created_by' => $this->auth('user_id'),
        ]);

        if (!$id) {
            $this->db->rollback();
            $this->hasDbError();
            return $this->Messages->jsonInternalError();
        }

        $this->db->commit();

        $item = (new InventoryItems())->httpGet(['id' => $data['item_id']]);
        $item = json_decode($item, true)['data'] ?? null;

        (new ActivityLog())->log(
            'stock_' . $type,
            'inventory_item',
            (int)$data['item_id'],
            "Stock $type " . abs($signed) . " of {$item['item_code']}",
            ['on_hand' => $on_hand],
            ['on_hand' => $on_hand + $signed]
        );

        return $this->Messages->jsonSuccessResponse($item, 'Stock updated.');
    }

    /**
     * @inheritDoc
     */
    public function httpPut($identity, array $payload)
    {
        return $this->Messages->jsonErrorRequestMethodNotServed();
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
}
