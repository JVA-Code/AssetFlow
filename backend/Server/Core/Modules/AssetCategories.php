<?php

namespace Core\Modules;

use Core\Helpers\ActivityLog;
use Core\Helpers\Validator;
use Core\System\Main;

/**
 * Class AssetCategories
 *
 *   GET    /assetCategories            List (search, is_active, page, rows_per_page, sort_by, descending)
 *   GET    /assetCategories?options=1  Active categories for dropdowns
 *   GET    /assetCategories/{id}       One category
 *   POST   /assetCategories            Create
 *   PUT    /assetCategories/{id}       Update (code is locked once assets use it)
 *   DELETE /assetCategories/{id}       Archive (blocked while assets use it)
 *
 * The category code is the prefix of generated asset codes (LAP-2026-00001).
 *
 * @package Core\Modules
 */
class AssetCategories extends Main implements ModuleInterface
{
    const GET_PERMISSION_ALIAS = 'asset.view';
    const POST_PERMISSION_ALIAS = 'asset.create';
    const PUT_PERMISSION_ALIAS = 'asset.update';
    const DELETE_PERMISSION_ALIAS = 'asset.archive';
    const FILE_UPLOAD_PERMISSION_ALIAS = null;

    private const TABLE = 'tbl_asset_categories';

    private const COLUMNS = '
        c.id, c.category_code, c.category_name, c.description, c.is_active, c.created_at, c.updated_at,
        (SELECT COUNT(*) FROM tbl_assets a
          WHERE a.category_id = c.id AND a.deleted_at IS NULL) AS asset_count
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
            $this->db->orderBy('category_name', 'ASC');

            return $this->Messages->jsonSuccessResponse(
                $this->db->get(self::TABLE, null, 'id, category_code, category_name')
            );
        }

        if (!empty($payload['id'])) {
            $category = $this->find((int)$payload['id']);

            return $category
                ? $this->Messages->jsonSuccessResponse($category)
                : $this->Messages->jsonErrorNotFound('Category');
        }

        $this->db->where('c.deleted_at', null, 'IS');

        if (isset($payload['is_active']) && $payload['is_active'] !== '') {
            $this->db->where('c.is_active', (int)$payload['is_active']);
        }

        $this->whereSearch($payload['search'] ?? null, ['c.category_code', 'c.category_name']);

        $result = $this->paginate('tbl_asset_categories c', self::COLUMNS, [
            'category_code' => 'c.category_code',
            'category_name' => 'c.category_name',
            'asset_count' => 'asset_count',
            'is_active' => 'c.is_active',
        ], 'category_name', $payload);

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
        $errors += $this->codeFormatError($data);

        if ($errors) {
            return $this->Messages->jsonErrorValidation($errors);
        }

        $id = $this->db->insert(self::TABLE, $data);

        if (!$id || $this->hasDbError()) {
            return $this->Messages->jsonInternalError();
        }

        (new ActivityLog())->log('create', 'asset_category', $id, "Created category {$data['category_name']}", null, $data);

        return $this->Messages->jsonSuccessResponse($this->find($id), 'Category created.');
    }

    /**
     * @inheritDoc
     */
    public function httpPut($identity, array $payload)
    {
        $id = (int)$identity;
        $old = $this->find($id);

        if (!$old) {
            return $this->Messages->jsonErrorNotFound('Category');
        }

        $data = $this->clean($payload);

        // Existing asset codes were built from this prefix, so it stays fixed
        if ((int)$old['asset_count'] > 0) {
            $data['category_code'] = $old['category_code'];
        }

        $errors = (new Validator())->validate($data, $this->rules($id));
        $errors += $this->codeFormatError($data);

        if ($errors) {
            return $this->Messages->jsonErrorValidation($errors);
        }

        $this->db->where('id', $id);
        $this->db->update(self::TABLE, $data);

        if ($this->hasDbError()) {
            return $this->Messages->jsonInternalError();
        }

        (new ActivityLog())->log('update', 'asset_category', $id, "Updated category {$data['category_name']}", $old, $data);

        return $this->Messages->jsonSuccessResponse($this->find($id), 'Category updated.');
    }

    /**
     * @inheritDoc
     */
    public function httpDel($identity, array $payload)
    {
        $id = (int)$identity;
        $category = $this->find($id);

        if (!$category) {
            return $this->Messages->jsonErrorNotFound('Category');
        }

        if ((int)$category['asset_count'] > 0) {
            return $this->Messages->jsonFailResponse('Cannot archive: assets still use this category.', 409);
        }

        $this->db->where('id', $id);
        $this->db->update(self::TABLE, ['deleted_at' => $this->db->now(), 'is_active' => 0]);

        if ($this->hasDbError()) {
            return $this->Messages->jsonInternalError();
        }

        (new ActivityLog())->log('archive', 'asset_category', $id, "Archived category {$category['category_name']}", $category);

        return $this->Messages->jsonSuccessResponse(['id' => $id], 'Category archived.');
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
        $this->db->where('c.id', $id);
        $this->db->where('c.deleted_at', null, 'IS');

        return $this->db->getOne('tbl_asset_categories c', self::COLUMNS) ?: null;
    }

    private function clean(array $payload): array
    {
        $data = $this->trimPayload($this->onlyAccepted($payload, [
            'category_code', 'category_name', 'description', 'is_active',
        ]));

        if (isset($data['category_code'])) {
            $data['category_code'] = strtoupper($data['category_code']);
        }

        $data['is_active'] = isset($data['is_active']) ? (int)filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN) : 1;

        return $data;
    }

    private function rules(?int $id = null): array
    {
        return [
            'category_code' => 'required|min:2|max:10|unique:tbl_asset_categories,category_code,' . $id,
            'category_name' => 'required|max:100',
            'description' => 'nullable|max:255',
        ];
    }

    private function codeFormatError(array $data): array
    {
        $code = $data['category_code'] ?? '';

        return $code !== '' && !preg_match('/^[A-Z0-9]+$/', $code)
            ? ['category_code' => 'Use letters and numbers only (no spaces or dashes).']
            : [];
    }
}
