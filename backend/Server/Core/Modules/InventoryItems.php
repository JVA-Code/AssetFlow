<?php

namespace Core\Modules;

use Core\Helpers\ActivityLog;
use Core\Helpers\Validator;
use Core\System\Main;

/**
 * Class InventoryItems
 *
 *   GET    /inventoryItems             List (search, category_id, location_id, stock=low|out|ok,
 *                                      page, rows_per_page, sort_by, descending)
 *   GET    /inventoryItems?summary=1   Counts: total, low, out
 *   GET    /inventoryItems?options=1   Active items for dropdowns
 *   GET    /inventoryItems/{id}        One item
 *   POST   /inventoryItems             Create (code INV-00001 generated; stock starts at 0)
 *   PUT    /inventoryItems/{id}        Update details
 *   DELETE /inventoryItems/{id}        Archive (only when stock is 0)
 *
 * Quantity is never edited here; it is the sum of stock movements.
 * Low stock = on hand > 0 and <= reorder level. Out of stock = on hand 0.
 *
 * @package Core\Modules
 */
class InventoryItems extends Main implements ModuleInterface
{
    const GET_PERMISSION_ALIAS = 'asset.view';
    const POST_PERMISSION_ALIAS = 'asset.create';
    const PUT_PERMISSION_ALIAS = 'asset.update';
    const DELETE_PERMISSION_ALIAS = 'asset.archive';
    const FILE_UPLOAD_PERMISSION_ALIAS = null;

    private const TABLE = 'tbl_inventory_items';

    private const ON_HAND = 'COALESCE((SELECT SUM(m.quantity) FROM tbl_stock_movements m WHERE m.item_id = i.id), 0)';

    private const COLUMNS = "
        i.id, i.item_code, i.item_name, i.category_id, c.category_name,
        i.unit, i.reorder_level, i.location_id, l.location_name, i.description, i.is_active,
        i.created_at, i.updated_at,
        (COALESCE((SELECT SUM(m.quantity) FROM tbl_stock_movements m WHERE m.item_id = i.id), 0)) AS on_hand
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
            $this->db->where('deleted_at', null, 'IS');
            $this->db->where('is_active', 1);
            $this->db->orderBy('item_name', 'ASC');

            return $this->Messages->jsonSuccessResponse(
                $this->db->get('tbl_inventory_items', null, 'id, item_code, item_name, unit')
            );
        }

        if (!empty($payload['summary'])) {
            return $this->summary();
        }

        if (!empty($payload['id'])) {
            $item = $this->find((int)$payload['id']);

            return $item
                ? $this->Messages->jsonSuccessResponse($item)
                : $this->Messages->jsonErrorNotFound('Item');
        }

        $this->joins();
        $this->db->where('i.deleted_at', null, 'IS');

        foreach (['category_id', 'location_id'] as $filter) {
            if (!empty($payload[$filter])) {
                $this->db->where("i.$filter", (int)$payload[$filter]);
            }
        }

        switch ($payload['stock'] ?? '') {
            case 'out':
                $this->db->where(self::ON_HAND . ' <= 0');
                break;
            case 'low':
                $this->db->where(self::ON_HAND . ' > 0');
                $this->db->where(self::ON_HAND . ' <= i.reorder_level');
                break;
            case 'ok':
                $this->db->where(self::ON_HAND . ' > i.reorder_level');
                break;
        }

        $this->whereSearch($payload['search'] ?? null, ['i.item_code', 'i.item_name', 'c.category_name']);

        $result = $this->paginate('tbl_inventory_items i', self::COLUMNS, [
            'item_code' => 'i.item_code',
            'item_name' => 'i.item_name',
            'category_name' => 'c.category_name',
            'location_name' => 'l.location_name',
            'on_hand' => 'on_hand',
            'reorder_level' => 'i.reorder_level',
        ], 'item_name', $payload);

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

        $this->db->startTransaction();

        $code = $this->nextCode();

        $id = $code ? $this->db->insert(self::TABLE, $data + [
            'item_code' => $code,
            'created_by' => $this->auth('user_id'),
        ]) : false;

        if (!$id) {
            $this->db->rollback();
            $this->hasDbError();
            return $this->Messages->jsonInternalError();
        }

        $this->db->commit();

        (new ActivityLog())->log('create', 'inventory_item', $id, "Created item $code ({$data['item_name']})", null, $data + ['item_code' => $code]);

        return $this->Messages->jsonSuccessResponse($this->find($id), "Item $code created.");
    }

    /**
     * @inheritDoc
     */
    public function httpPut($identity, array $payload)
    {
        $id = (int)$identity;
        $old = $this->find($id);

        if (!$old) {
            return $this->Messages->jsonErrorNotFound('Item');
        }

        $data = $this->clean($payload);

        $errors = (new Validator())->validate($data, $this->rules());

        if ($errors) {
            return $this->Messages->jsonErrorValidation($errors);
        }

        $this->db->where('id', $id);
        $this->db->update(self::TABLE, $data);

        if ($this->hasDbError()) {
            return $this->Messages->jsonInternalError();
        }

        (new ActivityLog())->log('update', 'inventory_item', $id, "Updated item {$old['item_code']}", $old, $data);

        return $this->Messages->jsonSuccessResponse($this->find($id), 'Item updated.');
    }

    /**
     * @inheritDoc
     */
    public function httpDel($identity, array $payload)
    {
        $id = (int)$identity;
        $item = $this->find($id);

        if (!$item) {
            return $this->Messages->jsonErrorNotFound('Item');
        }

        if ((int)$item['on_hand'] !== 0) {
            return $this->Messages->jsonFailResponse('Cannot archive: stock on hand must be 0 first.', 409);
        }

        $this->db->where('id', $id);
        $this->db->update(self::TABLE, ['deleted_at' => $this->db->now(), 'is_active' => 0]);

        if ($this->hasDbError()) {
            return $this->Messages->jsonInternalError();
        }

        (new ActivityLog())->log('archive', 'inventory_item', $id, "Archived item {$item['item_code']}", $item);

        return $this->Messages->jsonSuccessResponse(['id' => $id], 'Item archived.');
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
        $this->db->where('i.deleted_at', null, 'IS');
        $row = $this->db->getOne('tbl_inventory_items i', '
            COUNT(*) AS total,
            COALESCE(SUM(' . self::ON_HAND . ' > 0 AND ' . self::ON_HAND . ' <= i.reorder_level), 0) AS low,
            COALESCE(SUM(' . self::ON_HAND . ' <= 0), 0) AS out_of_stock
        ');

        return $this->hasDbError()
            ? $this->Messages->jsonInternalError()
            : $this->Messages->jsonSuccessResponse([
                'total' => (int)$row['total'],
                'low' => (int)$row['low'],
                'out' => (int)$row['out_of_stock'],
            ]);
    }

    private function find(int $id): ?array
    {
        $this->joins();
        $this->db->where('i.id', $id);
        $this->db->where('i.deleted_at', null, 'IS');

        return $this->db->getOne('tbl_inventory_items i', self::COLUMNS) ?: null;
    }

    private function joins(): void
    {
        $this->db->join('tbl_asset_categories c', 'c.id = i.category_id', 'LEFT');
        $this->db->join('tbl_locations l', 'l.id = i.location_id', 'LEFT');
    }

    /**
     * INV-00001. Uses the shared counter table with year 0 (never resets).
     * Raw SQL: the builder has no LAST_INSERT_ID(expr) upsert.
     */
    private function nextCode(): ?string
    {
        $this->db->rawQuery(
            "INSERT INTO tbl_asset_sequences (prefix, year, last_seq) VALUES ('INV', 0, LAST_INSERT_ID(1))
             ON DUPLICATE KEY UPDATE last_seq = LAST_INSERT_ID(last_seq + 1)"
        );

        if ($this->hasDbError()) {
            return null;
        }

        $seq = (int)($this->db->rawQueryOne('SELECT LAST_INSERT_ID() AS seq')['seq'] ?? 0);

        return 'INV-' . str_pad((string)$seq, 5, '0', STR_PAD_LEFT);
    }

    private function clean(array $payload): array
    {
        $data = $this->trimPayload($this->onlyAccepted($payload, [
            'item_name', 'category_id', 'unit', 'reorder_level', 'location_id', 'description', 'is_active',
        ]));

        $data['unit'] = $data['unit'] ?? 'pcs';
        $data['reorder_level'] = $data['reorder_level'] ?? 0;
        $data['is_active'] = isset($data['is_active']) ? (int)filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN) : 1;

        foreach (['category_id', 'location_id', 'description'] as $nullable) {
            $data[$nullable] = $data[$nullable] ?? null;
        }

        return $data;
    }

    private function rules(): array
    {
        return [
            'item_name' => 'required|max:150',
            'category_id' => 'nullable|int|exists:tbl_asset_categories,id',
            'unit' => 'required|max:20',
            'reorder_level' => 'required|int',
            'location_id' => 'nullable|int|exists:tbl_locations,id',
            'description' => 'nullable|max:255',
        ];
    }
}
