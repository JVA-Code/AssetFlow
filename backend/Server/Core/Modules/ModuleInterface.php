<?php

namespace Core\Modules;

/**
 * Interface ModuleInterface
 *
 * Every module also declares one permission alias per method:
 *   const GET_PERMISSION_ALIAS = 'asset.view';   // permission code
 *   const POST_PERMISSION_ALIAS = '*';           // any logged-in user
 *   const PUT_PERMISSION_ALIAS = null;           // method not served
 *
 * @package Core\Modules
 */
interface ModuleInterface
{
    /**
     * HTTP GET handler
     *
     * @param array $payload Query string (+ 'id' when /module/{id})
     * @return false|string JSON-encoded response
     */
    public function httpGet(array $payload);

    /**
     * HTTP POST handler
     *
     * @param array $payload JSON body
     * @return false|string JSON-encoded response
     */
    public function httpPost(array $payload);

    /**
     * HTTP PUT handler
     *
     * @param mixed $identity Unique identifier
     * @param array $payload JSON body
     * @return false|string JSON-encoded response
     */
    public function httpPut($identity, array $payload);

    /**
     * HTTP DELETE handler
     *
     * @param mixed $identity Unique identifier
     * @param array $payload JSON body
     * @return false|string JSON-encoded response
     */
    public function httpDel($identity, array $payload);

    /**
     * HTTP File Upload handler (multipart/form-data)
     *
     * @param mixed $identity Unique identifier
     * @param array $payload ['payload' => $_POST, 'form_data' => $_FILES]
     * @return false|string JSON-encoded response
     */
    public function httpFileUpload($identity, array $payload);
}
