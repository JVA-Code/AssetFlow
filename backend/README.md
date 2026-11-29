# AssetFlow API

PHP 8.0+ / MariaDB. Queries use the [ThingEngineer MysqliDb](https://github.com/ThingEngineer/PHP-MySQLi-Database-Class) builder.

## Setup
```bash
composer install
cp .env.example .env      # then set DB_* and JWT_SECRET
php -S localhost:8081 index.php
```
Import `/database/*.sql` in order. Default login: `superadmin` / `ChangeMe@123`.

## Structure
```
index.php            -> Server/Init.php -> Core\System\Api
Server/Core/
  Commands/          CLI commands
  Database/          (SQL lives in repo /database)
  Helpers/           ActivityLog, Settings
  Modules/           one class per endpoint: /{module}/{id}
  Security/          Csrf (CORS), JWToken, Logger, Permissions
  System/            Api (router), Config (.env), Main (base), Messages
  Tests/
  Uploads/
Server/Logs/         {level}_log.txt
```

## Endpoints
| Method | URL | Auth | Notes |
|---|---|---|---|
| GET | `/` | - | Health check |
| POST | `/authenticate` | - | `{username, password, client?, device_name?}` |
| GET | `/authenticate` | token | Profile + permissions |
| DELETE | `/authenticate` | token | Logout, `{refresh_token?}` |
| POST | `/refreshToken` | - | `{refresh_token}` → new pair (rotated) |
| POST | `/changePassword` | token | `{current_password, new_password, confirm_password}` → new pair |

## Adding a module
```php
class Employees extends Main implements ModuleInterface
{
    const GET_PERMISSION_ALIAS = 'employee.view';    // permission code
    const POST_PERMISSION_ALIAS = 'employee.manage';
    const PUT_PERMISSION_ALIAS = 'employee.manage';
    const DELETE_PERMISSION_ALIAS = null;            // not served
    const FILE_UPLOAD_PERMISSION_ALIAS = null;       // '*' = any logged-in user
    ...
}
```
Limit rows by role scope:
```php
$this->db->where('e.deleted_at', null, 'IS');
(new Permissions())->applyScope('e.department_id', 'e.id');
$rows = $this->db->get('tbl_employees e');
```
