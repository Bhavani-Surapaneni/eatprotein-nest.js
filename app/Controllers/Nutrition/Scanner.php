<?php

namespace App\Controllers\Nutrition;

use App\Libraries\Nutrition\Input;
use App\Libraries\Nutrition\Scan;

/**
 * The customer app's food scanner (Bearer token from nutrition/auth/firebase).
 * Results are suggestions; the app logs the food the user confirms with
 * POST nutrition/me/logs ({ productId, grams } or { scanItem, grams }).
 */
class Scanner extends NutritionController
{

    /** GET nutrition/scan/search?q= — catalogue foods by name, to correct a scan. */
    public function search()
    {
        return $this->handle(function () {
            $this->queryCustomerId();
            $query = $this->query();
            unset($query['userId'], $query['user_id']);
            $in = new Input($query);
            $q = $in->string('q', ['required' => true, 'notEmpty' => true, 'max' => 100, 'query' => true]);
            $limit = $in->int('limit', ['min' => 1, 'max' => 30, 'query' => true]) ?? 10;
            $in->done();
            return ['query' => $q, 'items' => Scan::search($q, $limit)];
        });
    }

    /** POST nutrition/scan/photo — multipart field "photo" (JPG, PNG or WebP, up to 3.5 MB). */
    public function photo()
    {
        return $this->handle(function () {
            $out = Scan::photo($this->queryCustomerId(), $this->request->getFile('photo'));
            return $this->request->getGet('compact') ? self::compactPhoto($out) : $out;
        });
    }

    /** ?compact=1: only what the app needs to show the result and log it. */
    private static function compactPhoto(array $out): array
    {
        $out['items'] = array_map(function ($i) {
            $est = $i['scanItem']['per100g'] ?? [];
            return [
                'name' => $i['name'],
                'grams' => $i['grams'],
                'confidence' => $i['confidence'],
                'protein' => isset($est['protein'], $i['grams']) ? round($est['protein'] * $i['grams'] / 100, 1) : null,
                'proteinPer100g' => $est['protein'] ?? null,
                'caloriesPer100g' => $est['calories'] ?? null,
                'scanToken' => $i['scanItem']['token'] ?? null,
            ];
        }, $out['items']);
        return $out;
    }
}
