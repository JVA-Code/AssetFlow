<?php

namespace Core\Modules;

use Core\Helpers\ActivityLog;
use Core\Helpers\Password;
use Core\Security\JWToken;
use Core\System\Main;

/**
 * Class ResetPassword
 *
 *   POST /resetPassword  { user_id }
 *
 * Admin reset: sets a new temporary password (returned once), forces a
 * change on next login, clears any lockout and signs the user out everywhere.
 *
 * @package Core\Modules
 */
class ResetPassword extends Main implements ModuleInterface
{
    const GET_PERMISSION_ALIAS = null;
    const POST_PERMISSION_ALIAS = 'user.manage';
    const PUT_PERMISSION_ALIAS = null;
    const DELETE_PERMISSION_ALIAS = null;
    const FILE_UPLOAD_PERMISSION_ALIAS = null;

    public function __construct()
    {
        parent::__construct();
    }

    /**
     * @inheritDoc
     */
    public function httpGet(array $payload)
    {
        return $this->Messages->jsonErrorRequestMethodNotServed();
    }

    /**
     * @inheritDoc
     */
    public function httpPost(array $payload)
    {
        if ($missing = $this->missingFields($payload, ['user_id'])) {
            return $this->Messages->jsonErrorMissingParameters(implode(', ', $missing));
        }

        $id = (int)$payload['user_id'];

        // Own password goes through /changePassword (needs the current password)
        if ($id === (int)$this->auth('user_id')) {
            return $this->Messages->jsonFailResponse('Use Change Password to update your own password.', 409);
        }

        $Users = new Users();
        $user = $Users->find($id);

        if (!$user) {
            return $this->Messages->jsonErrorNotFound('User');
        }

        if ($denied = $Users->protectSuperAdmin($user)) {
            return $denied;
        }

        $temporary = Password::temporary();

        $this->db->where('id', $id);
        $this->db->update('tbl_users', [
            'password_hash' => Password::hash($temporary),
            'must_change_password' => 1,
            'failed_attempts' => 0,
            'locked_until' => null,
        ]);

        if ($this->hasDbError()) {
            return $this->Messages->jsonInternalError();
        }

        (new JWToken())->revokeAllUserTokens($id);
        (new ActivityLog())->log('reset_password', 'user', $id, "Reset password of {$user['username']}");

        return $this->Messages->jsonSuccessResponse([
            'username' => $user['username'],
            'temporary_password' => $temporary,
        ], 'Password reset.');
    }

    /**
     * @inheritDoc
     */
    public function httpPut($identity, array $payload)
    {
        return $this->Messages->jsonErrorRequestMethodNotServed();
    }

    /**
     * @inheritDoc
     */
    public function httpDel($identity, array $payload)
    {
        return $this->Messages->jsonErrorRequestMethodNotServed();
    }

    /**
     * @inheritDoc
     */
    public function httpFileUpload($identity, array $payload)
    {
        return $this->Messages->jsonErrorRequestMethodNotServed();
    }
}
