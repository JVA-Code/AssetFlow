-- Phase 3: Requests (employees ask for assets or supplies)
-- Import after 01 to 05.

CREATE TABLE IF NOT EXISTS tbl_requests (
  id                      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  requester_employee_id   INT UNSIGNED NOT NULL,
  request_type            ENUM('asset','supply') NOT NULL,
  category_id             INT UNSIGNED NULL,
  item_id                 INT UNSIGNED NULL,
  quantity                INT UNSIGNED NOT NULL DEFAULT 1,
  purpose                 VARCHAR(255) NOT NULL,
  needed_by               DATE NULL,
  status                  ENUM('pending','approved','rejected','fulfilled','cancelled') NOT NULL DEFAULT 'pending',
  decided_by              INT UNSIGNED NULL,
  decided_at              DATETIME NULL,
  decision_remarks        VARCHAR(255) NULL,
  fulfilled_by            INT UNSIGNED NULL,
  fulfilled_at            DATETIME NULL,
  assignment_id           INT UNSIGNED NULL,
  created_by              INT UNSIGNED NULL,
  created_at              DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at              DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_req_requester (requester_employee_id, status),
  KEY idx_req_status (status, created_at),
  CONSTRAINT fk_req_employee FOREIGN KEY (requester_employee_id) REFERENCES tbl_employees (id),
  CONSTRAINT fk_req_category FOREIGN KEY (category_id) REFERENCES tbl_asset_categories (id),
  CONSTRAINT fk_req_item     FOREIGN KEY (item_id)     REFERENCES tbl_inventory_items (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Inventory officers hand out supplies, so they may fulfil requests
INSERT IGNORE INTO tbl_role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM tbl_roles r JOIN tbl_permissions p
WHERE r.role_code = 'inventory_officer' AND p.permission_code = 'request.fulfill';
