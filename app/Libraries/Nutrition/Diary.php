<?php

namespace App\Libraries\Nutrition;

use App\Libraries\Nutrition\Engine\Dates;
use App\Libraries\Nutrition\Engine\Diet;
use App\Libraries\Nutrition\Engine\Insights;
use App\Libraries\Nutrition\Engine\Js;
use App\Libraries\Nutrition\Engine\NutritionEngine;
use App\Libraries\Nutrition\Engine\Recommend;
use App\Libraries\Nutrition\Engine\Targets;

/** A user's food diary: what they ate, against their daily targets. */
class Diary
{
    private const MEALS = ['BREAKFAST', 'LUNCH', 'SNACKS', 'DINNER'];

    private static function fromRow(array $r): array
    {
        return [
            'id' => $r['id'],
            'userId' => $r['user_id'],
            'date' => substr($r['log_date'], 0, 10),
            'meal' => $r['meal'],
            // null for a scanned food that is not in the catalogue (see Scan)
            'productId' => Db::int($r['product_id']),
            'priceId' => Db::int($r['price_id']),
            'source' => $r['source'] ?? 'CATALOGUE',
            'productName' => $r['product_name'],
            'quantity' => (float) $r['quantity'],
            'grams' => (float) $r['grams'],
            'calories' => (float) $r['calories'],
            'protein' => (float) $r['protein'],
            'carbs' => (float) $r['carbs'],
            'fat' => (float) $r['fat'],
            'fiber' => Db::num($r['fiber']),
            'createdAt' => Db::iso($r['created_at']),
        ];
    }

    private static function macrosOf(array $log): array
    {
        return ['calories' => $log['calories'], 'protein' => $log['protein'], 'carbs' => $log['carbs'], 'fat' => $log['fat'], 'fiber' => $log['fiber']];
    }

    /** The macro columns a food log stores. */
    private static function snapshotOf(array $m): array
    {
        return ['calories' => $m['calories'], 'protein' => $m['protein'], 'carbs' => $m['carbs'], 'fat' => $m['fat'], 'fiber' => $m['fiber'] ?? null];
    }

    private static function toView(array $log): array
    {
        return [
            'id' => $log['id'],
            'date' => $log['date'],
            'meal' => $log['meal'],
            'productId' => $log['productId'],
            'priceId' => $log['priceId'],
            // CATALOGUE, OPEN_FOOD_FACTS (barcode not in the catalogue) or PHOTO (estimate from a meal photo)
            'source' => $log['source'],
            'productName' => $log['productName'],
            'quantity' => $log['quantity'],
            'grams' => $log['grams'],
            'nutrition' => self::macrosOf($log),
            'createdAt' => $log['createdAt'],
        ];
    }

    /** Never report negative "remaining" to the user; over-eating is an insight. */
    private static function remainingOf(array $targets, array $eaten): array
    {
        $left = function ($t, $e) { return max(0, Js::round(($t - $e) * 10) / 10); };
        return [
            'calories' => max(0, Js::round($targets['calories'] - $eaten['calories'])),
            'protein' => $left($targets['protein'], $eaten['protein']),
            'carbs' => $left($targets['carbs'], $eaten['carbs']),
            'fat' => $left($targets['fat'], $eaten['fat']),
            'fiber' => $left($targets['fiber'] ?? 0, $eaten['fiber'] ?? 0),
        ];
    }

    private static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }

    public static function log(string $userId, array $dto): array
    {
        // When a family member is given, the food is logged for them, not the user.
        // The user's own SELF member is the user: that food is their own log.
        $memberId = isset($dto['memberId']) ? (int) $dto['memberId'] : null;
        if ($memberId !== null) Family::assertOwns($userId, $memberId);
        if ($memberId !== null && $memberId === Family::selfId($userId)) $memberId = null;

        $item = array_diff_key($dto, ['date' => 1, 'meal' => 1, 'memberId' => 1]);
        $resolved = isset($item['manual']) ? self::resolveManual($item['manual']) : (isset($item['scanItem']) ? self::resolveScanItem($userId, $item) : NutritionService::resolveItem($item) + ['source' => 'CATALOGUE', 'sourceRef' => null]);
        $id = self::uuid();
        $now = Db::now();
        $date = $dto['date'] ?? Dates::todayIst();
        Db::insert('nutrition_food_log', [
            'id' => $id,
            'user_id' => $userId,
            'member_id' => $memberId,
            'log_date' => $date,
            'meal' => $dto['meal'] ?? Dates::mealAt(),
            'product_id' => $resolved['productId'],
            'price_id' => $resolved['priceId'] ?? null,
            'product_name' => mb_substr($resolved['name'], 0, 500),
            'quantity' => $resolved['quantity'],
            'grams' => $resolved['grams'],
            'source' => $resolved['source'],
            'source_ref' => $resolved['sourceRef'],
            'created_at' => $now,
            'updated_at' => $now,
        ] + self::snapshotOf($resolved['nutrition']));
        Family::syncProtein($userId);
        // The updated ring, so the app redraws the widget without another call:
        // the user's own ring, or the member's progress for a member's log.
        $ring = $memberId === null
            ? ['for' => 'USER', 'memberId' => Family::selfId($userId)] + Health::ring($userId, $date)
            : ['for' => 'MEMBER'] + Family::progress($userId, $memberId, $date);
        return self::toView(self::own($userId, $id)) + ['ring' => $ring];
    }

    /** A food typed by hand: the protein is what the user says they ate (never guessed); the rest is optional. */
    private static function resolveManual(array $m): array
    {
        return [
            'productId' => null,
            'priceId' => null,
            'name' => $m['name'],
            'quantity' => 1,
            'grams' => $m['grams'] ?? 100,
            'nutrition' => [
                'calories' => $m['calories'] ?? 0,
                'protein' => $m['protein'],
                'carbs' => $m['carbs'] ?? 0,
                'fat' => $m['fat'] ?? 0,
                'fiber' => null,
            ],
            'source' => 'MANUAL',
            'sourceRef' => null,
        ];
    }

    /** A scanned food outside the catalogue: the macros come from the signed token, scaled to the grams eaten. */
    private static function resolveScanItem(string $userId, array $item): array
    {
        $food = Scan::readScanItem($userId, $item['scanItem']);
        return [
            'productId' => null,
            'priceId' => null,
            'name' => $food['name'],
            'quantity' => 1,
            'grams' => $item['grams'],
            'nutrition' => NutritionEngine::scaleMacros(['basisGrams' => 100] + $food['per100g'], $item['grams']),
            'source' => $food['source'],
            'sourceRef' => $food['ref'],
        ];
    }

    public static function update(string $userId, string $id, array $dto): array
    {
        $log = self::own($userId, $id);

        $portion = [];
        if ($log['productId'] === null) {
            // A scanned food has no label to recalculate from: its stored macros scale with the grams.
            if (isset($dto['quantity'])) throw ApiError::field('quantity', 'NOT_ALLOWED', 'cannot be changed for a scanned food; change grams instead');
            if (isset($dto['grams']) && $log['grams'] > 0) {
                $f = $dto['grams'] / $log['grams'];
                $portion = ['grams' => $dto['grams']] + NutritionEngine::scaleMacros([
                    'basisGrams' => 1, 'calories' => $log['calories'], 'protein' => $log['protein'],
                    'carbs' => $log['carbs'], 'fat' => $log['fat'], 'fiber' => $log['fiber'],
                ], $f);
                unset($portion['sugar']);
            }
        } elseif ($log['priceId'] !== null && isset($dto['quantity'])) {
            $portion = self::snapshot(['priceId' => $log['priceId'], 'quantity' => $dto['quantity']]);
        } elseif ($log['priceId'] === null && isset($dto['grams'])) {
            $portion = self::snapshot(['productId' => $log['productId'], 'grams' => $dto['grams']]);
        } elseif ($log['priceId'] === null && isset($dto['quantity'])) {
            $portion = self::snapshot(['productId' => $log['productId'], 'quantity' => $dto['quantity']]);
        }
        $row = $portion + (isset($dto['meal']) ? ['meal' => $dto['meal']] : []);
        if ($row) Db::conn()->table('nutrition_food_log')->where('id', $id)->update($row + ['updated_at' => Db::now()]);
        Family::syncProtein($userId);

        return self::toView(self::own($userId, $id));
    }

    public static function remove(string $userId, string $id): void
    {
        self::own($userId, $id);
        Db::exec('UPDATE nutrition_food_log SET deleted_at = ? WHERE id = ?', [Db::now(), $id]);
        Family::syncProtein($userId);
    }

    /** Everything the "Today" screen needs in one call. */
    public static function day(string $userId, ?string $date): array
    {
        $date = $date ?? Dates::todayIst();
        $logs = self::logsFor($userId, $date);
        $eaten = NutritionEngine::sumMacros(array_map([self::class, 'macrosOf'], $logs));
        $profile = UserProfiles::tryGet($userId);

        $meals = array_map(function ($meal) use ($logs) {
            $mealLogs = Js::filter($logs, function ($log) use ($meal) { return $log['meal'] === $meal; });
            return [
                'meal' => $meal,
                'totals' => NutritionEngine::sumMacros(array_map([self::class, 'macrosOf'], $mealLogs)),
                'items' => array_map([self::class, 'toView'], $mealLogs),
            ];
        }, self::MEALS);

        $base = ['date' => $date, 'eaten' => $eaten, 'energySplit' => NutritionEngine::energySplit($eaten), 'meals' => $meals];
        if (isset($profile['missingFields'])) {
            return $base + ['profileIncomplete' => ['missingFields' => $profile['missingFields']]];
        }
        if ($profile['targets'] === null) {
            return $base + ['targets' => null, 'targetsUnavailable' => $profile['targetsUnavailable']];
        }
        return $base + [
            'targets' => $profile['targets'],
            'remaining' => self::remainingOf($profile['targets'], $eaten),
            'coverage' => Targets::coverage($eaten, $profile['targets']),
            'insights' => Insights::day($eaten, $profile['targets']),
            'assumed' => $profile['assumed'],
        ];
    }

    public static function trends(string $userId, array $q): array
    {
        $days = $q['days'];
        $endDate = $q['endDate'] ?? Dates::todayIst();
        $startDate = Dates::addDays($endDate, -($days - 1));
        $rows = Db::rows(
            'SELECT log_date, SUM(calories) AS calories, SUM(protein) AS protein, SUM(carbs) AS carbs, SUM(fat) AS fat, SUM(fiber) AS fiber
             FROM nutrition_food_log WHERE user_id = ? AND deleted_at IS NULL AND log_date BETWEEN ? AND ? GROUP BY log_date',
            [$userId, $startDate, $endDate]
        );
        $byDay = [];
        foreach ($rows as $r) $byDay[substr($r['log_date'], 0, 10)] = $r;

        $profile = UserProfiles::tryGet($userId);
        $targets = $profile['targets'] ?? null;

        $series = [];
        for ($i = 0; $i < $days; $i++) {
            $date = Dates::addDays($startDate, $i);
            $sum = $byDay[$date] ?? null;
            $eaten = [
                'calories' => Js::round((float) ($sum['calories'] ?? 0)),
                'protein' => Js::round((float) ($sum['protein'] ?? 0) * 10) / 10,
                'carbs' => Js::round((float) ($sum['carbs'] ?? 0) * 10) / 10,
                'fat' => Js::round((float) ($sum['fat'] ?? 0) * 10) / 10,
                'fiber' => Js::round((float) ($sum['fiber'] ?? 0) * 10) / 10,
            ];
            $day = ['date' => $date, 'logged' => $sum !== null, 'eaten' => $eaten];
            if ($targets) $day['coverage'] = Targets::coverage($eaten, $targets);
            $series[] = $day;
        }

        $logged = Js::filter($series, function ($d) { return $d['logged']; });
        $average = function (string $key) use ($logged) {
            if (!$logged) return 0;
            $sum = 0;
            foreach ($logged as $d) $sum += $d['eaten'][$key];
            return Js::round(($sum / count($logged)) * 10) / 10;
        };

        // Consecutive logged days ending today (or yesterday, so an unlogged
        // morning does not break the streak).
        $streak = 0;
        for ($i = count($series) - 1; $i >= 0; $i--) {
            if ($series[$i]['logged']) $streak++;
            elseif ($i === count($series) - 1) continue;
            else break;
        }

        $result = [
            'startDate' => $startDate,
            'endDate' => $endDate,
            'days' => $series,
            'daysLogged' => count($logged),
            'streak' => $streak,
            'averages' => [
                'calories' => $average('calories'),
                'protein' => $average('protein'),
                'carbs' => $average('carbs'),
                'fat' => $average('fat'),
            ],
        ];
        if ($targets) {
            $result['targets'] = $targets;
            $result['proteinGoalDays'] = count(array_filter($logged, function ($d) use ($targets) { return $d['eaten']['protein'] >= $targets['protein']; }));
        }
        return $result;
    }

    /** "What should I eat next?" for the signed-in user. */
    public static function recommendations(string $userId, array $q): array
    {
        $date = $q['date'] ?? Dates::todayIst();
        $meal = $q['meal'] ?? Dates::mealAt();
        $profile = UserProfiles::get($userId);
        UserProfiles::requireTargets($profile);

        $logs = self::logsFor($userId, $date);
        $eaten = NutritionEngine::sumMacros(array_map([self::class, 'macrosOf'], $logs));
        $remaining = self::remainingOf($profile['targets'], $eaten);

        $diets = Diet::allowed($profile['diet']);
        $eatenToday = array_flip(array_filter(array_map(function ($l) { return $l['productId']; }, $logs), 'is_int'));
        $inStore = $q['storeId'] ? array_flip(Shop::storeProductIds($q['storeId'])) : null;

        $candidates = [];
        foreach (Catalog::all() as $food) {
            if ($food['suggestible'] && in_array($food['dietType'], $diets, true) && !isset($eatenToday[$food['productId']])
                && ($inStore === null || isset($inStore[$food['productId']]))) {
                $candidates[] = $food;
            }
        }

        return [
            'date' => $date,
            'meal' => $meal,
            'diet' => $profile['diet'],
            'goal' => $profile['body']['goal'],
            'targets' => $profile['targets'],
            'eaten' => $eaten,
            'remaining' => $remaining,
            'suggestions' => Recommend::recommend([
                'candidates' => $candidates,
                'remaining' => $remaining,
                'targets' => $profile['targets'],
                'goal' => $profile['body']['goal'],
                'meal' => $meal,
                'limit' => $q['limit'],
            ]),
        ];
    }

    /** One family member's day: what they ate (by meal), their totals and protein progress. */
    public static function memberDay(string $userId, int $memberId, ?string $date): array
    {
        Family::assertOwns($userId, $memberId);
        $date = $date ?? Dates::todayIst();
        $logs = array_map([self::class, 'fromRow'], Db::rows(
            // The user's own SELF member is the user: their food is the personal diary (member_id NULL).
            $memberId === Family::selfId($userId)
                ? 'SELECT * FROM nutrition_food_log WHERE user_id = ? AND member_id IS NULL AND log_date = ? AND deleted_at IS NULL ORDER BY created_at, id'
                : 'SELECT * FROM nutrition_food_log WHERE user_id = ? AND member_id = ? AND log_date = ? AND deleted_at IS NULL ORDER BY created_at, id',
            $memberId === Family::selfId($userId) ? [$userId, $date] : [$userId, $memberId, $date]
        ));
        // The app's Daily Protein Log: protein only, three meals. Anything saved as a
        // snack is listed under Dinner so the meals always add up to the total.
        $meals = array_map(function ($meal) use ($logs) {
            $mealLogs = array_values(array_filter($logs, function ($log) use ($meal) {
                return ($log['meal'] === 'SNACKS' ? 'DINNER' : $log['meal']) === $meal;
            }));
            return [
                'meal' => $meal,
                'protein' => round(array_sum(array_column($mealLogs, 'protein')), 1),
                'items' => array_map(function ($log) {
                    return ['id' => $log['id'], 'name' => $log['productName'], 'grams' => $log['grams'], 'protein' => round($log['protein'], 1)];
                }, $mealLogs),
            ];
        }, ['BREAKFAST', 'LUNCH', 'DINNER']);
        $p = Family::progress($userId, $memberId, $date);
        return [
            'date' => $date,
            'memberId' => $p['memberId'],
            'name' => $p['name'],
            'protein' => [
                'consumed' => $p['consumedProtein'],
                'goal' => $p['dailyProtein'],
                'remaining' => $p['remainingProtein'],
                'percent' => $p['percent'],
            ],
            'meals' => $meals,
        ];
    }

    /**
     * Adds every food of one meal in one call ("Add to Lunch"): all are saved or none.
     * Returns the member's updated daily log.
     */
    public static function logMeal(string $userId, array $body): array
    {
        $memberId = (int) ($body['memberId'] ?? 0);
        if ($memberId <= 0) throw ApiError::field('memberId', 'REQUIRED', 'is required');
        $meal = strtoupper((string) ($body['meal'] ?? ''));
        if (!in_array($meal, ['BREAKFAST', 'LUNCH', 'DINNER'], true)) throw ApiError::field('meal', 'INVALID', 'must be BREAKFAST, LUNCH or DINNER');
        $items = $body['items'] ?? null;
        if (!is_array($items) || !$items || count($items) > 20) throw ApiError::field('items', 'REQUIRED', 'must list 1 to 20 foods');

        $common = ['memberId' => $memberId, 'meal' => $meal] + (isset($body['date']) ? ['date' => $body['date']] : []);
        // Every food is checked before anything is saved.
        $dtos = array_map(function ($item) use ($common) {
            if (!is_array($item)) throw ApiError::field('items', 'INVALID', 'each food must be an object');
            return Dto::createFoodLog($common + $item);
        }, array_values($items));
        Db::transaction(function () use ($userId, $dtos) {
            foreach ($dtos as $dto) self::log($userId, $dto);
        });
        return self::memberDay($userId, $memberId, $dtos[0]['date'] ?? null);
    }

    private static function logsFor(string $userId, string $date): array
    {
        // The personal diary is the user's own food only; food logged for a
        // family member (member_id set) belongs to that member, not here.
        return array_map([self::class, 'fromRow'], Db::rows(
            'SELECT * FROM nutrition_food_log WHERE user_id = ? AND log_date = ? AND member_id IS NULL AND deleted_at IS NULL ORDER BY created_at, id',
            [$userId, $date]
        ));
    }

    private static function own(string $userId, string $id): array
    {
        $row = Db::row('SELECT * FROM nutrition_food_log WHERE id = ? AND user_id = ? AND deleted_at IS NULL', [$id, $userId]);
        if (!$row) throw ApiError::notFound('Food log not found');
        return self::fromRow($row);
    }

    /** Fresh macro snapshot for an edited portion. */
    private static function snapshot(array $item): array
    {
        $resolved = NutritionService::resolveItem($item);
        return ['quantity' => $resolved['quantity'], 'grams' => $resolved['grams']] + self::snapshotOf($resolved['nutrition']);
    }
}
