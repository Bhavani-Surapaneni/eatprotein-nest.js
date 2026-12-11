<?php

namespace App\Libraries\Nutrition\Clients;

/**
 * OpenAI Chat Completions with structured outputs (a strict JSON schema).
 * The key stays on the server (nutrition.openaiApiKey in .env). Any
 * OpenAI-compatible API works: nutrition.openaiBaseUrl points at it (empty = OpenAI;
 * Google Gemini: https://generativelanguage.googleapis.com/v1beta/openai/). Failures are
 * thrown as OpenAiFailure with a kind, and each caller words its own message.
 */
class OpenAiClient
{
    private const DEFAULT_BASE_URL = 'https://api.openai.com/v1/';

    public static function isEnabled(): bool
    {
        return trim((string) config('Nutrition')->openaiApiKey) !== '';
    }

    /**
     * @return array{data: array, model: string}
     * @throws OpenAiFailure kind: OFF, NO_CREDIT, BUSY, BAD_REQUEST, DOWN, REFUSED, TOO_LONG, UNEXPECTED
     */
    public static function json(array $messages, string $schemaName, array $schema, int $timeoutSeconds, int $maxTokens): array
    {
        $config = config('Nutrition');
        if (!self::isEnabled()) throw new OpenAiFailure('OFF', 'nutrition.openaiApiKey is not set');

        // PHP's own limit (30 s by default) would kill the request with a fatal
        // error while the model is still answering: allow the call's timeout plus room to finish.
        @set_time_limit($timeoutSeconds + 20);
        $http = new \GuzzleHttp\Client(['timeout' => $timeoutSeconds, 'connect_timeout' => 10, 'http_errors' => false]);
        try {
            $base = trim((string) ($config->openaiBaseUrl ?? '')) ?: self::DEFAULT_BASE_URL;
            $res = $http->post(rtrim($base, '/') . '/chat/completions', [
                'headers' => ['Authorization' => 'Bearer ' . trim((string) $config->openaiApiKey)],
                'json' => [
                    'model' => $config->openaiModel,
                    'reasoning_effort' => 'low',
                    'max_completion_tokens' => $maxTokens,
                    'response_format' => [
                        'type' => 'json_schema',
                        'json_schema' => ['name' => $schemaName, 'strict' => true, 'schema' => $schema],
                    ],
                    'messages' => $messages,
                ],
            ]);
        } catch (\GuzzleHttp\Exception\GuzzleException $e) {
            // No answer within the timeout: the model is overloaded, not gone.
            $timedOut = stripos($e->getMessage(), 'timed out') !== false || stripos($e->getMessage(), 'cURL error 28') !== false;
            throw new OpenAiFailure($timedOut ? 'BUSY' : 'DOWN', 'connection error: ' . $e->getMessage());
        }

        $status = $res->getStatusCode();
        $body = json_decode((string) $res->getBody(), true);
        $error = is_array($body) ? ($body['error'] ?? null) : null;
        $detail = "HTTP $status: " . substr((string) ($error['message'] ?? $res->getBody()), 0, 300);
        if ($status === 503) throw new OpenAiFailure('BUSY', $detail);
        if ($status === 429) {
            throw new OpenAiFailure(($error['type'] ?? '') === 'insufficient_quota' ? 'NO_CREDIT' : 'BUSY', $detail);
        }
        if ($status === 400) throw new OpenAiFailure('BAD_REQUEST', $detail);
        if ($status !== 200 || !is_array($body)) throw new OpenAiFailure('DOWN', $detail);

        $choice = $body['choices'][0] ?? [];
        $message = $choice['message'] ?? [];
        if (!empty($message['refusal'])) throw new OpenAiFailure('REFUSED', (string) $message['refusal']);
        if (($choice['finish_reason'] ?? null) === 'length') throw new OpenAiFailure('TOO_LONG', 'reply cut off at max_completion_tokens');

        $text = (string) ($message['content'] ?? '');
        $data = json_decode($text, true);
        if (!is_array($data)) throw new OpenAiFailure('UNEXPECTED', 'reply is not JSON: ' . substr($text, 0, 300));
        return ['data' => $data, 'model' => (string) ($body['model'] ?? $config->openaiModel)];
    }
}
