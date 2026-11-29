<?php

namespace Core\Modules;

use Core\Helpers\ActivityLog;
use Core\Security\JWToken;
use Core\System\Main;

/**
 * Class ChangePassword
 *
 *   POST /changePassword  { current_password, new_password, confirm_password }
 *
 * Signs out every session of the user and returns a new token pair
 * for the current client (frontend must save the new tokens).
 *
 * @package Core\Modules
 */
class ChangePassword extends Main implements ModuleInterface
{
    const GET_PERMISSION_ALIAS = null;
    const POST_PERMISSION_ALIAS = '*';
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
        $missing = $this->missingFields($payload, ['current_password', 'new_password', 'confirm_password']);
        if ($missing) {
            return $this->Messages->jsonErrorMissingParameters(implode(', ', $missing));
        }

        $new = (string)$payload['new_password'];
        $errors = [];

        if ($new !== (string)$payload['confirm_password']) {
            $errors['confirm_password'] = 'Passwords do not match.';
        }

        if (strlen($new) < 8 || !preg_match('/[A-Z]/', $new) || !preg_match('/[a-z]/', $new) || !preg_match('/\d/', $new)) {
            $errors['new_password'] = 'Use at least 8 characters with an uppercase letter, a lowercase letter and a number.';
        }

        if ($new === (string)$payload['current_password']) {
            $errors['new_password'] = 'New password must be different from the current password.';
        }

        if ($errors) {
            return $this->Messages->jsonErrorValidation($errors);
        }

        $user_id = (int)$this->auth('user_id');
        $this->db->where('id', $user_id);
        $hash = $this->db->getValue('tbl_users', 'password_hash');

        if (!$hash || !password_verify((string)$payload['current_password'], $hash)) {
            return $this->Messages->jsonErrorValidation(['current_password' => 'Current password is incorrect.']);
        }

        $this->db->where('id', $user_id);
        $this->db->update('tbl_users', [
            'password_hash' => password_hash($new, PASSWORD_BCRYPT, ['cost' => 12]),
            'must_change_password' => 0,
            'password_changed_at' => $this->db->now(),
        ]);

        if ($this->hasDbError()) {
            return $this->Messages->jsonInternalError();
        }

        // Sign out every session, then give this client a fresh token pair
        $JWToken = new JWToken();
        $this->db->where('id', (int)$this->auth('token_id'));
        $client = $this->db->getValue('tbl_user_tokens', 'client');
        $JWToken->revokeAllUserTokens($user_id);
        $tokens = $JWToken->issueTokenPair(['id' => $user_id], $client ?: 'web');

        (new ActivityLog())->log('change_password', 'user', $user_id, 'User changed password');

        return $this->Messages->jsonSuccessResponse($tokens, 'Password changed successfully.');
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
