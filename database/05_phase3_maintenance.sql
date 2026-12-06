-- Phase 3: Maintenance (repair and servicing tickets)
-- Import after 01 to 04.

CREATE TABLE IF NOT EXISTS tbl_maintenance_records (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  asset_id         INT UNSIGNED NOT NULL,
  maintenance_type ENUM('preventive','corrective','inspection') NOT NULL DEFAULT 'corrective',
  title            VARCHAR(150) NOT NULL,
  description      VARCHAR(500) NULL,
  scheduled_date   DATE NULL,
  technician       VARCHAR(120) NULL,
  status           ENUM('open','in_progress','completed','cancelled') NOT NULL DEFAULT 'open',
  started_at       DATETIME NULL,
  completed_at     DATETIME NULL,
  cost             DECIMAL(12,2) NULL,
  resolution       VARCHAR(500) NULL,
  previous_status  VARCHAR(20) NULL,
  created_by       INT UNSIGNED NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_maint_asset (asset_id, status),
  KEY idx_maint_status (status, scheduled_date),
  CONSTRAINT fk_maint_asset FOREIGN KEY (asset_id) REFERENCES tbl_assets (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
