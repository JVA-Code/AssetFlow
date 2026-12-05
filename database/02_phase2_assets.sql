-- =============================================================
-- AssetFlow - Phase 2: Asset Registry
-- Run after 01_phase1_foundation.sql
-- =============================================================

CREATE TABLE tbl_asset_categories (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  category_code VARCHAR(10)  NOT NULL,          -- used as asset code prefix, e.g. LAP
  category_name VARCHAR(100) NOT NULL,
  description   VARCHAR(255) NULL,
  is_active     TINYINT(1)   NOT NULL DEFAULT 1,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
  deleted_at    DATETIME     NULL,
  UNIQUE KEY uq_asset_category_code (category_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Running number per prefix and year (atomic increment)
CREATE TABLE tbl_asset_sequences (
  prefix   VARCHAR(10)  NOT NULL,
  year     SMALLINT     NOT NULL,
  last_seq INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (prefix, year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE tbl_assets (
  id                      INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  asset_code              VARCHAR(30)  NOT NULL,
  category_id             INT UNSIGNED NOT NULL,
  asset_name              VARCHAR(150) NOT NULL,
  brand                   VARCHAR(80)  NULL,
  model                   VARCHAR(80)  NULL,
  serial_no               VARCHAR(100) NULL,
  description             TEXT         NULL,
  purchase_date           DATE         NULL,
  purchase_cost           DECIMAL(14,2) NULL,
  supplier                VARCHAR(120) NULL,
  warranty_expiry         DATE         NULL,
  condition_status        ENUM('new','good','fair','poor','damaged') NOT NULL DEFAULT 'new',
  status                  ENUM('available','assigned','under_maintenance','lost','disposed') NOT NULL DEFAULT 'available',
  department_id           INT UNSIGNED NULL,
  location_id             INT UNSIGNED NULL,
  custodian_employee_id   INT UNSIGNED NULL,     -- set by the Assignments module (Phase 3)
  created_by              INT UNSIGNED NULL,
  created_at              DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at              DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
  deleted_at              DATETIME     NULL,
  UNIQUE KEY uq_asset_code (asset_code),
  KEY idx_asset_status (status),
  KEY idx_asset_category (category_id),
  KEY idx_asset_department (department_id),
  KEY idx_asset_serial (serial_no),
  CONSTRAINT fk_asset_category   FOREIGN KEY (category_id)           REFERENCES tbl_asset_categories (id),
  CONSTRAINT fk_asset_department FOREIGN KEY (department_id)         REFERENCES tbl_departments (id) ON DELETE SET NULL,
  CONSTRAINT fk_asset_location   FOREIGN KEY (location_id)           REFERENCES tbl_locations (id)   ON DELETE SET NULL,
  CONSTRAINT fk_asset_custodian  FOREIGN KEY (custodian_employee_id) REFERENCES tbl_employees (id)   ON DELETE SET NULL,
  CONSTRAINT fk_asset_created_by FOREIGN KEY (created_by)            REFERENCES tbl_users (id)       ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE tbl_asset_status_history (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  asset_id    INT UNSIGNED NOT NULL,
  from_status VARCHAR(30)  NULL,
  to_status   VARCHAR(30)  NOT NULL,
  remarks     VARCHAR(255) NULL,
  changed_by  INT UNSIGNED NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_history_asset (asset_id, id),
  CONSTRAINT fk_history_asset FOREIGN KEY (asset_id)   REFERENCES tbl_assets (id) ON DELETE CASCADE,
  CONSTRAINT fk_history_user  FOREIGN KEY (changed_by) REFERENCES tbl_users (id)  ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Starter categories
INSERT INTO tbl_asset_categories (category_code, category_name, description) VALUES
  ('LAP', 'Laptop',            'Laptops and notebooks'),
  ('DSK', 'Desktop Computer',  'Desktop PCs and all-in-ones'),
  ('MON', 'Monitor',           'Displays'),
  ('PRN', 'Printer',           'Printers and scanners'),
  ('NET', 'Network Equipment', 'Routers, switches, access points'),
  ('FUR', 'Furniture',         'Desks, chairs, cabinets'),
  ('VEH', 'Vehicle',           'Cars, motorcycles'),
  ('OTH', 'Other',             'Anything else');
