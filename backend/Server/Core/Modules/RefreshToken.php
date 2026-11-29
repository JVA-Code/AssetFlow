<?php

namespace Core\Modules;

use Core\Security\JWToken;
use Core\System\Main;

/**
 * Class RefreshToken
 *
 *   POST /refreshToken  { refresh_token }  (public)
 *   -> new access_token + refresh_token (old refresh token is revoked)
 *
 * @package Core\Modules
 */
class RefreshToken extends Main implements ModuleInterface
{
    const GET_PERMISSION_ALIAS = null;
    const POST_PERMISSION_ALIAS = null;   // public route (see Api::PUBLIC_ROUTES)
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
        if (empty($payload['refresh_token']) || !is_string($payload['refresh_token'])) {
            return $this->Messages->jsonErrorMissingParameters('refresh_token');
        }

        $result = (new JWToken())->rotateRefreshToken($payload['refresh_token']);

        if ($result === null) {
            return $this->Messages->jsonErrorInvalidToken();
        }

        return $this->Messages->jsonSuccessResponse($result['tokens']);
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
