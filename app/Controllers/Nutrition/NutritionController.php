<?php

namespace App\Controllers\Nutrition;

use App\Controllers\BaseController;
use App\Libraries\Nutrition\ApiError;
use App\Libraries\Nutrition\Auth;
use App\Libraries\Nutrition\Db;
use App\Libraries\Nutrition\Input;

/**
 * Base for the nutrition routes. BaseController checks the api-access-key
 * header and sets CORS; this adds the Bearer token checks and replies in
 * the API's usual shape: { status, statusCode, responseCode, result, message }
 * plus errorCode and errors (see reply()).
 */
abstract class NutritionController extends BaseController
{
    /**
     * Runs a handler and turns its result or error into the JSON reply.
     * @param string|callable $message the success message, or a callable that
     *        returns it after the work has run (when it depends on the request)
     */
    protected function handle(callable $work, $message = self::RECORD_RETRIVED_SUCCESS)
    {
        try {
            $result = $work();
            return $this->reply(true, $result, is_callable($message) ? $message() : $message, self::HTTP_OK);
        } catch (ApiError $e) {
            return $this->reply(false, $e->details, $e->getMessage(), $e->status, $e->errorCode, $e->errors);
        } catch (\Throwable $e) {
            log_message('error', 'Nutrition: ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            return $this->reply(false, null, 'Something went wrong; try again', self::HTTP_INTERNAL_SERVER_ERROR, 'SERVER_ERROR');
        }
    }

    /** { status, statusCode, responseCode, result, message, errorCode, errors }; the last two are null on success. */
    protected function reply(bool $status, $result, string $message, int $code, ?string $errorCode = null, ?array $errors = null)
    {
        // Numbers as JavaScript prints them (0.1, not 0.10000000000000001).
        ini_set('serialize_precision', '-1');
        $body = json_encode(
            [
                'status' => $status, 'statusCode' => $code, 'responseCode' => $code, 'result' => $result, 'message' => $message,
                'errorCode' => $errorCode, 'errors' => $errors,
            ],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );
        return $this->response->setStatusCode($code)->setContentType('application/json')->setBody($body);
    }

    /** The JSON request body as an array (empty when there is none). */
    protected function body(): array
    {
        $raw = (string) $this->request->getBody();
        if (trim($raw) === '') return [];
        $data = json_decode($raw, true);
        if (!is_array($data)) throw ApiError::badRequest('The request body must be a JSON object');
        return $data;
    }

    protected function query(): array
    {
        return $this->request->getGet() ?? [];
    }

    /** The signed-in user (any role); 401 without a valid token. */
    protected function user(): array
    {
        return Auth::user($this->request->getHeaderLine('Authorization'));
    }

    /**
     * The customer a request is for, for app APIs that need only the api-access-key:
     * the token's user when a Bearer token is sent, else `userId` (user.id),
     * which must be an existing user. 400 without it, 404 for an unknown id.
     */
    protected function customerId($userId): string
    {
        if (trim($this->request->getHeaderLine('Authorization')) !== '') {
            return $this->user()['sub'];
        }
        return $this->existingUserId($userId);
    }

    /**
     * The customer and the JSON body for calls that take only api-access-key + userId
     * (query string or body); the body is returned without userId.
     * @return array{0: string, 1: array}
     */
    protected function customerAndBody(): array
    {
        $body = $this->body();
        $userId = $body['userId'] ?? $body['user_id'] ?? $this->query()['userId'] ?? $this->query()['user_id'] ?? null;
        unset($body['userId'], $body['user_id']);
        return [$this->customerId($userId), $body];
    }

    /** The customer from ?userId= (or the token, if one is sent). */
    protected function queryCustomerId(): string
    {
        $query = $this->query();
        return $this->customerId($query['userId'] ?? $query['user_id'] ?? null);
    }

    /** `userId` (user.id) of an existing user: 400 without it, 404 for an unknown id. */
    protected function existingUserId($userId): string
    {
        $in = new Input(['userId' => $userId]);
        $id = $in->int('userId', ['required' => true, 'positive' => true, 'query' => true]);
        $in->done();
        if (!Db::row('SELECT id FROM user WHERE id = ?', [$id])) {
            throw ApiError::notFound('No user with this userId');
        }
        return (string) $id;
    }

    /** A user with every one of these permissions (admins always pass). */
    protected function requireAll(string ...$permissions): array
    {
        $user = $this->user();
        Auth::requireAll($user, $permissions);
        return $user;
    }

    /** A user with at least one of these permissions (admins always pass). */
    protected function requireAny(string ...$permissions): array
    {
        $user = $this->user();
        Auth::requireAny($user, $permissions);
        return $user;
    }
}
