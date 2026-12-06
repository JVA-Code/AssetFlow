-- Phase 3: Assignments (assets issued to employees)
-- Import after 01, 02 and 03.

CREATE TABLE IF NOT EXISTS tbl_asset_assignments (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  asset_id         INT UNSIGNED NOT NULL,
  employee_id      INT UNSIGNED NOT NULL,
  assigned_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  assigned_by      INT UNSIGNED NULL,
  expected_return  DATE NULL,
  remarks          VARCHAR(255) NULL,
  returned_at      DATETIME NULL,
  return_condition ENUM('new','good','fair','poor','damaged') NULL,
  return_remarks   VARCHAR(255) NULL,
  received_by      INT UNSIGNED NULL,
  PRIMARY KEY (id),
  KEY idx_assign_asset (asset_id, returned_at),
  KEY idx_assign_employee (employee_id, returned_at),
  CONSTRAINT fk_assign_asset    FOREIGN KEY (asset_id)    REFERENCES tbl_assets (id),
  CONSTRAINT fk_assign_employee FOREIGN KEY (employee_id) REFERENCES tbl_employees (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
