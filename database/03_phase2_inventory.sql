-- =============================================================
-- AssetFlow - Phase 2: Inventory (consumables and stock)
-- Run after 02_phase2_assets.sql
-- =============================================================

CREATE TABLE tbl_inventory_items (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  item_code     VARCHAR(20)  NOT NULL,            -- INV-00001
  item_name     VARCHAR(150) NOT NULL,
  category_id   INT UNSIGNED NULL,
  unit          VARCHAR(20)  NOT NULL DEFAULT 'pcs',
  reorder_level INT UNSIGNED NOT NULL DEFAULT 0,  -- low-stock warning at or below this
  location_id   INT UNSIGNED NULL,                -- where it is stored
  description   VARCHAR(255) NULL,
  is_active     TINYINT(1)   NOT NULL DEFAULT 1,
  created_by    INT UNSIGNED NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
  deleted_at    DATETIME     NULL,
  UNIQUE KEY uq_item_code (item_code),
  KEY idx_item_category (category_id),
  CONSTRAINT fk_item_category FOREIGN KEY (category_id) REFERENCES tbl_asset_categories (id) ON DELETE SET NULL,
  CONSTRAINT fk_item_location FOREIGN KEY (location_id) REFERENCES tbl_locations (id)       ON DELETE SET NULL,
  CONSTRAINT fk_item_created  FOREIGN KEY (created_by)  REFERENCES tbl_users (id)           ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Stock on hand = SUM(quantity). In = +, out = -, adjust = either.
CREATE TABLE tbl_stock_movements (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  item_id       INT UNSIGNED NOT NULL,
  movement_type ENUM('in','out','adjust') NOT NULL,
  quantity      INT          NOT NULL,            -- signed
  unit_cost     DECIMAL(12,2) NULL,
  department_id INT UNSIGNED NULL,                -- issued to (stock out)
  reference_no  VARCHAR(60)  NULL,                -- PO / delivery / requisition no.
  remarks       VARCHAR(255) NULL,
  created_by    INT UNSIGNED NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_move_item (item_id, id),
  CONSTRAINT fk_move_item FOREIGN KEY (item_id)       REFERENCES tbl_inventory_items (id),
  CONSTRAINT fk_move_dept FOREIGN KEY (department_id) REFERENCES tbl_departments (id) ON DELETE SET NULL,
  CONSTRAINT fk_move_user FOREIGN KEY (created_by)    REFERENCES tbl_users (id)       ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
