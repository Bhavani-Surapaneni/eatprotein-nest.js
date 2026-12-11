<?php

namespace App\Libraries\Nutrition\Clients;

use App\Libraries\Nutrition\ApiError;

/**
 * Admin product check (POST nutrition/admin/ai-assess): OpenAI gives Indian
 * per-100 g values (IFCT 2017 / ICMR-NIN first, the pack label when given)
 * and a healthy / moderate / limit verdict against ICMR-NIN, WHO and FSSAI.
 *
 * Saves nothing. The admin reviews the values and applies them in the
 * editor; the stored grade is still worked out by our own engine.
 */
class AiNutrition
{
    private const TIMEOUT_SECONDS = 90;
    public const VERDICTS = ['HEALTHY', 'MODERATE', 'LIMIT'];
    public const STANDARDS = ['NIN', 'WHO', 'FSSAI'];
    public const STATUSES = ['OK', 'WARN', 'FAIL'];

    private const PROMPT = <<<'TXT'
You are the nutrition reviewer for EatProtein, an Indian protein-food store. An admin is adding the product below and needs accurate per-100 g values for the Indian version of this food and a clear health verdict.

Values (per 100 g as sold; per 100 ml for drinks):
- Use, in this order: the pack label or ingredient list given by the admin; the Indian Food Composition Tables (IFCT 2017, ICMR-NIN); other Indian sources. Use USDA-style values only when no Indian value exists and say so in "basis".
- Match the form: raw vs cooked, dry vs soaked, with or without ghee/oil, Indian milk fat levels (toned, double toned, full cream, buffalo), Indian recipes for dishes.
- sodium in mg. Use null for a value you cannot estimate reasonably. Do not invent precision.

Verdict, judged for an average Indian adult eating a normal portion:
- HEALTHY: whole or minimally processed, or meets the limits below with good protein/fibre.
- MODERATE: fine in limited portions, or one limit is close/exceeded but the food has real benefits (nuts, ghee, paneer, cheese).
- LIMIT: high in fat, sugar or salt (HFSS), ultra-processed with little benefit, or industrial trans fat.

Checks, one line each, concrete numbers, admin-friendly wording:
- NIN: ICMR-NIN Dietary Guidelines for Indians (2024): whole grains, pulses, nuts, dairy and eggs encouraged; limit added sugar (under 5% of energy, about 25 g a day), salt under 5 g a day, refined oils and HFSS/ultra-processed foods; protein quality (complete or incomplete, PDCAAS-style); protein supplements are not needed by most people.
- WHO: free sugars under 10% of energy, saturated fat under 10% of energy, trans fat under 1% of energy, sodium under 2000 mg a day; WHO SEARO nutrient profile model for the category.
- FSSAI: Labelling and Display Regulations 2020 and the HFSS definition (energy from total sugar over 10%, energy from saturated fat over 10%, or sodium over 1 mg per kcal means HFSS, for processed packaged foods); trans fat in fats and oils at most 2%; Advertising and Claims Regulations 2018 for claims such as "high protein", "source of protein", "low fat", "low sugar". Say which claims this product may and may not carry.
- status per check: OK, WARN or FAIL.

summary: one plain sentence for the admin (verdict and main reason). identified: the exact food you assessed, so the admin can spot a mix-up. Lower confidence when the name is ambiguous and say what to confirm in "warnings".
TXT;

    public static function isEnabled(): bool
    {
        return OpenAiClient::isEnabled();
    }

    /** @param array{name: string, description: ?string, ingredients: ?string, brand: ?string, productForm: ?string, label: ?array} $in */
    public static function assess(array $in): array
    {
        $product = "Product:
" . json_encode(array_filter($in, function ($v) { return $v !== null && $v !== '' && $v !== []; }), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        try {
            $reply = OpenAiClient::json([
                ['role' => 'system', 'content' => self::PROMPT],
                ['role' => 'user', 'content' => $product],
            ], 'nutrition_assessment', self::schema(), self::TIMEOUT_SECONDS, 8000);
        } catch (OpenAiFailure $e) {
            if ($e->kind !== 'OFF') log_message('error', "AI assess OpenAI {$e->kind}: " . $e->getMessage());
            switch ($e->kind) {
                case 'OFF':
                    throw new ApiError(503, 'The AI check is off: set nutrition.openaiApiKey in the API .env.', null, 'AI_OFF');
                case 'NO_CREDIT':
                    throw new ApiError(503, 'The AI check is off: the OpenAI account has no credit left. Add credit at platform.openai.com > Billing.', null, 'AI_OFF');
                case 'BUSY':
                    throw new ApiError(503, 'The AI check is busy. Try again in a minute.', null, 'AI_BUSY');
                case 'REFUSED':
                    throw ApiError::unprocessable('The AI could not assess this product. Check the name and try again.');
                case 'DOWN':
                    throw ApiError::badGateway('The AI check is not reachable right now; try again');
                default:
                    throw ApiError::badGateway('The AI check returned an unexpected answer; try again');
            }
        }
        $data = $reply['data'];
        if (!isset($data['values'], $data['verdict'])) {
            log_message('error', 'AI assess: unexpected reply ' . substr(json_encode($data), 0, 300));
            throw ApiError::badGateway('The AI check returned an unexpected answer; try again');
        }
        return self::withHfss(self::clean($data), $in['productForm'] ?? null) + ['model' => $reply['model']];
    }

    /**
     * Our own FSSAI HFSS calculation on the values (packaged foods only):
     * energy from total sugar over 10%, from saturated fat over 10%, or
     * sodium over 1 mg per kcal. A failed check never stays "HEALTHY".
     */
    public static function withHfss(array $r, ?string $productForm): array
    {
        $v = $r['values'];
        $kcal = $v['calories'];
        if ($productForm !== 'PACKAGED' || !$kcal) return $r + ['hfss' => null];
        $over = [];
        if ($v['sugar'] !== null && $v['sugar'] * 4 / $kcal > 0.10) $over[] = 'sugar ' . round($v['sugar'] * 400 / $kcal) . '% of energy';
        if ($v['saturatedFat'] !== null && $v['saturatedFat'] * 9 / $kcal > 0.10) $over[] = 'saturated fat ' . round($v['saturatedFat'] * 900 / $kcal) . '% of energy';
        if ($v['sodium'] !== null && $v['sodium'] / $kcal > 1) $over[] = 'sodium ' . round($v['sodium'] / $kcal, 1) . ' mg per kcal';
        $known = $v['sugar'] !== null && $v['saturatedFat'] !== null && $v['sodium'] !== null;
        $r['hfss'] = ['isHfss' => (bool) $over, 'complete' => $known, 'over' => $over];
        $r['checks'][] = [
            'standard' => 'FSSAI',
            'status' => $over ? 'FAIL' : ($known ? 'OK' : 'WARN'),
            'note' => 'Calculated by EatProtein: ' . ($over ? 'HFSS (' . implode(', ', $over) . ')' : ($known ? 'not HFSS' : 'HFSS check incomplete: sugar, saturated fat or sodium unknown')),
        ];
        if ($over && $r['verdict'] === 'HEALTHY') $r['verdict'] = 'MODERATE';
        return $r;
    }

    private static function schema(): array
    {
        $n = ['type' => ['number', 'null']];
        $values = ['calories', 'protein', 'carbs', 'fat', 'fiber', 'sugar', 'addedSugar', 'saturatedFat', 'transFat', 'sodium', 'cholesterol'];
        return [
            'type' => 'object',
            'properties' => [
                'identified' => ['type' => 'string'],
                'basis' => ['type' => 'string'],
                'isBeverage' => ['type' => 'boolean'],
                'confidence' => ['type' => 'number'],
                'values' => [
                    'type' => 'object',
                    'properties' => array_fill_keys($values, $n),
                    'required' => $values,
                    'additionalProperties' => false,
                ],
                'verdict' => ['type' => 'string', 'enum' => self::VERDICTS],
                'summary' => ['type' => 'string'],
                'checks' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'standard' => ['type' => 'string', 'enum' => self::STANDARDS],
                            'status' => ['type' => 'string', 'enum' => self::STATUSES],
                            'note' => ['type' => 'string'],
                        ],
                        'required' => ['standard', 'status', 'note'],
                        'additionalProperties' => false,
                    ],
                ],
                'allowedClaims' => ['type' => 'array', 'items' => ['type' => 'string']],
                'warnings' => ['type' => 'array', 'items' => ['type' => 'string']],
            ],
            'required' => ['identified', 'basis', 'isBeverage', 'confidence', 'values', 'verdict', 'summary', 'checks', 'allowedClaims', 'warnings'],
            'additionalProperties' => false,
        ];
    }

    /** Bounds every number and string: the model's answer is a suggestion. */
    private static function clean(array $d): array
    {
        $max = ['calories' => 900, 'sodium' => 40000, 'cholesterol' => 3000];
        $values = [];
        foreach (['calories', 'protein', 'carbs', 'fat', 'fiber', 'sugar', 'addedSugar', 'saturatedFat', 'transFat', 'sodium', 'cholesterol'] as $k) {
            $v = $d['values'][$k] ?? null;
            $values[$k] = is_numeric($v) ? round(max(0, min($max[$k] ?? 100, (float) $v)), 1) : null;
        }
        // Parts cannot exceed their whole.
        foreach (['sugar' => 'carbs', 'addedSugar' => 'sugar', 'saturatedFat' => 'fat', 'transFat' => 'fat'] as $part => $whole) {
            if ($values[$part] !== null && $values[$whole] !== null && $values[$part] > $values[$whole]) $values[$part] = $values[$whole];
        }
        $str = function ($s, int $len) { return trim(mb_substr((string) $s, 0, $len)); };
        $list = function ($a, int $n) use ($str) { return array_values(array_filter(array_map(function ($s) use ($str) { return $str($s, 300); }, array_slice((array) $a, 0, $n)))); };
        $checks = [];
        foreach (array_slice((array) ($d['checks'] ?? []), 0, 9) as $c) {
            if (!in_array($c['standard'] ?? null, self::STANDARDS, true) || !in_array($c['status'] ?? null, self::STATUSES, true)) continue;
            $checks[] = ['standard' => $c['standard'], 'status' => $c['status'], 'note' => $str($c['note'] ?? '', 400)];
        }
        return [
            'identified' => $str($d['identified'] ?? '', 200),
            'basis' => $str($d['basis'] ?? '', 300),
            'isBeverage' => (bool) ($d['isBeverage'] ?? false),
            'confidence' => round(max(0, min(1, (float) ($d['confidence'] ?? 0.5))), 2),
            'values' => $values,
            'verdict' => in_array($d['verdict'], self::VERDICTS, true) ? $d['verdict'] : 'MODERATE',
            'summary' => $str($d['summary'] ?? '', 400),
            'checks' => $checks,
            'allowedClaims' => $list($d['allowedClaims'] ?? [], 8),
            'warnings' => $list($d['warnings'] ?? [], 6),
        ];
    }
}
