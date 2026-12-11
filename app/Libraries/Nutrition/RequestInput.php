<?php

namespace App\Libraries\Nutrition;

use CodeIgniter\HTTP\IncomingRequest;

/** All request input in one array: JSON body, raw JSON, form fields, then query string. */
class RequestInput
{
    public static function all(IncomingRequest $request): array
    {
        $data = [];

        try {
            $json = $request->getJSON(true);
        } catch (\Throwable $e) {
            $json = null;
        }
        if (is_array($json)) {
            $data = $json;
        } else {
            // JSON sent without a JSON Content-Type header.
            $raw = trim((string) $request->getBody());
            if ($raw !== '' && ($raw[0] === '{' || $raw[0] === '[')) {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) $data = $decoded;
            }
        }

        // The body wins; form fields and the query string fill what is missing.
        return $data + ($request->getPost() ?? []) + ($request->getGet() ?? []);
    }

    /** A positive integer from a number or numeric string, otherwise null. */
    public static function userId(array $data): ?int
    {
        $v = $data['userId'] ?? null;
        if (is_int($v)) return $v > 0 ? $v : null;
        if (is_string($v) && ctype_digit(trim($v))) {
            $n = (int) trim($v);
            return $n > 0 ? $n : null;
        }
        return null;
    }
}