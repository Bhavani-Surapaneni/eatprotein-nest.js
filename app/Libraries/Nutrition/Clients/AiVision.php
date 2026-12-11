<?php

namespace App\Libraries\Nutrition\Clients;

use App\Libraries\Nutrition\ApiError;

/**
 * Names the foods in a meal photo and estimates each portion, with the
 * OpenAI API (see OpenAiClient).
 *
 * The model only recognises; it never writes to the diary. The caller matches
 * each item to catalogue products and the user confirms before anything is
 * logged.
 */
class AiVision
{
    private const TIMEOUT_SECONDS = 60;

    private const PROMPT = <<<'TXT'
You are the food recogniser of EatProtein, an Indian protein-nutrition app. The photo was taken by a user who wants to log what they are about to eat.

List every distinct food or drink you can see. For each one:
- name: a short everyday English name as an Indian user would say it ("boiled egg", "chicken biryani", "paneer butter masala", "toned milk", "whey protein shake"). Name the dish, not its ingredients, unless the ingredients are served separately.
- searchTerms: 1 to 3 alternative names to search a grocery and food catalogue with, most likely first (for example "curd" and "dahi", or "roti" and "chapati").
- grams: your best estimate of the edible weight on the plate or in the glass (millilitres count as grams for drinks). Use the plate, cutlery, hands and packaging for scale. Count pieces when you can (2 eggs is about 100 g).
- pieces: how many pieces you count, or null when the food is not countable.
- per100g: typical values per 100 g of this food as served: calories (kcal), protein, carbs, fat and fiber (grams). Use standard Indian food composition values; for a packaged product with a readable label, use the label.
- confidence: 0 to 1, how sure you are of the name.

Rules:
- Do not invent foods you cannot see. Ignore plates, cutlery, sauces in negligible amounts and garnish.
- If the photo shows no food or drink, return an empty items list and set notFood to true.
- If a packaged product's brand is readable, put it at the start of the name ("Amul toned milk").
TXT;

    public static function isEnabled(): bool
    {
        return OpenAiClient::isEnabled();
    }

    /**
     * @return array{notFood: bool, items: list<array{name: string, searchTerms: list<string>, grams: float, pieces: ?int, per100g: array, confidence: float}>, model: string}
     */
    public static function recognise(string $imageBytes, string $mediaType): array
    {
        try {
            $reply = OpenAiClient::json([[
                'role' => 'user',
                'content' => [
                    ['type' => 'image_url', 'image_url' => ['url' => "data:$mediaType;base64," . base64_encode($imageBytes)]],
                    ['type' => 'text', 'text' => self::PROMPT],
                ],
            ]], 'meal_photo', self::schema(), self::TIMEOUT_SECONDS, 8000);
        } catch (OpenAiFailure $e) {
            if ($e->kind !== 'OFF') log_message('error', "Photo scan OpenAI {$e->kind}: " . $e->getMessage());
            switch ($e->kind) {
                case 'OFF':
                case 'NO_CREDIT':
                    throw new ApiError(503, 'Photo scan is not available right now. Scan the barcode or search by name instead.', null, 'PHOTO_SCAN_OFF');
                case 'BUSY':
                    throw new ApiError(503, 'Photo scan is busy right now. Try again in a minute.', null, 'PHOTO_SCAN_BUSY');
                case 'BAD_REQUEST':
                    throw ApiError::unprocessable('This photo could not be read. Take another photo with the food in good light.');
                case 'REFUSED':
                    throw ApiError::unprocessable('This photo could not be scanned. Try a photo of just the food.');
                case 'TOO_LONG':
                    throw ApiError::unprocessable('Too many foods in one photo. Take a photo of fewer items.');
                case 'DOWN':
                    throw ApiError::badGateway('Photo scan is not reachable right now; try again');
                default:
                    throw ApiError::badGateway('Photo scan returned an unexpected answer; try again');
            }
        }
        $data = $reply['data'];
        if (!isset($data['items']) || !is_array($data['items'])) {
            log_message('error', 'Photo scan: unexpected reply ' . substr(json_encode($data), 0, 300));
            throw ApiError::badGateway('Photo scan returned an unexpected answer; try again');
        }
        return ['notFood' => (bool) ($data['notFood'] ?? false), 'items' => self::clean($data['items']), 'model' => $reply['model']];
    }

    private static function schema(): array
    {
        $num = ['type' => 'number'];
        return [
            'type' => 'object',
            'properties' => [
                'notFood' => ['type' => 'boolean'],
                'items' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'name' => ['type' => 'string'],
                            'searchTerms' => ['type' => 'array', 'items' => ['type' => 'string']],
                            'grams' => $num,
                            'pieces' => ['type' => ['integer', 'null']],
                            'per100g' => [
                                'type' => 'object',
                                'properties' => ['calories' => $num, 'protein' => $num, 'carbs' => $num, 'fat' => $num, 'fiber' => $num],
                                'required' => ['calories', 'protein', 'carbs', 'fat', 'fiber'],
                                'additionalProperties' => false,
                            ],
                            'confidence' => $num,
                        ],
                        'required' => ['name', 'searchTerms', 'grams', 'pieces', 'per100g', 'confidence'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['notFood', 'items'],
            'additionalProperties' => false,
        ];
    }

    /** Bounds every number: the model's estimates are suggestions, never trusted as-is. */
    private static function clean(array $items): array
    {
        $clamp = function ($v, float $min, float $max): float {
            return round(max($min, min($max, (float) $v)), 1);
        };
        $out = [];
        foreach (array_slice($items, 0, 8) as $item) {
            $name = trim(mb_substr((string) ($item['name'] ?? ''), 0, 120));
            if ($name === '') continue;
            $p = $item['per100g'] ?? [];
            $per100g = [
                'calories' => $clamp($p['calories'] ?? 0, 0, 900),
                'protein' => $clamp($p['protein'] ?? 0, 0, 100),
                'carbs' => $clamp($p['carbs'] ?? 0, 0, 100),
                'fat' => $clamp($p['fat'] ?? 0, 0, 100),
                'fiber' => $clamp($p['fiber'] ?? 0, 0, 100),
            ];
            // Macros cannot weigh more than the food.
            $sum = $per100g['protein'] + $per100g['carbs'] + $per100g['fat'] + $per100g['fiber'];
            if ($sum > 100) {
                foreach (['protein', 'carbs', 'fat', 'fiber'] as $k) $per100g[$k] = round($per100g[$k] * 100 / $sum, 1);
            }
            $terms = array_values(array_filter(array_map(function ($t) { return trim(mb_substr((string) $t, 0, 60)); }, (array) ($item['searchTerms'] ?? []))));
            $out[] = [
                'name' => $name,
                'searchTerms' => array_slice($terms, 0, 3),
                'grams' => $clamp($item['grams'] ?? 100, 1, 2000),
                'pieces' => isset($item['pieces']) && is_numeric($item['pieces']) ? max(1, min(50, (int) $item['pieces'])) : null,
                'per100g' => $per100g,
                'confidence' => $clamp($item['confidence'] ?? 0.5, 0, 1),
            ];
        }
        return $out;
    }
}
