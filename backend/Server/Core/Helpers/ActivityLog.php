<?php

namespace Core\Helpers;

use Core\System\Main;

/**
 * Class ActivityLog
 *
 * Writes to tbl_audit_logs. Never throws: a failed audit write is logged
 * to file but does not break the request.
 *
 * Usage:
 *   (new ActivityLog())->log('update', 'asset', $id, 'Updated asset', $old, $new);
 *
 * @package Core\Helpers
 */
class ActivityLog extends Main
{
    /**
     * Record an activity
     *
     * @param string $action create, update, delete, login, logout, assign...
     * @param string $entity_type e.g. asset, user, employee
     * @param int|null $entity_id
     * @param string|null $description
     * @param array|null $old_values
     * @param array|null $new_values
     * @param int|null $user_id Defaults to the logged-in user
     * @return void
     */
    public function log(
        string $action,
        string $entity_type,
        ?int $entity_id = null,
        ?string $description = null,
        ?array $old_values = null,
        ?array $new_values = null,
        ?int $user_id = null
    ): void {
        $hidden = ['password', 'password_hash', 'token', 'token_hash'];

        $clean = function (?array $values) use ($hidden) {
            return $values === null ? null : json_encode(array_diff_key($values, array_flip($hidden)));
        };

        $this->db->insert('tbl_audit_logs', [
            'user_id' => $user_id ?? $this->auth('user_id'),
            'action' => $action,
            'entity_type' => $entity_type,
            'entity_id' => $entity_id,
            'description' => $description,
            'old_values' => $clean($old_values),
            'new_values' => $clean($new_values),
            'ip_address' => $this->clientIp(),
            'user_agent' => $this->userAgent(),
        ]);

        $this->hasDbError();
    }
}
