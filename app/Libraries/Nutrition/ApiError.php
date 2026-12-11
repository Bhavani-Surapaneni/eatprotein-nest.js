<?php

namespace App\Libraries\Nutrition;

/**
 * An error the API reports to the client with its HTTP status (the NestJS
 * service's NotFoundException, ConflictException...). `details` is sent as
 * the response `result`, e.g. the missing profile fields.
 *
 * `errorCode` is a stable code the app can switch on; `errors` lists the bad
 * fields as {field, code, message} for validation failures.
 */
class ApiError extends \RuntimeException
{
    /** Default errorCode by HTTP status. */
    private const CODES = [
        400 => 'VALIDATION_FAILED',
        401 => 'AUTH_REQUIRED',
        403 => 'FORBIDDEN',
        404 => 'NOT_FOUND',
        409 => 'CONFLICT',
        422 => 'UNPROCESSABLE',
        502 => 'UPSTREAM_ERROR',
    ];

    /** @var int */
    public $status;
    /** @var mixed */
    public $details;
    /** @var string|null */
    public $errorCode;
    /** @var array|null {field, code, message}[] */
    public $errors;

    public function __construct(int $status, string $message, $details = null, ?string $errorCode = null, ?array $errors = null)
    {
        parent::__construct($message);
        $this->status = $status;
        $this->details = $details;
        $this->errorCode = $errorCode ?? (self::CODES[$status] ?? 'SERVER_ERROR');
        $this->errors = $errors;
    }

    /**
     * 400 VALIDATION_FAILED from {field, code, message, legacy} problems.
     * `result` keeps the old list of strings for current app builds.
     */
    public static function validation(array $problems): self
    {
        $errors = array_map(function ($p) {
            return ['field' => $p['field'], 'code' => $p['code'], 'message' => $p['message']];
        }, $problems);
        $legacy = array_map(function ($p) { return $p['legacy'] ?? ($p['field'] . ' ' . $p['message']); }, $problems);
        // One problem: say it; several: point at the fields.
        $message = count($errors) === 1 ? $errors[0]['message'] : 'Please check the highlighted fields.';
        return new self(400, $message, $legacy, 'VALIDATION_FAILED', $errors);
    }

    /** A 400 about one field, with its own code and message. */
    public static function field(string $field, string $code, string $legacy): self
    {
        return self::validation([[
            'field' => $field,
            'code' => $code,
            'message' => Messages::forField($field, $code) ?? $legacy,
            'legacy' => "$field $legacy",
        ]]);
    }

    public static function badRequest(string $message, $details = null, ?string $errorCode = null): self
    {
        return new self(400, $message, $details, $errorCode ?? 'BAD_REQUEST');
    }

    public static function unauthorized(string $message, ?string $errorCode = null): self
    {
        return new self(401, $message, null, $errorCode);
    }

    public static function forbidden(string $message, ?string $errorCode = null): self
    {
        return new self(403, $message, null, $errorCode);
    }

    public static function notFound(string $message, ?string $errorCode = null): self
    {
        return new self(404, $message, null, $errorCode);
    }

    public static function conflict(string $message, ?string $errorCode = null): self
    {
        return new self(409, $message, null, $errorCode);
    }

    /** 422; when $details carries a `code` (e.g. PROFILE_INCOMPLETE) it becomes the errorCode. */
    public static function unprocessable(string $message, $details = null): self
    {
        return new self(422, $message, $details, is_array($details) ? ($details['code'] ?? null) : null);
    }

    public static function badGateway(string $message): self
    {
        return new self(502, $message);
    }
}
