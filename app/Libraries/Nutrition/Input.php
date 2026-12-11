<?php

namespace App\Libraries\Nutrition;

/**
 * Request validation in the spirit of the NestJS DTOs: every rule failure
 * is collected and reported together as a 400 with the field messages.
 *
 *   $in = new Input($body);
 *   $grams = $in->number('grams', ['min' => 1, 'max' => 200000]);
 *   $in->done();
 */
class Input
{
    /** @var array */
    private $data;
    /** @var string */
    private $prefix;
    /** @var array[] {field, code, message, legacy} */
    private $errors = [];

    public function __construct($data, string $prefix = '')
    {
        $this->data = is_array($data) ? $data : [];
        $this->prefix = $prefix;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->data) && $this->data[$key] !== null;
    }

    /** Was the key sent at all (null included)? For "omitted = unchanged" fields. */
    public function sent(string $key): bool
    {
        return array_key_exists($key, $this->data);
    }

    public function raw(string $key)
    {
        return $this->data[$key] ?? null;
    }

    /**
     * Records a problem with one field. $message is the developer text kept in
     * the old `result` list; the app shows the friendly text from Messages
     * (by field and code, with the rule's min / max filled in).
     */
    public function fail(string $key, string $message, string $code = 'INVALID', array $rule = []): void
    {
        $field = $this->prefix . $key;
        $this->errors[] = [
            'field' => $field,
            'code' => $code,
            'message' => Messages::forField($key, $code, $rule) ?? ucfirst($field . ' ' . $message) . '.',
            'legacy' => $field . ' ' . $message,
        ];
    }

    /** Adds problems already shaped as {field, code, message, legacy}. */
    public function failAll(array $problems): void
    {
        foreach ($problems as $p) $this->errors[] = $p;
    }

    public function errors(): array
    {
        return $this->errors;
    }

    public function merge(Input $nested): void
    {
        $this->errors = array_merge($this->errors, $nested->errors());
    }

    /**
     * Records every field that is not in $allowed (a typo such as "weightkg"
     * would otherwise be ignored while the reply says success). Used by the
     * unified /nutrition/me API; older routes keep accepting extra fields so
     * current app builds are not broken.
     */
    public function rejectUnknown(array $allowed): void
    {
        foreach (array_keys($this->data) as $key) {
            if (!in_array((string) $key, $allowed, true)) {
                $this->fail((string) $key, 'is not a supported field', 'UNKNOWN_FIELD');
            }
        }
    }

    /** Throws 400 VALIDATION_FAILED with every problem collected. */
    public function done(): void
    {
        if ($this->errors) throw ApiError::validation($this->errors);
    }

    private function missing(string $key, bool $required, array $o = []): bool
    {
        if ($this->has($key)) return false;
        if ($required) $this->fail($key, 'is required', 'REQUIRED', $o);
        return true;
    }

    /** A number (query strings are converted); null when omitted. Options: required, min, max, positive. */
    public function number(string $key, array $o = []): ?float
    {
        if ($this->missing($key, !empty($o['required']), $o)) return null;
        $v = $this->data[$key];
        if (is_string($v) && !empty($o['query']) && is_numeric(trim($v))) $v = (float) trim($v);
        if (!is_int($v) && !is_float($v) || !is_finite((float) $v)) {
            $this->fail($key, 'must be a number', 'INVALID_TYPE', $o);
            return null;
        }
        return $this->bounds($key, (float) $v, $o);
    }

    /** An integer; query-string values are converted when `query` is set. */
    public function int(string $key, array $o = []): ?int
    {
        if ($this->missing($key, !empty($o['required']), $o)) return isset($o['default']) ? $o['default'] : null;
        $v = $this->data[$key];
        if (is_string($v) && !empty($o['query']) && preg_match('/^-?\d+$/', trim($v))) $v = (int) trim($v);
        if (is_float($v) && floor($v) == $v) $v = (int) $v;
        if (!is_int($v)) {
            $this->fail($key, 'must be an integer number', 'INVALID_TYPE', $o);
            return null;
        }
        $checked = $this->bounds($key, $v, $o);
        return $checked === null ? null : (int) $checked;
    }

    private function bounds(string $key, $v, array $o)
    {
        if (isset($o['min']) && $v < $o['min']) { $this->fail($key, "must not be less than {$o['min']}", 'OUT_OF_RANGE', $o); return null; }
        if (isset($o['max']) && $v > $o['max']) { $this->fail($key, "must not be greater than {$o['max']}", 'OUT_OF_RANGE', $o); return null; }
        if (!empty($o['positive']) && $v <= 0) { $this->fail($key, 'must be a positive number', 'OUT_OF_RANGE', $o); return null; }
        return $v;
    }

    public function bool(string $key, array $o = []): ?bool
    {
        if ($this->missing($key, !empty($o['required']), $o)) return null;
        $v = $this->data[$key];
        if (!empty($o['query']) && ($v === 'true' || $v === 'false')) return $v === 'true';
        if (!is_bool($v)) {
            $this->fail($key, 'must be a boolean value', 'INVALID_TYPE');
            return null;
        }
        return $v;
    }

    /** Options: required, max (length), notEmpty, pattern + patternMessage. */
    public function string(string $key, array $o = []): ?string
    {
        if ($this->missing($key, !empty($o['required']), $o)) return null;
        $v = $this->data[$key];
        if (!is_string($v)) {
            $this->fail($key, 'must be a string', 'INVALID_TYPE', $o);
            return null;
        }
        if (!empty($o['notEmpty']) && trim($v) === '') { $this->fail($key, 'should not be empty', 'REQUIRED', $o); return null; }
        if (isset($o['min']) && mb_strlen($v) < $o['min']) { $this->fail($key, "must be longer than or equal to {$o['min']} characters", 'TOO_SHORT', $o); return null; }
        if (isset($o['max']) && mb_strlen($v) > $o['max']) { $this->fail($key, "must be shorter than or equal to {$o['max']} characters", 'TOO_LONG', $o); return null; }
        if (isset($o['pattern']) && !preg_match($o['pattern'], $v)) { $this->fail($key, $o['patternMessage'] ?? 'has the wrong format', 'INVALID_FORMAT', $o); return null; }
        return $v;
    }

    /** One of `allowed`. */
    public function oneOf(string $key, array $allowed, array $o = [])
    {
        if ($this->missing($key, !empty($o['required']), $o)) return $o['default'] ?? null;
        $v = $this->data[$key];
        if (!empty($o['query']) && is_string($v) && is_int($allowed[0] ?? null) && preg_match('/^\d+$/', $v)) $v = (int) $v;
        if (!in_array($v, $allowed, true)) {
            $this->fail($key, 'must be one of the following values: ' . implode(', ', array_map('strval', $allowed)), 'INVALID_OPTION', $o);
            return null;
        }
        return $v;
    }

    /** A JSON array (or comma-separated text for query strings). Options: min, max (items), each (callable($item, $i) -> ?error). */
    public function list(string $key, array $o = []): ?array
    {
        if ($this->missing($key, !empty($o['required']), $o)) return null;
        $v = $this->data[$key];
        if (is_string($v) && !empty($o['query'])) $v = array_map('trim', explode(',', $v));
        if (!is_array($v) || ($v !== [] && array_keys($v) !== range(0, count($v) - 1))) {
            $this->fail($key, 'must be an array', 'INVALID_TYPE');
            return null;
        }
        if (isset($o['min']) && count($v) < $o['min']) { $this->fail($key, "must contain at least {$o['min']} elements"); return null; }
        if (isset($o['max']) && count($v) > $o['max']) { $this->fail($key, "must contain no more than {$o['max']} elements"); return null; }
        if (!empty($o['unique']) && count(array_unique(array_map('serialize', $v))) !== count($v)) { $this->fail($key, "all elements must be unique"); return null; }
        if (isset($o['each'])) {
            foreach ($v as $i => $item) {
                $error = $o['each']($item, $i);
                if ($error !== null) { $this->fail($key, $error); return null; }
            }
        }
        return $v;
    }

    /** A nested object, validated by `$read(Input $nested)`. */
    public function object(string $key, callable $read, array $o = [])
    {
        if ($this->missing($key, !empty($o['required']), $o)) return null;
        $v = $this->data[$key];
        if (!is_array($v) || ($v !== [] && array_keys($v) === range(0, count($v) - 1))) {
            $this->fail($key, 'must be an object', 'INVALID_TYPE');
            return null;
        }
        $nested = new Input($v, $this->prefix . $key . '.');
        $result = $read($nested);
        $this->merge($nested);
        return $result;
    }
}
