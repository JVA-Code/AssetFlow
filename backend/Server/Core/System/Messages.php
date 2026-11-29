<?php

namespace Core\System;

/**
 * Class Messages
 *
 * All responses use the same shape:
 * { status: 'success'|'fail', message?: string, data?: mixed }
 *
 * Fail responses also set a proper HTTP status code so the
 * frontend axios interceptor can react (e.g. 401 -> logout).
 *
 * @package Core\System
 */
class Messages
{
    /**
     * Build fail response
     *
     * @param string $message
     * @param int $http_code
     * @param mixed $data
     * @return false|string
     */
    private function fail(string $message, int $http_code = 400, $data = null)
    {
        http_response_code($http_code);

        $response = ['status' => 'fail', 'message' => $message];

        if ($data !== null) {
            $response['data'] = $data;
        }

        return json_encode($response);
    }

    /**
     * ---------------------------------------
     * Fail Responses
     * ---------------------------------------
     */

    public function jsonErrorCSRFDetected()
    {
        return $this->fail('Unable to proceed: origin not allowed.', 403);
    }

    public function jsonErrorInvalidParameters($props = 'variable not set')
    {
        return $this->fail("Invalid Payload Properties: $props", 422);
    }

    public function jsonErrorMissingParameters($props)
    {
        return $this->fail("Object Property is missing : $props", 422);
    }

    public function jsonErrorInvalidParamValues($field, $data_type)
    {
        return $this->fail("$field must be a valid $data_type value.", 422);
    }

    public function jsonErrorValidation(array $errors)
    {
        return $this->fail('Validation failed.', 422, ['errors' => $errors]);
    }

    public function jsonErrorInvalidCredentials()
    {
        return $this->fail('Login failed: Invalid credentials.', 401);
    }

    public function jsonErrorAccountLocked(int $minutes)
    {
        return $this->fail("Account is locked. Try again in $minutes minute(s).", 423);
    }

    public function jsonErrorAccountInactive()
    {
        return $this->fail('Account is deactivated. Please contact your administrator.', 403);
    }

    public function jsonErrorTooManyAttempts()
    {
        return $this->fail('Too many login attempts. Please try again later.', 429);
    }

    public function jsonErrorModuleNotExist($URI)
    {
        return $this->fail('Requested module not found.', 404, ['uri' => $URI]);
    }

    public function jsonErrorRequestMethodNotServed()
    {
        return $this->fail('Request Method is not allowed.', 405, ['method' => $_SERVER['REQUEST_METHOD'] ?? null]);
    }

    public function jsonErrorForbidden(string $permission = '')
    {
        return $this->fail('You do not have permission to perform this action.', 403, $permission ? ['permission' => $permission] : null);
    }

    public function jsonErrorInvalidToken()
    {
        return $this->fail('Verification failed: invalid or expired token.', 401);
    }

    public function jsonErrorNotFound(string $what = 'Record')
    {
        return $this->fail("$what not found.", 404);
    }

    public function jsonErrorDataAlreadyExists($duplicate_value)
    {
        return $this->fail('Data already exists in the database.', 409, ['duplicate_value' => $duplicate_value]);
    }

    public function jsonFailedPing()
    {
        return $this->fail('Unable to connect to database.', 503);
    }

    public function jsonInternalError()
    {
        return $this->fail('Internal Server Error: Please try again.', 500);
    }

    public function jsonDatabaseError($message = 'Please try again.')
    {
        return $this->fail("Database Error: $message", 500);
    }

    public function jsonFailResponse($message, int $http_code = 400)
    {
        return $this->fail((string)$message, $http_code);
    }

    /**
     * -------------------------------------
     * Success Responses
     * -------------------------------------
     */

    public function jsonSuccessLogin($data)
    {
        return json_encode([
            'status' => 'success',
            'message' => 'Login successful.',
            'data' => $data,
        ]);
    }

    public function jsonSuccessLogout()
    {
        return json_encode([
            'status' => 'success',
            'message' => 'Logout successful.',
        ]);
    }

    public function jsonSuccessResponse($data, ?string $message = null)
    {
        $response = ['status' => 'success'];

        if ($message !== null) {
            $response['message'] = $message;
        }

        $response['data'] = $data;
        $response['method'] = $_SERVER['REQUEST_METHOD'] ?? null;

        return json_encode($response);
    }

    public function jsonPing()
    {
        return json_encode([
            'status' => 'success',
            'message' => 'PONG!'
        ]);
    }
}
