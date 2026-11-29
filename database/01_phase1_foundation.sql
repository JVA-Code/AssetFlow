-- =============================================================
-- Asset Management System — Phase 1: Foundation
-- MariaDB 10.6+ | InnoDB | utf8mb4
-- Tables: roles, permissions, departments, locations, employees,
--         users, user tokens, audit logs, system settings
-- =============================================================

CREATE DATABASE IF NOT EXISTS ams_db
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE ams_db;

-- -------------------------------------------------------------
-- Roles & permissions (RBAC)
-- data_scope: which records the role sees
--   all        = whole organization
--   department = own department only (Department Head)
--   self       = own records only (Employee)
-- -------------------------------------------------------------
CREATE TABLE tbl_roles (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  role_code   VARCHAR(30)  NOT NULL,
  role_name   VARCHAR(60)  NOT NULL,
  description VARCHAR(255) NULL,
  data_scope  ENUM('all','department','self') NOT NULL DEFAULT 'self',
  is_system   TINYINT(1)   NOT NULL DEFAULT 0,   -- cannot be deleted
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_role_code (role_code)
) ENGINE=InnoDB;

CREATE TABLE tbl_permissions (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  permission_code VARCHAR(60)  NOT NULL,          -- e.g. asset.create
  module          VARCHAR(40)  NOT NULL,          -- e.g. asset
  description     VARCHAR(255) NULL,
  UNIQUE KEY uq_permission_code (permission_code),
  KEY idx_permission_module (module)
) ENGINE=InnoDB;

CREATE TABLE tbl_role_permissions (
  role_id       INT UNSIGNED NOT NULL,
  permission_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (role_id, permission_id),
  CONSTRAINT fk_rp_role FOREIGN KEY (role_id)
    REFERENCES tbl_roles (id) ON DELETE CASCADE,
  CONSTRAINT fk_rp_permission FOREIGN KEY (permission_id)
    REFERENCES tbl_permissions (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- -------------------------------------------------------------
-- Organization
-- -------------------------------------------------------------
CREATE TABLE tbl_departments (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  department_code  VARCHAR(20)  NOT NULL,
  department_name  VARCHAR(120) NOT NULL,
  head_employee_id INT UNSIGNED NULL,
  is_active        TINYINT(1)   NOT NULL DEFAULT 1,
  created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
  deleted_at       DATETIME     NULL,
  UNIQUE KEY uq_department_code (department_code),
  KEY idx_dept_head (head_employee_id)
) ENGINE=InnoDB;

CREATE TABLE tbl_locations (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  location_code VARCHAR(20)  NOT NULL,
  location_name VARCHAR(120) NOT NULL,
  building      VARCHAR(80)  NULL,
  floor         VARCHAR(20)  NULL,
  room          VARCHAR(40)  NULL,
  department_id INT UNSIGNED NULL,               -- owning department, optional
  is_active     TINYINT(1)   NOT NULL DEFAULT 1,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
  deleted_at    DATETIME     NULL,
  UNIQUE KEY uq_location_code (location_code),
  CONSTRAINT fk_location_dept FOREIGN KEY (department_id)
    REFERENCES tbl_departments (id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE tbl_employees (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  employee_no     VARCHAR(30)  NOT NULL,
  first_name      VARCHAR(60)  NOT NULL,
  middle_name     VARCHAR(60)  NULL,
  last_name       VARCHAR(60)  NOT NULL,
  suffix          VARCHAR(10)  NULL,
  email           VARCHAR(120) NULL,
  contact_no      VARCHAR(30)  NULL,
  position        VARCHAR(100) NULL,
  department_id   INT UNSIGNED NULL,
  location_id     INT UNSIGNED NULL,
  employment_status ENUM('active','on_leave','resigned','retired','terminated')
                    NOT NULL DEFAULT 'active',
  created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
  deleted_at      DATETIME     NULL,
  UNIQUE KEY uq_employee_no (employee_no),
  UNIQUE KEY uq_employee_email (email),
  KEY idx_employee_dept (department_id),
  KEY idx_employee_name (last_name, first_name),
  CONSTRAINT fk_employee_dept FOREIGN KEY (department_id)
    REFERENCES tbl_departments (id) ON DELETE SET NULL,
  CONSTRAINT fk_employee_location FOREIGN KEY (location_id)
    REFERENCES tbl_locations (id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Department head FK (added after tbl_employees exists)
ALTER TABLE tbl_departments
  ADD CONSTRAINT fk_dept_head FOREIGN KEY (head_employee_id)
    REFERENCES tbl_employees (id) ON DELETE SET NULL;

-- -------------------------------------------------------------
-- Authentication
-- -------------------------------------------------------------
CREATE TABLE tbl_users (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  employee_id      INT UNSIGNED NULL,            -- NULL for system accounts
  username         VARCHAR(60)  NOT NULL,
  password_hash    VARCHAR(255) NOT NULL,        -- PHP password_hash()
  role_id          INT UNSIGNED NOT NULL,
  is_active        TINYINT(1)   NOT NULL DEFAULT 1,
  must_change_password TINYINT(1) NOT NULL DEFAULT 1,
  failed_attempts  TINYINT UNSIGNED NOT NULL DEFAULT 0,
  locked_until     DATETIME     NULL,
  last_login_at    DATETIME     NULL,
  password_changed_at DATETIME  NULL,
  created_by       INT UNSIGNED NULL,
  created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
  deleted_at       DATETIME     NULL,
  UNIQUE KEY uq_username (username),
  UNIQUE KEY uq_user_employee (employee_id),     -- one account per employee
  KEY idx_user_role (role_id),
  CONSTRAINT fk_user_employee FOREIGN KEY (employee_id)
    REFERENCES tbl_employees (id) ON DELETE RESTRICT,
  CONSTRAINT fk_user_role FOREIGN KEY (role_id)
    REFERENCES tbl_roles (id) ON DELETE RESTRICT,
  CONSTRAINT fk_user_created_by FOREIGN KEY (created_by)
    REFERENCES tbl_users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Store only a SHA-256 hash of the token, never the raw token.
CREATE TABLE tbl_user_tokens (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id      INT UNSIGNED NOT NULL,
  token_hash   CHAR(64)     NOT NULL,
  token_type   ENUM('access','refresh') NOT NULL DEFAULT 'access',
  client       ENUM('web','mobile')     NOT NULL DEFAULT 'web',
  device_name  VARCHAR(120) NULL,
  ip_address   VARCHAR(45)  NULL,
  user_agent   VARCHAR(255) NULL,
  expires_at   DATETIME     NOT NULL,
  last_used_at DATETIME     NULL,
  revoked_at   DATETIME     NULL,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_token_hash (token_hash),
  KEY idx_token_user (user_id, revoked_at),
  KEY idx_token_expires (expires_at),
  CONSTRAINT fk_token_user FOREIGN KEY (user_id)
    REFERENCES tbl_users (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Covers attempts against unknown usernames too (throttle by IP)
CREATE TABLE tbl_login_attempts (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username     VARCHAR(60)  NOT NULL,
  ip_address   VARCHAR(45)  NOT NULL,
  is_success   TINYINT(1)   NOT NULL DEFAULT 0,
  attempted_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_attempt_ip_time (ip_address, attempted_at),
  KEY idx_attempt_user_time (username, attempted_at)
) ENGINE=InnoDB;

-- -------------------------------------------------------------
-- Audit trail & settings
-- -------------------------------------------------------------
CREATE TABLE tbl_audit_logs (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NULL,
  action      VARCHAR(40)  NOT NULL,             -- create, update, delete, login, assign...
  entity_type VARCHAR(60)  NOT NULL,             -- e.g. asset, user, employee
  entity_id   BIGINT UNSIGNED NULL,
  description VARCHAR(255) NULL,
  old_values  LONGTEXT     NULL CHECK (old_values IS NULL OR JSON_VALID(old_values)),
  new_values  LONGTEXT     NULL CHECK (new_values IS NULL OR JSON_VALID(new_values)),
  ip_address  VARCHAR(45)  NULL,
  user_agent  VARCHAR(255) NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_audit_entity (entity_type, entity_id),
  KEY idx_audit_user (user_id, created_at),
  KEY idx_audit_created (created_at),
  CONSTRAINT fk_audit_user FOREIGN KEY (user_id)
    REFERENCES tbl_users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE tbl_system_settings (
  setting_key   VARCHAR(80)  NOT NULL PRIMARY KEY,
  setting_value TEXT         NULL,
  value_type    ENUM('string','int','bool','json') NOT NULL DEFAULT 'string',
  description   VARCHAR(255) NULL,
  updated_by    INT UNSIGNED NULL,
  updated_at    DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_setting_user FOREIGN KEY (updated_by)
    REFERENCES tbl_users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- =============================================================
-- Seed data
-- =============================================================
INSERT INTO tbl_roles (role_code, role_name, data_scope, is_system) VALUES
  ('super_admin',       'Super Admin',       'all',        1),
  ('admin',             'Admin',             'all',        1),
  ('it_personnel',      'IT Personnel',      'all',        1),
  ('inventory_officer', 'Inventory Officer', 'all',        1),
  ('department_head',   'Department Head',   'department', 1),
  ('employee',          'Employee',          'self',       1),
  ('management',        'Management',        'all',        1);

INSERT INTO tbl_permissions (permission_code, module) VALUES
  ('dashboard.view',      'dashboard'),
  ('user.view',           'user'),
  ('user.manage',         'user'),
  ('role.manage',         'role'),
  ('employee.view',       'employee'),
  ('employee.manage',     'employee'),
  ('department.view',     'department'),
  ('department.manage',   'department'),
  ('location.view',       'location'),
  ('location.manage',     'location'),
  ('asset.view',          'asset'),
  ('asset.create',        'asset'),
  ('asset.update',        'asset'),
  ('asset.archive',       'asset'),
  ('assignment.view',     'assignment'),
  ('assignment.process',  'assignment'),
  ('return.process',      'return'),
  ('transfer.process',    'transfer'),
  ('request.create',      'request'),
  ('request.view',        'request'),
  ('request.approve',     'request'),
  ('request.fulfill',     'request'),
  ('maintenance.view',    'maintenance'),
  ('maintenance.manage',  'maintenance'),
  ('inspection.process',  'inspection'),
  ('disposal.approve',    'disposal'),
  ('report.view',         'report'),
  ('report.export',       'report'),
  ('audit.view',          'audit'),
  ('settings.manage',     'settings');

-- Super Admin: everything
INSERT INTO tbl_role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM tbl_roles r CROSS JOIN tbl_permissions p
WHERE r.role_code = 'super_admin';

-- Admin: everything except role and settings management
INSERT INTO tbl_role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM tbl_roles r CROSS JOIN tbl_permissions p
WHERE r.role_code = 'admin'
  AND p.permission_code NOT IN ('role.manage', 'settings.manage');

INSERT INTO tbl_role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM tbl_roles r JOIN tbl_permissions p
WHERE r.role_code = 'it_personnel' AND p.permission_code IN (
  'dashboard.view','employee.view','department.view','location.view',
  'asset.view','asset.update','assignment.view','assignment.process',
  'return.process','transfer.process','request.view','request.fulfill',
  'maintenance.view','maintenance.manage','inspection.process','report.view');

INSERT INTO tbl_role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM tbl_roles r JOIN tbl_permissions p
WHERE r.role_code = 'inventory_officer' AND p.permission_code IN (
  'dashboard.view','employee.view','department.view','location.view',
  'asset.view','asset.create','asset.update','assignment.view',
  'request.view','maintenance.view','inspection.process',
  'report.view','report.export');

INSERT INTO tbl_role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM tbl_roles r JOIN tbl_permissions p
WHERE r.role_code = 'department_head' AND p.permission_code IN (
  'dashboard.view','employee.view','asset.view','assignment.view',
  'request.create','request.view','request.approve','maintenance.view',
  'report.view');

INSERT INTO tbl_role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM tbl_roles r JOIN tbl_permissions p
WHERE r.role_code = 'employee' AND p.permission_code IN (
  'dashboard.view','asset.view','assignment.view','request.create','request.view');

INSERT INTO tbl_role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM tbl_roles r JOIN tbl_permissions p
WHERE r.role_code = 'management' AND p.permission_code IN (
  'dashboard.view','asset.view','assignment.view','request.view',
  'maintenance.view','report.view','report.export','audit.view');

INSERT INTO tbl_system_settings (setting_key, setting_value, value_type, description) VALUES
  ('org_name',                 'My Organization', 'string', 'Organization name shown on reports'),
  ('asset_code_format',        '{PREFIX}-{YYYY}-{SEQ5}', 'string', 'Asset code pattern'),
  ('access_token_ttl_minutes', '60',    'int',  'Access token lifetime'),
  ('refresh_token_ttl_days',   '7',     'int',  'Refresh token lifetime'),
  ('max_login_attempts',       '5',     'int',  'Failed attempts before lockout'),
  ('lockout_minutes',          '15',    'int',  'Account lockout duration'),
  ('max_upload_mb',            '10',    'int',  'Max upload size per file'),
  ('allowed_upload_types',     '["jpg","jpeg","png","pdf"]', 'json', 'Allowed file extensions');

-- Default Super Admin — password: ChangeMe@123 (forced change on first login)
INSERT INTO tbl_users (employee_id, username, password_hash, role_id, must_change_password)
SELECT NULL, 'superadmin',
       '$2y$12$ogMIeVEZmnRK2XMfwYrg..JkfSeQ4aZBqovf3YiR3u25bM5w7vMpa',
       id, 1
FROM tbl_roles WHERE role_code = 'super_admin';
