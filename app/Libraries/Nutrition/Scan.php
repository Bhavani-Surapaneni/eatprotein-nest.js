<?php

namespace App\Libraries\Nutrition;

use App\Libraries\Nutrition\Clients\AiVision;
use App\Libraries\Nutrition\Clients\OpenFoodFactsClient;
use App\Libraries\Nutrition\Engine\Dates;

/**
 * The food scanner of the customer app: barcode, name search and meal photo.
 *
 * Everything returned here is a suggestion. Nothing is logged until the user
 * confirms with POST nutrition/me/logs, either:
 *   - { productId, grams }  a catalogue food (its label gives the macros), or
 *   - { scanItem, grams }   a food that is not in the catalogue: an Open Food
 *     Facts product or a photo estimate. scanItem is a token signed here, so
 *     the macros that get logged are the ones the server worked out, never
 *     values the app made up.
 */
class Scan
{
    public const SOURCES = ['OPEN_FOOD_FACTS', 'PHOTO'];
    private const PHOTO_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
    /** Photos are sent to OpenAI base64-encoded; keep them under 5 MB encoded. */
    private const PHOTO_MAX_BYTES = 3670016; // 3.5 MB
    private const SEARCH_LIMIT = 10;

    // ---------------------------------------------------------------- barcode

    /** GET nutrition/scan/barcode/:code */
    public static function barcode(string $userId, string $code): array
    {
        $code = trim($code);
        if (!preg_match(Dto::BARCODE, $code)) {
            throw ApiError::field('barcode', 'INVALID', 'must be 8-14 digits (EAN/UPC)');
        }

        $productId = self::productForBarcode($code);
        if ($productId !== null && ($food = self::food($productId)) !== null) {
            return ['barcode' => $code, 'matched' => true, 'source' => 'CATALOGUE', 'food' => $food, 'scanItem' => null, 'suggestions' => []];
        }

        // Not in the catalogue: Open Food Facts knows most packaged foods.
        $off = OpenFoodFactsClient::lookup($code);
        if (!$off['found']) {
            return ['barcode' => $code, 'matched' => false, 'source' => null, 'food' => null, 'scanItem' => null, 'suggestions' => []];
        }
        $v = $off['values'] ?? [];
        $name = trim(implode(' ', array_filter([$v['brandName'] ?? null, $off['name'] ?? null])));
        $per100g = self::per100g($v);
        $item = null;
        if ($name !== '' && $per100g !== null) {
            $item = self::scanItemView($userId, [
                'name' => $name,
                'per100g' => $per100g,
                'source' => 'OPEN_FOOD_FACTS',
                'ref' => $code,
                'servingGrams' => isset($v['servingGrams']) && $v['servingGrams'] > 0 ? (float) $v['servingGrams'] : null,
                'imageUrl' => $off['imageUrl'] ?? null,
            ]);
        }
        return [
            'barcode' => $code,
            'matched' => false,
            'source' => 'OPEN_FOOD_FACTS',
            'food' => null,
            // null when Open Food Facts has the product but not its calories or protein.
            'scanItem' => $item,
            // Catalogue foods with a similar name, for the user who prefers one.
            'suggestions' => $name !== '' ? self::search((string) ($off['name'] ?? $name), 5) : [],
        ];
    }

    /** The catalogue product with this barcode; EAN-13 and UPC-A spellings of one code match. */
    private static function productForBarcode(string $code): ?int
    {
        $trimmed = ltrim($code, '0');
        $variants = array_values(array_unique([$code, $trimmed, '0' . $trimmed, str_pad($trimmed, 13, '0', STR_PAD_LEFT)]));
        $row = Db::row(
            'SELECT n.product_id FROM nutrition_profile n JOIN product_nutrition p ON p.id = n.product_id
             WHERE n.barcode IN ' . Db::in($variants) . " AND p.status = 'ACTIVE' ORDER BY n.product_id LIMIT 1",
            $variants
        );
        return $row ? (int) $row['product_id'] : null;
    }

    // ----------------------------------------------------------------- search

    /** GET nutrition/scan/search?q= — catalogue foods (with a nutrition label) by name. */
    public static function search(string $query, int $limit = self::SEARCH_LIMIT): array
    {
        $words = self::words($query);
        if (!$words) return [];
        $phrase = implode(' ', $words);
        $scored = [];
        foreach (Catalog::all() as $food) {
            $name = implode(' ', self::words((string) $food['name']));
            $hits = 0;
            foreach ($words as $w) {
                if (preg_match('/\b' . preg_quote($w, '/') . '/u', $name)) $hits++;
            }
            if ($hits === 0) continue;
            $score = $hits / count($words) * 10;
            if ($name === $phrase) $score += 10;
            elseif (strpos($name, $phrase) === 0) $score += 5;
            elseif (strpos($name, $phrase) !== false) $score += 3;
            // Shorter names are closer matches ("egg" before "egg fried rice masala").
            $score -= min(3, mb_strlen($name) / 40);
            $scored[] = [$score, $food];
        }
        usort($scored, function ($a, $b) {
            return $b[0] <=> $a[0] ?: strcmp($a[1]['name'], $b[1]['name']);
        });
        return array_map(function ($s) { return self::view($s[1]); }, array_slice($scored, 0, $limit));
    }

    private static function words(string $text): array
    {
        $text = mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text));
        return array_values(array_filter(explode(' ', $text), function ($w) { return mb_strlen($w) >= 2; }));
    }

    /** POST nutrition/scan/photo — multipart field "photo". */
    public static function photo(string $userId, $file): array
    {
        if ($file && in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) throw self::photoTooLarge();
        if (!$file || !$file->isValid()) throw ApiError::field('photo', 'REQUIRED', 'is required (multipart field "photo")');
        // Judge the bytes, not the type the client claims.
        $info = @getimagesize($file->getTempName());
        $mime = $info['mime'] ?? null;
        if (!in_array($mime, self::PHOTO_TYPES, true)) throw ApiError::field('photo', 'INVALID_TYPE', 'must be a JPG, PNG or WebP image');
        if ($file->getSize() > self::PHOTO_MAX_BYTES) throw self::photoTooLarge();

        self::assertPhotoScanLeft($userId);
        [$bytes, $sentMime] = self::shrinkPhoto((string) file_get_contents($file->getTempName()), $mime);
        try {
            $seen = AiVision::recognise($bytes, $sentMime);
        } finally {
            // The AI can take a minute; the shared host drops an idle MySQL connection by then.
            Db::conn()->close();
            Db::conn()->initialize();
        }
        // Counted once it worked: a failed call costs the user nothing.
        self::countPhotoScan($userId);

        $items = array_map(function ($item) use ($userId) {
            return [
                'name' => $item['name'],
                'grams' => $item['grams'],
                'pieces' => $item['pieces'],
                'confidence' => $item['confidence'],
                // A photo scan uses the AI's values only, never catalogue products.
                'matches' => [],
                // Logs the AI's estimate.
                'scanItem' => self::scanItemView($userId, [
                    'name' => $item['name'],
                    'per100g' => $item['per100g'],
                    'source' => 'PHOTO',
                    'ref' => null,
                    'servingGrams' => $item['grams'],
                    'imageUrl' => null,
                ]),
            ];
        }, $seen['items']);

        return [
            'notFood' => $seen['notFood'] || !$items,
            'items' => $items,
            'meal' => Dates::mealAt(),
            'scansLeftToday' => self::photoScansLeft($userId),
        ];
    }

    /**
     * A smaller copy (longest side 1024 px, JPEG) is much faster for the AI to read.
     * Anything GD cannot handle is sent as it came.
     *
     * @return array{0: string, 1: string} bytes and mime type
     */
    private static function shrinkPhoto(string $bytes, string $mime): array
    {
        if (!function_exists('imagecreatefromstring')) return [$bytes, $mime];
        $size = @getimagesizefromstring($bytes);
        if (!$size || max($size[0], $size[1]) <= 1024 || $size[0] * $size[1] > 24000000) return [$bytes, $mime];
        $src = @imagecreatefromstring($bytes);
        if (!$src) return [$bytes, $mime];
        // Phone photos are often stored sideways with the turn noted in EXIF, which re-saving drops.
        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data('data://image/jpeg;base64,' . base64_encode($bytes));
            $angle = [3 => 180, 6 => 270, 8 => 90][$exif['Orientation'] ?? 0] ?? 0;
            if ($angle) $src = imagerotate($src, $angle, 0);
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $scale = 1024 / max($w, $h);
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        ob_start();
        $ok = imagejpeg($dst, null, 82);
        $out = (string) ob_get_clean();
        return $ok && $out !== '' ? [$out, 'image/jpeg'] : [$bytes, $mime];
    }

    private static function photoTooLarge(): ApiError
    {
        return ApiError::validation([[
            'field' => 'photo',
            'code' => 'TOO_LARGE',
            'message' => 'Choose a photo under 3.5 MB.',
            'legacy' => 'photo must be 3.5 MB or smaller',
        ]]);
    }

    private static function photoScanKey(string $userId): string
    {
        return 'nutrition_photo_scans_' . preg_replace('/\W/', '', $userId) . '_' . Dates::todayIst();
    }

    /** Each photo scan is a paid API call: a daily allowance per user. */
    private static function assertPhotoScanLeft(string $userId): void
    {
        $limit = (int) config('Nutrition')->photoScansPerDay;
        if ($limit > 0 && self::photoScansLeft($userId) <= 0) {
            throw new ApiError(429, "You have used today's $limit photo scans. Scan a barcode or search by name instead.", null, 'PHOTO_SCAN_LIMIT');
        }
    }

    private static function countPhotoScan(string $userId): void
    {
        $cache = \Config\Services::cache();
        $key = self::photoScanKey($userId);
        $cache->save($key, (int) ($cache->get($key) ?? 0) + 1, 26 * 3600);
    }

    private static function photoScansLeft(string $userId): ?int
    {
        $limit = (int) config('Nutrition')->photoScansPerDay;
        if ($limit <= 0) return null;
        return max(0, $limit - (int) (\Config\Services::cache()->get(self::photoScanKey($userId)) ?? 0));
    }

    // ------------------------------------------------------ scanned food token

    /** What the app shows for a food outside the catalogue, with the token that logs it. */
    private static function scanItemView(string $userId, array $item): array
    {
        $minutes = max(5, (int) config('Nutrition')->scanItemMinutes);
        $payload = [
            'u' => $userId,
            'n' => mb_substr($item['name'], 0, 200),
            'm' => $item['per100g'],
            's' => $item['source'],
            'r' => $item['ref'],
            'e' => time() + $minutes * 60,
        ];
        $body = self::b64(json_encode($payload, JSON_UNESCAPED_UNICODE));
        return [
            'token' => $body . '.' . self::b64(hash_hmac('sha256', $body, Auth::signingKey('scan-item'), true)),
            'name' => $payload['n'],
            'source' => $item['source'],
            'per100g' => $item['per100g'],
            'servingGrams' => $item['servingGrams'],
            'imageUrl' => $item['imageUrl'],
            'expiresAt' => gmdate('Y-m-d\TH:i:s\Z', $payload['e']),
        ];
    }

    /**
     * The food a scanItem token stands for: name, per100g, source, ref.
     * Only the user it was made for can log it, and only before it expires.
     */
    public static function readScanItem(string $userId, string $token): array
    {
        $parts = explode('.', $token);
        $valid = count($parts) === 2
            && hash_equals(self::b64(hash_hmac('sha256', $parts[0], Auth::signingKey('scan-item'), true)), $parts[1]);
        $p = $valid ? json_decode((string) self::unb64($parts[0]), true) : null;
        if (!is_array($p) || ($p['u'] ?? null) !== $userId || !in_array($p['s'] ?? null, self::SOURCES, true)) {
            throw ApiError::field('scanItem', 'INVALID', 'is not a valid scanned food; scan again');
        }
        if ((int) ($p['e'] ?? 0) < time()) {
            throw ApiError::field('scanItem', 'EXPIRED', 'has expired; scan the food again');
        }
        return ['name' => $p['n'], 'per100g' => $p['m'], 'source' => $p['s'], 'ref' => $p['r']];
    }

    private static function b64(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private static function unb64(string $text)
    {
        return base64_decode(strtr($text, '-_', '+/'));
    }

    // ---------------------------------------------------------------- helpers

    /** per-100 g macros from label values, or null without calories and protein. */
    private static function per100g(array $v): ?array
    {
        if (!isset($v['calories'], $v['protein'])) return null;
        $basis = (float) ($v['basisGrams'] ?? 100) ?: 100;
        $f = 100 / $basis;
        $n = function ($x) use ($f) { return $x === null ? 0.0 : round((float) $x * $f, 1); };
        return ['calories' => $n($v['calories']), 'protein' => $n($v['protein']), 'carbs' => $n($v['carbs'] ?? null), 'fat' => $n($v['fat'] ?? null), 'fiber' => $n($v['fiber'] ?? null)];
    }

    private static function food(int $productId): ?array
    {
        $food = Catalog::get($productId);
        return $food ? self::view($food) : null;
    }

    /** The part of a catalogue food the scanner shows (no grade until verified). */
    private static function view(array $food): array
    {
        $food = Catalog::customerFood($food);
        return [
            'productId' => $food['productId'],
            'name' => $food['name'],
            'imagePath' => $food['imagePath'],
            'per100g' => $food['per100g'],
            'servingGrams' => $food['servingGrams'],
            'dietType' => $food['dietType'],
            'labels' => $food['labels'],
            'health' => [
                'grade' => $food['health']['grade'] ?? null,
                'color' => $food['health']['color'] ?? null,
                'label' => $food['health']['label'] ?? null,
                'eatProteinScore' => $food['health']['eatProteinScore'] ?? null,
                'nutriScore' => $food['health']['nutriScore'] ?? null,
            ],
            'verified' => $food['verified'],
        ];
    }
}
