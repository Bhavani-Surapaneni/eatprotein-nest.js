<?php

namespace App\Libraries\Nutrition;

use App\Libraries\Nutrition\Clients\FatSecretClient;
use App\Libraries\Nutrition\Clients\OpenFoodFactsClient;
use App\Libraries\Nutrition\Clients\UsdaClient;
use App\Libraries\Nutrition\Engine\Additives;
use App\Libraries\Nutrition\Engine\Js;
use App\Libraries\Nutrition\Engine\StoreCategory;
use App\Libraries\Nutrition\Sources\Derive;
use App\Libraries\Nutrition\Sources\FatSecret;
use App\Libraries\Nutrition\Sources\Identity;
use App\Libraries\Nutrition\Sources\Ifct;
use App\Libraries\Nutrition\Sources\IndianDishes;
use App\Libraries\Nutrition\Sources\Matching;
use App\Libraries\Nutrition\Sources\Merge;
use App\Libraries\Nutrition\Sources\OpenFoodFacts;
use App\Libraries\Nutrition\Sources\RecipeError;
use App\Libraries\Nutrition\Sources\RecipeEstimate;
use App\Libraries\Nutrition\Sources\Usda;

/**
 * Fills product nutrition automatically from external databases (Open Food
 * Facts by barcode or name, USDA FoodData Central and FatSecret by name) and
 * keeps every fetched record in our database for reuse and traceability.
 *
 * A candidate is: recordId, source, externalId, name, brand, dataType, url,
 * imageUrl, confidence, byBarcode, values, missing, identity.
 */
class Enrichment
{
    private const SOURCE_LABELS = ['INDIAN_RECIPE' => 'Indian recipe (IFCT 2017)', 'ICMR_NIN' => 'ICMR-NIN (IFCT 2017)', 'OPEN_FOOD_FACTS' => 'Open Food Facts', 'USDA' => 'USDA', 'FATSECRET' => 'FatSecret'];
    private const STEP_NAMES = self::SOURCE_LABELS + ['BARCODE' => 'Barcode'];
    /** FatSecret search has names only; full nutrition is fetched for this many best names. */
    private const FATSECRET_DETAILS = 3;
    /** Entries kept per database that did not match, for the admin to look at. */
    private const SHOWN_PER_SOURCE = 2;
    private const SAME_FOOD = ['ok' => true, 'reasons' => []];
    /** Admin-entered values are never replaced automatically. */
    private const ADMIN_SOURCES = ['MANUAL', 'LAB_TESTED', 'PRODUCT_LABEL', 'COMBO_CONTENTS'];
    /** Reuse a stored barcode record for this long before asking OFF again. */
    private const BARCODE_CACHE_SECONDS = 30 * 24 * 3600;
    private const RESTAURANT = '/restaurant|biryani|curry|meal|thali|tiffin|dish|cafe/i';
    private const SYSTEM_USER = 'auto-fill';
    private const MANUAL_ENTRY = 'Not found as this exact food in the Indian recipes, IFCT 2017, USDA, Open Food Facts or FatSecret: enter the values by hand '
        . '(from the pack label or a lab report)';
    /** Facts still worth looking for in another entry. */
    private const NOT_GAPS = ['servingGrams', 'ingredients', 'novaGroup', 'nutriScoreDeclared', 'proteinSource', 'foodCategory'];

    /** @var int Stands in for object identity between candidates (TypeScript compared references). */
    private static $refs = 0;

    // ---------------------------------------------------------------
    // Lookup
    // ---------------------------------------------------------------

    /**
     * The external entry for this product: its barcode, else the first
     * database (NAME_SEARCH_ORDER) with an entry that is this exact food.
     * Stores what it saw, applies nothing. `best` is null when no database
     * has the food: the values must then be entered by hand.
     * input: barcode, name, isDish, form, wholeFood.
     */
    public static function lookup(array $input): array
    {
        $barcode = $input['barcode'] ?? null;
        $name = $input['name'] ?? null;
        $form = $input['form'] ?? null;
        $warnings = [];
        $candidates = [];
        $steps = [];
        $best = null;

        if ($barcode) {
            try {
                $byBarcode = self::barcodeCandidate($barcode);
            } catch (ApiError $e) {
                throw $e;
            } catch (\Throwable $e) {
                $warnings[] = $e->getMessage();
                $byBarcode = null;
            }
            if ($byBarcode) $candidates[] = $byBarcode;
            if ($byBarcode && self::hasMacros($byBarcode['values'])) {
                $best = $byBarcode;
                $steps[] = ['source' => 'BARCODE', 'outcome' => 'MATCHED', 'detail' => "{$byBarcode['name']} (barcode $barcode)"];
            } else {
                $steps[] = [
                    'source' => 'BARCODE',
                    'outcome' => $byBarcode ? 'POSSIBLE' : 'NOT_FOUND',
                    'detail' => $byBarcode ? "{$byBarcode['name']} has no calories/macros on record" : "Barcode $barcode not in Open Food Facts",
                ];
            }
        }

        $product = ['name' => $name ?? '', 'form' => $form, 'isDish' => !empty($input['isDish'])];
        $ownLabelOnly = self::ownLabelMicros($form, !empty($input['wholeFood']));
        $fillers = [];
        $sources = $name && Matching::cleanName($name) !== '' ? Identity::NAME_SEARCH_ORDER : [];
        foreach ($sources as $source) {
            if ($best) {
                // Found: the remaining databases only fill what the match lacks.
                $gaps = self::fillableGaps(self::completeFrom($best, $fillers, $ownLabelOnly)['values'], $ownLabelOnly);
                if (!$gaps) {
                    $steps[] = ['source' => $source, 'outcome' => 'SKIPPED', 'detail' => 'Already found, nothing missing'];
                    continue;
                }
                $filler = self::gapFiller($source, $product, $warnings);
                $gives = $filler ? Js::filter($gaps, function ($f) use ($filler) { return Merge::flatten($filler['values'])[$f] !== null; }) : [];
                if ($filler && $gives) {
                    $fillers[] = $filler;
                    $candidates[] = $filler;
                    $steps[] = ['source' => $source, 'outcome' => 'FILLED', 'detail' => "{$filler['name']}: " . implode(', ', array_map([self::class, 'fieldName'], $gives))];
                } else {
                    $steps[] = ['source' => $source, 'outcome' => 'SKIPPED', 'detail' => 'No exact entry with the missing values'];
                }
                continue;
            }
            $errors = [];
            $hits = self::search($source, $product, $errors);
            $warnings = array_merge($warnings, $errors);

            $scored = Js::filter(array_map(function ($hit) use ($product) { return self::score($hit, $product); }, $hits), function ($c) {
                // A match must at least carry the macros.
                return $c['confidence'] >= Matching::MIN_SUGGEST_CONFIDENCE && self::hasMacros($c['hit']['mapped']['values']);
            });
            $scored = self::byConfidence($scored);
            $same = Js::filter($scored, function ($c) { return $c['identity']['ok']; });
            $confirmed = Js::filter($same, function ($c) { return $c['confidence'] >= Matching::AUTO_APPLY_CONFIDENCE; });
            $different = Js::filter($scored, function ($c) { return !$c['identity']['ok']; });

            $shown = $confirmed
                ? array_slice($confirmed, 0, 3)
                : array_merge(array_slice($same, 0, self::SHOWN_PER_SOURCE), array_slice($different, 0, self::SHOWN_PER_SOURCE));
            $stored = array_map(function ($c) { return self::store($c['hit'], $c['confidence'], $c['identity']); }, $shown);
            $candidates = array_merge($candidates, $stored);

            if ($confirmed) {
                $best = $stored[0];
                $steps[] = ['source' => $source, 'outcome' => 'MATCHED', 'detail' => $best['name']];
            } elseif ($errors && !$scored) {
                $steps[] = ['source' => $source, 'outcome' => 'ERROR', 'detail' => implode('; ', $errors)];
            } elseif ($same) {
                $steps[] = [
                    'source' => $source,
                    'outcome' => 'POSSIBLE',
                    'detail' => "\"{$same[0]['hit']['mapped']['name']}\" may be it (" . Js::num(Js::round($same[0]['confidence'] * 100)) . '% similar name)',
                ];
            } elseif ($different) {
                $first = $different[0];
                $steps[] = ['source' => $source, 'outcome' => 'REJECTED', 'detail' => "\"{$first['hit']['mapped']['name']}\" " . implode(', ', $first['identity']['reasons'])];
            } else {
                $steps[] = ['source' => $source, 'outcome' => 'NOT_FOUND', 'detail' => 'No entry with this name'];
            }
        }

        // The match first, then possible matches, then entries that are another food.
        $fillerRefs = array_map(function ($f) { return $f['_ref']; }, $fillers);
        $rank = function ($c) use ($best, $fillerRefs) {
            if ($best && $c['_ref'] === $best['_ref']) return 0;
            if (in_array($c['_ref'], $fillerRefs, true)) return 1;
            return $c['identity']['ok'] ? 2 : 3;
        };
        $order = array_keys($candidates);
        usort($order, function ($a, $b) use ($candidates, $rank) { return ($rank($candidates[$a]) - $rank($candidates[$b])) ?: ($a <=> $b); });
        $candidates = array_map(function ($i) use ($candidates) { return $candidates[$i]; }, $order);

        return [
            'query' => ['barcode' => $barcode, 'name' => $name, 'searchedAs' => $name ? Matching::searchQuery($name) : null, 'form' => $form],
            'best' => $best,
            'fillers' => $fillers,
            'candidates' => $candidates,
            'steps' => $steps,
            'warnings' => Js::unique($warnings),
        ];
    }

    /** Highest confidence first; ties: fewer missing facts first (stable). */
    private static function byConfidence(array $scored): array
    {
        $order = array_keys($scored);
        usort($order, function ($a, $b) use ($scored) {
            $x = $scored[$a];
            $y = $scored[$b];
            return ($y['confidence'] <=> $x['confidence'])
                ?: (count($x['hit']['mapped']['missing']) - count($y['hit']['mapped']['missing']))
                ?: ($a <=> $b);
        });
        return array_map(function ($i) use ($scored) { return $scored[$i]; }, $order);
    }

    /** Removes the internal identity marker before a candidate leaves the API. */
    public static function clean($value)
    {
        if (!is_array($value)) return $value;
        unset($value['_ref']);
        foreach ($value as $k => $v) if (is_array($v)) $value[$k] = self::clean($v);
        return $value;
    }

    /** [hint, categoryName] for a product in the admin form (also used by the score preview). */
    public static function hintFor(?int $categoryId, ?int $subCategoryId, string $name, ?string $productForm, ?string $barcode): array
    {
        $subCategory = Shop::subCategory($subCategoryId);
        $categoryName = Shop::categoryName($categoryId);
        return [
            StoreCategory::withProductForm(
                StoreCategory::hint($categoryName, $subCategory['name'] ?? null, $name),
                ['productForm' => $productForm, 'barcode' => $barcode]
            ),
            $categoryName,
        ];
    }

    /** Lookup for the admin form: the store category and the form the admin chose say what the product is. */
    public static function lookupForProduct(array $dto): array
    {
        $name = $dto['name'] ?? '';
        [$hint, $categoryName] = self::hintFor($dto['categoryId'], $dto['subCategoryId'], $name, $dto['productForm'], $dto['barcode']);
        $isDish = preg_match(self::RESTAURANT, ($categoryName ?? '') . " $name") === 1;
        $found = self::lookup([
            'barcode' => $dto['barcode'],
            'name' => $dto['name'],
            'isDish' => $isDish,
            'form' => $hint['form'],
            'wholeFood' => $hint['wholeFood'],
        ]);
        $complete = $found['best'] ? self::completeValues($found['best'], $found['fillers'], $hint) : null;
        return self::clean($found + ['complete' => $complete, 'hint' => $hint]);
    }

    /**
     * Nutrition of a mixed product from its ingredients and their shares
     * ("Rice 60%, Moong dal 30%, Ghee 5%, Salt"): each ingredient is looked up
     * as the raw food, then the values are added up by weight. Saves nothing.
     */
    public static function estimateFromIngredients(array $dto): array
    {
        try {
            $lines = RecipeEstimate::parse($dto['ingredients']);
        } catch (RecipeError $e) {
            throw ApiError::badRequest($e->getMessage());
        }

        $warnings = [];
        $parts = [];
        // One at a time: the databases rate-limit.
        foreach ($lines as $line) {
            $found = self::lookup(['name' => $line['name'], 'form' => 'LOOSE', 'wholeFood' => true]);
            $warnings = array_merge($warnings, $found['warnings']);
            $values = $found['best']
                ? self::completeValues($found['best'], $found['fillers'], [
                    'form' => 'LOOSE',
                    'wholeFood' => true,
                    'isBeverage' => false,
                    'foodCategory' => $found['best']['values']['label']['foodCategory'],
                ])['values']
                : null;
            $parts[] = $line + [
                'values' => $values,
                'match' => $found['best'],
                'possible' => array_map(function ($c) { return $c['name']; }, array_slice(Js::filter($found['candidates'], function ($c) { return $c['identity']['ok']; }), 0, 3)),
            ];
        }

        $summary = array_map(function ($p) {
            return [
                'name' => $p['name'],
                'percent' => Js::round($p['share'] * 1000) / 10,
                'match' => $p['match'] ? ['recordId' => $p['match']['recordId'], 'source' => $p['match']['source'], 'name' => $p['match']['name'], 'url' => $p['match']['url']] : null,
                'possible' => $p['match'] ? [] : $p['possible'],
            ];
        }, $parts);
        if (Js::some($parts, function ($p) { return !$p['values']; })) {
            return ['estimate' => null, 'parts' => $summary, 'warnings' => Js::unique($warnings)];
        }

        try {
            $sum = RecipeEstimate::sum($parts, $dto['ingredients']);
        } catch (RecipeError $e) {
            throw ApiError::badRequest($e->getMessage());
        }
        $hint = StoreCategory::hint(Shop::categoryName($dto['categoryId']), Shop::subCategory($dto['subCategoryId'])['name'] ?? null, $dto['name'] ?? '');
        $derived = Derive::values($sum['values'], ['wholeFood' => false, 'form' => $hint['form'], 'foodCategory' => $hint['foodCategory']]);
        $calculated = [];
        foreach (Merge::flatten($sum['values']) as $f => $v) {
            if ($v !== null && $f !== 'ingredients') $calculated[$f] = 'added up from the ingredients';
        }
        $calculated = array_merge($calculated, $derived['calculated']);
        return [
            'estimate' => [
                'values' => $derived['values'],
                'calculated' => $calculated,
                'assumedZero' => $sum['assumedZero'],
                'unknown' => $sum['unknown'],
            ],
            'parts' => $summary,
            'warnings' => Js::unique($warnings),
        ];
    }

    /** The best entry of one database that surely is this food (as a match would be), or null. */
    private static function gapFiller(string $source, array $product, array &$warnings): ?array
    {
        $scored = Js::filter(array_map(function ($hit) use ($product) { return self::score($hit, $product); }, self::search($source, $product, $warnings)), function ($c) {
            return $c['identity']['ok'] && $c['confidence'] >= Matching::AUTO_APPLY_CONFIDENCE && self::hasMacros($c['hit']['mapped']['values']);
        });
        $confirmed = self::byConfidence($scored);
        return $confirmed ? self::store($confirmed[0]['hit'], $confirmed[0]['confidence'], $confirmed[0]['identity']) : null;
    }

    private static function search(string $source, array $product, array &$warnings): array
    {
        try {
            switch ($source) {
                case 'INDIAN_RECIPE':
                    // Scored and checked against the name or alias that matched ("kodi biryani").
                    return array_map(function ($d) {
                        $mapped = IndianDishes::map($d);
                        $mapped['name'] = $d['matchName'];
                        return ['kind' => 'recipe', 'raw' => $d, 'mapped' => $mapped];
                    }, IndianDishes::search(Matching::cleanName($product['name'])));
                case 'ICMR_NIN':
                    // Scored and checked against the name that matched (English or Indian-language).
                    return array_map(function ($f) {
                        $mapped = Ifct::map($f);
                        $mapped['name'] = $f['matchName'];
                        return ['kind' => 'ifct', 'raw' => $f, 'mapped' => $mapped];
                    }, Ifct::search(Matching::cleanName($product['name'])));
                case 'USDA':
                    return array_map(function ($f) { return ['kind' => 'usda', 'raw' => $f, 'mapped' => Usda::map($f)]; }, UsdaClient::search(Matching::searchQuery($product['name'])));
                case 'OPEN_FOOD_FACTS':
                    return array_map(function ($p) { return ['kind' => 'off', 'raw' => $p, 'mapped' => OpenFoodFacts::map($p)]; }, OpenFoodFactsClient::search(Matching::cleanName($product['name'])));
                case 'FATSECRET':
                    return array_map(function ($f) { return ['kind' => 'fatsecret', 'raw' => $f, 'mapped' => FatSecret::map($f)]; }, self::fatSecretFoods($product, $warnings));
            }
        } catch (ApiError $e) {
            throw $e;
        } catch (\Throwable $e) {
            $warnings[] = $e->getMessage();
        }
        return [];
    }

    private static function score(array $hit, array $product): array
    {
        $brand = in_array($hit['kind'], ['usda', 'ifct', 'recipe'], true) ? null : $hit['mapped']['values']['brandName'];
        $fresh = ($product['form'] ?? null) === 'LOOSE' || ($product['form'] ?? null) === 'FRESH_PREPARED';
        $isDish = !empty($product['isDish']);
        $name = $hit['mapped']['name'] ?? '';
        // "SP Chicken Biryani" is scored as "chicken biryani" against a recipe.
        $base = Matching::score($hit['kind'] === 'recipe' ? IndianDishes::dishWords($product['name']) : $product['name'], $name, $brand);
        $bonus = Matching::preparationBonus($name, $isDish)
            + self::sourceBonus($hit['kind'], $hit['kind'] === 'off' ? ($hit['raw']['countries_tags'] ?? null) : null, $isDish, (bool) $brand, $fresh, ($product['form'] ?? null) === 'PACKAGED');
        return [
            'hit' => $hit,
            'confidence' => min(0.99, max(0, $base + $bonus)),
            // A recipe must be this dish, word for word ("paneer butter masala dosa" is not the curry).
            'identity' => $hit['kind'] === 'recipe'
                ? IndianDishes::sameDish($product['name'], $name)
                : Identity::check($product, self::identityOf($hit)),
        ];
    }

    private static function store(array $hit, $confidence, array $identity): array
    {
        switch ($hit['kind']) {
            case 'off':
                return self::storeOff($hit['raw'], $confidence, false, $identity);
            case 'usda':
                return self::storeUsda($hit['raw'], $confidence, $identity);
            case 'ifct':
                return self::storeIfct($hit['raw'], $confidence, $identity);
            case 'recipe':
                return self::storeRecipe($hit['raw'], $confidence, $identity);
            default:
                return self::storeFatSecret($hit['raw'], $confidence, $identity);
        }
    }

    // ---------------------------------------------------------------
    // Auto-fill
    // ---------------------------------------------------------------

    /**
     * Looks the product up and saves the match when it is safe to: a barcode
     * match, or a name match that is this exact food at AUTO_APPLY_CONFIDENCE
     * and above (flagged for review). Values an admin entered are never
     * replaced unless `force`. With `sourceRecordId` the admin has picked the
     * match. Earlier automatic matches that turn out to be another food are unlinked.
     */
    public static function autoFill(int $productId, array $opts): array
    {
        $product = NutritionService::product($productId);
        // A pack of catalog products is not in any food database; it is summed from its contents.
        if (Combos::isCombo($productId)) {
            throw ApiError::conflict("Product $productId is a combo: its nutrition is calculated from its contents");
        }
        $existing = Profiles::find($productId);
        $barcode = ($opts['barcode'] ?? null) ?: ($existing['barcode'] ?? null) ?: null;
        $isDish = preg_match(self::RESTAURANT, ($product['categoryName'] ?? '') . " {$product['name']}") === 1;
        $hint = StoreCategory::withProductForm(
            StoreCategory::hint($product['categoryName'], $product['subCategoryName'], $product['name']),
            ['productForm' => $existing['productForm'] ?? null, 'barcode' => $barcode]
        );
        $identityProduct = ['name' => $product['name'], 'form' => $hint['form'], 'isDish' => $isDish];
        $userId = $opts['userId'] ?? self::SYSTEM_USER;

        $chosen = null;
        $candidates = [];
        $steps = [];
        $warnings = [];

        try {
            $protected = $existing && ($existing['isVerified'] || in_array($existing['source'], self::ADMIN_SOURCES, true));
            $unlinked = self::unlinkOtherFoods($productId, $identityProduct);

            if (!empty($opts['sourceRecordId'])) {
                $chosen = self::recordCandidate($opts['sourceRecordId'], $identityProduct);
                $candidates = [$chosen];
            } else {
                $found = self::lookup(['barcode' => $barcode, 'name' => $product['name'], 'isDish' => $isDish, 'form' => $hint['form'], 'wholeFood' => $hint['wholeFood']]);
                // Nothing confirmed: show the closest entry that is still this food.
                $chosen = $found['best'] ?? Js::find($found['candidates'], function ($c) { return $c['identity']['ok']; });
                $candidates = $found['candidates'];
                $steps = $found['steps'];
                $warnings = $found['warnings'];
            }

            $confirmed = !empty($opts['sourceRecordId'])
                ? $candidates
                : Js::filter($candidates, function ($c) {
                    return $c['identity']['ok'] && ($c['byBarcode'] || $c['confidence'] >= Matching::AUTO_APPLY_CONFIDENCE);
                });
            // Keep every record that surely is this product, applied or not:
            // they fill gaps and reveal conflicts, even with an admin's own values.
            SourceLinks::link($productId, array_map(function ($c) use ($opts) {
                return [
                    'recordId' => $c['recordId'],
                    'kind' => $c['byBarcode'] ? 'BARCODE' : (!empty($opts['sourceRecordId']) ? 'ADMIN_PICK' : 'NAME_MATCH'),
                    'confidence' => !empty($opts['sourceRecordId']) ? 1 : $c['confidence'],
                ];
            }, Js::filter($confirmed, function ($c) { return self::hasMacros($c['values']); })), $userId);
            $trail = $steps ? ' [' . self::describeSteps($steps) . ']' : '';
            $removed = $unlinked ? ' Removed earlier match ' . implode(', ', array_map(function ($n) { return "\"$n\""; }, $unlinked)) . ': a different food.' : '';
            $isConfirmed = $chosen && Js::some($confirmed, function ($c) use ($chosen) { return $c['_ref'] === $chosen['_ref']; });

            if ($chosen && !self::hasMacros($chosen['values'])) {
                $status = 'SUGGESTED';
                $note = "\"{$chosen['name']}\" has no calories/protein/carbs/fat on record; enter them from the pack";
            } elseif (!$chosen) {
                $status = 'NO_MATCH';
                $note = self::MANUAL_ENTRY . $trail;
            } elseif ($protected && empty($opts['force'])) {
                $status = 'SUGGESTED';
                $note = 'Match found; kept the values an admin entered';
            } elseif (!$isConfirmed) {
                $status = 'SUGGESTED';
                $note = "Possible match \"{$chosen['name']}\" (" . Js::num(Js::round($chosen['confidence'] * 100)) . "% similar); not saved automatically$trail";
            } else {
                $merged = self::apply($productId, $existing, $userId, $hint);
                $others = Js::filter($merged['sources'], function ($s) use ($merged) { return $s !== $merged['core']['source']; });
                $status = 'APPLIED';
                $note = 'Filled from ' . (self::SOURCE_LABELS[$merged['core']['source']] ?? $merged['core']['source'])
                    . ($merged['core']['recordId'] === $chosen['recordId'] ? ": {$chosen['name']}" : '')
                    . ($others ? '; gaps filled from ' . implode(', ', array_map(function ($s) { return self::SOURCE_LABELS[$s] ?? $s; }, $others)) : '');
            }

            // The values on the product came from a food that is not this one.
            if ($status !== 'APPLIED' && $unlinked && $existing && !$protected) {
                if (Merge::mergeSources(SourceLinks::inputs($productId))) self::apply($productId, $existing, $userId, $hint);
                else Profiles::update($productId, ['needsReview' => true]);
            }
            $note .= $removed;
        } catch (ApiError $e) {
            if ($e->status === 404) throw $e;
            $status = 'ERROR';
            $note = $e->getMessage();
        } catch (\Throwable $e) {
            $status = 'ERROR';
            $note = $e->getMessage();
            log_message('warning', "Auto-fill $productId failed: $note");
        }

        $row = [
            'status' => $status,
            'query' => mb_substr($product['name'], 0, 500),
            'source_record_id' => $chosen['recordId'] ?? null,
            'confidence' => $chosen['confidence'] ?? null,
            'message' => mb_substr($note, 0, 500),
            'attempted_at' => Db::now(),
        ];
        if (Db::row('SELECT product_id FROM nutrition_enrichment WHERE product_id = ?', [$productId])) {
            Db::conn()->table('nutrition_enrichment')->where('product_id', $productId)->update($row);
        } else {
            Db::insert('nutrition_enrichment', $row + ['product_id' => $productId]);
        }

        $profile = Profiles::find($productId);
        return self::clean([
            'status' => $status,
            'message' => $note,
            'match' => $chosen,
            'candidates' => $candidates,
            'steps' => $steps,
            'form' => $hint['form'],
            'warnings' => $warnings,
            'profile' => $profile,
            'health' => $profile ? Catalog::health($profile) : null,
        ]);
    }

    /**
     * Merges the product's values again from its linked records, e.g. after
     * one was unlinked. Values an admin entered or verified are left alone.
     */
    public static function remerge(int $productId, string $userId): bool
    {
        $existing = Profiles::find($productId);
        if (!$existing || $existing['isVerified'] || in_array($existing['source'], self::ADMIN_SOURCES, true)) return false;
        if (!Merge::mergeSources(SourceLinks::inputs($productId))) return false;
        $product = NutritionService::product($productId);
        $hint = StoreCategory::withProductForm(StoreCategory::hint($product['categoryName'], $product['subCategoryName'], $product['name']), $existing);
        self::apply($productId, $existing, $userId, $hint);
        return true;
    }

    /**
     * Drops automatic name matches that are another food by today's identity
     * rules. Admin picks and barcode matches stay. Returns the dropped entries' names.
     */
    private static function unlinkOtherFoods(int $productId, array $product): array
    {
        $wrong = Js::filter(SourceLinks::productLinks($productId), function ($l) use ($product) {
            return $l['kind'] === 'NAME_MATCH' && $l['linkedBy'] === self::SYSTEM_USER
                && !Identity::check($product, self::recordIdentity($l['sourceRecord']))['ok'];
        });
        if ($wrong) {
            $ids = array_map(function ($l) { return $l['id']; }, $wrong);
            Db::exec('DELETE FROM nutrition_source_link WHERE id IN ' . Db::in($ids), $ids);
        }
        return array_map(function ($l) { return $l['sourceRecord']['name']; }, $wrong);
    }

    // ---------------------------------------------------------------
    // Batch: fill the existing catalog, a few products per request
    // ---------------------------------------------------------------

    private static function emptyProgress(): array
    {
        return [
            'running' => false, 'startedAt' => null, 'finishedAt' => null, 'total' => 0, 'processed' => 0,
            'applied' => 0, 'suggested' => 0, 'noMatch' => 0, 'errors' => 0, 'current' => null, 'warnings' => [],
        ];
    }

    private static function batchRow(): array
    {
        $row = Db::row('SELECT * FROM nutrition_autofill_batch WHERE id = 1');
        if (!$row) {
            Db::insert('nutrition_autofill_batch', ['id' => 1, 'todo' => '[]', 'progress' => Db::json(self::emptyProgress()), 'updated_at' => Db::now()]);
            $row = Db::row('SELECT * FROM nutrition_autofill_batch WHERE id = 1');
        }
        return [
            'running' => (bool) $row['running'],
            'cancel' => (bool) $row['cancel'],
            'todo' => Db::decode($row['todo']) ?? [],
            'progress' => (Db::decode($row['progress']) ?: []) + self::emptyProgress(),
        ];
    }

    private static function saveBatch(array $b): void
    {
        $b['progress']['running'] = $b['running'];
        Db::exec(
            'UPDATE nutrition_autofill_batch SET running = ?, cancel = ?, todo = ?, progress = ?, updated_at = ? WHERE id = 1',
            [$b['running'] ? 1 : 0, $b['cancel'] ? 1 : 0, Db::json($b['todo']), Db::json($b['progress']), Db::now()]
        );
    }

    /** Starts filling products that need work, most widely stocked first. */
    public static function startBatch(array $opts): array
    {
        $batch = self::batchRow();
        if ($batch['running']) throw ApiError::conflict('Auto-fill is already running');

        $since = gmdate('Y-m-d H:i:s', time() - ($opts['retryAfterDays'] ?? 7) * 86400);
        $recentlyTried = array_flip(array_map('intval', array_column(
            Db::rows('SELECT product_id FROM nutrition_enrichment WHERE attempted_at >= ?', [$since]),
            'product_id'
        )));
        $combos = array_flip(Combos::comboIds());
        $todo = Js::filter(Worklist::items(), function ($i) use ($recentlyTried, $combos) {
            return in_array($i['status'], ['NO_DATA', 'SUSPECT', 'UNRATED'], true)
                && !isset($recentlyTried[$i['productId']]) && !isset($combos[$i['productId']]);
        });
        usort($todo, function ($a, $b) { return $b['storeCount'] - $a['storeCount']; });
        $todo = array_slice($todo, 0, $opts['limit'] ?? 500);

        $progress = array_merge(self::emptyProgress(), ['running' => true, 'startedAt' => Js::iso(time()), 'total' => count($todo)]);
        if (UsdaClient::usesDemoKey()) {
            $progress['warnings'][] = 'USDA is using DEMO_KEY (a few lookups per hour); set nutrition.usdaApiKey for generic foods';
        }
        self::saveBatch([
            'running' => true,
            'cancel' => false,
            'todo' => array_map(function ($i) { return ['id' => $i['productId'], 'name' => $i['name']]; }, $todo),
            'progress' => $progress,
        ]);
        return $progress;
    }

    public static function cancelBatch(): array
    {
        Db::exec('UPDATE nutrition_autofill_batch SET cancel = 1 WHERE id = 1');
        return self::batchRow()['progress'];
    }

    /**
     * The batch's progress, after working on it for up to `seconds` (0 = just
     * report). Admins polling the progress keep the batch moving; a cron job
     * (`php spark nutrition:autofill`) can do the same without a browser open.
     */
    public static function batchProgress(int $seconds): array
    {
        $deadline = microtime(true) + $seconds;
        if ($seconds <= 0 || !self::batchRow()['running']) return self::batchRow()['progress'];

        // One worker at a time: take the lock unless another request holds it.
        $lockUntil = gmdate('Y-m-d H:i:s', time() + $seconds + 60);
        $taken = Db::exec(
            'UPDATE nutrition_autofill_batch SET locked_until = ? WHERE id = 1 AND running = 1 AND (locked_until IS NULL OR locked_until < ?)',
            [$lockUntil, gmdate('Y-m-d H:i:s')]
        );
        if (!$taken) return self::batchRow()['progress'];

        try {
            while (microtime(true) < $deadline) {
                $batch = self::batchRow();
                if (!$batch['running']) break;
                if ($batch['cancel']) {
                    $batch['progress']['warnings'][] = 'Stopped by an admin';
                    $batch['todo'] = [];
                }
                $item = array_shift($batch['todo']);
                if (!$item) {
                    $batch['running'] = false;
                    $batch['cancel'] = false;
                    $batch['progress']['current'] = null;
                    $batch['progress']['finishedAt'] = Js::iso(time());
                    self::saveBatch($batch);
                    $p = $batch['progress'];
                    log_message('info', "Auto-fill finished: {$p['applied']} filled, {$p['suggested']} suggestions, {$p['noMatch']} not found, {$p['errors']} errors");
                    break;
                }
                $batch['progress']['current'] = $item['name'];
                self::saveBatch($batch);

                try {
                    $result = self::autoFill((int) $item['id'], []);
                    $key = ['APPLIED' => 'applied', 'SUGGESTED' => 'suggested', 'NO_MATCH' => 'noMatch'][$result['status']] ?? 'errors';
                    $batch['progress'][$key]++;
                    foreach ($result['warnings'] as $w) {
                        if (!in_array($w, $batch['progress']['warnings'], true) && count($batch['progress']['warnings']) < 10) $batch['progress']['warnings'][] = $w;
                    }
                } catch (\Throwable $e) {
                    $batch['progress']['errors']++;
                    log_message('warning', "Batch auto-fill {$item['id']} failed: " . $e->getMessage());
                }
                $batch['progress']['processed']++;
                // Re-read the cancel flag set by another request meanwhile.
                $batch['cancel'] = self::batchRow()['cancel'];
                self::saveBatch($batch);
            }
        } finally {
            Db::exec('UPDATE nutrition_autofill_batch SET locked_until = NULL WHERE id = 1');
        }
        return self::batchRow()['progress'];
    }

    // ---------------------------------------------------------------

    private static function barcodeCandidate(string $barcode): ?array
    {
        $cached = SourceLinks::findRecordBy('OPEN_FOOD_FACTS', $barcode);
        if ($cached && time() - strtotime($cached['updatedAt']) < self::BARCODE_CACHE_SECONDS) {
            return self::toCandidate($cached, 1, true, self::SAME_FOOD);
        }
        $product = OpenFoodFactsClient::fetchProduct($barcode);
        return $product ? self::storeOff($product, 1, true) : null;
    }

    /** An admin's pick is used even when it looks like another food; the check is shown to them. */
    private static function recordCandidate(int $recordId, array $product): array
    {
        $record = SourceLinks::findRecord($recordId);
        if (!$record) throw ApiError::notFound("Source record $recordId not found");
        $byBarcode = $record['source'] === 'OPEN_FOOD_FACTS' && preg_match('/^\d{8,14}$/D', $record['externalId']);
        return self::toCandidate($record, 1, $byBarcode, $byBarcode ? self::SAME_FOOD : Identity::check($product, self::recordIdentity($record)));
    }

    private static function storeOff(array $product, $confidence, bool $byBarcode, array $identity = self::SAME_FOOD): array
    {
        $mapped = OpenFoodFacts::map($product);
        $record = SourceLinks::upsertRecord([
            'source' => 'OPEN_FOOD_FACTS',
            'externalId' => $product['code'] ?? $mapped['name'] ?? 'unknown',
            'name' => $mapped['name'] ?? $product['code'] ?? 'Unnamed product',
            'brand' => $mapped['values']['brandName'],
            'dataType' => null,
            'payload' => $product,
            'values' => $mapped['values'],
        ]);
        return array_merge(self::toCandidate($record, $confidence, $byBarcode, $identity), ['imageUrl' => $mapped['imageUrl']]);
    }

    private static function storeUsda(array $food, $confidence, array $identity): array
    {
        $mapped = Usda::map($food);
        $record = SourceLinks::upsertRecord([
            'source' => 'USDA',
            'externalId' => $mapped['externalId'],
            'name' => $mapped['name'],
            'brand' => null,
            'dataType' => $mapped['dataType'],
            'payload' => $food,
            'values' => $mapped['values'],
        ]);
        return self::toCandidate($record, $confidence, false, $identity);
    }

    private static function storeRecipe(array $dish, $confidence, array $identity): array
    {
        $mapped = IndianDishes::map($dish);
        $record = SourceLinks::upsertRecord([
            'source' => IndianDishes::SOURCE,
            'externalId' => $mapped['externalId'],
            'name' => $dish['name'],
            'brand' => null,
            'dataType' => $mapped['dataType'],
            // The recipe itself, so the calculated values can be audited.
            'payload' => IndianDishes::payload($dish),
            'values' => $mapped['values'],
        ]);
        return self::toCandidate($record, $confidence, false, $identity);
    }

    private static function storeIfct(array $food, $confidence, array $identity): array
    {
        $mapped = Ifct::map($food);
        unset($food['matchName']);
        $record = SourceLinks::upsertRecord([
            'source' => Ifct::SOURCE,
            'externalId' => $mapped['externalId'],
            'name' => Ifct::displayName($food),
            'brand' => null,
            'dataType' => $mapped['dataType'],
            'payload' => $food,
            'values' => $mapped['values'],
        ]);
        return self::toCandidate($record, $confidence, false, $identity);
    }

    /**
     * FatSecret search returns names only: fetch full nutrition for the few
     * names that match best and are this food by name (each fetch is one API call).
     */
    private static function fatSecretFoods(array $product, array &$warnings): array
    {
        $name = $product['name'];
        try {
            $hits = array_map(function ($f) use ($name) {
                return ['f' => $f, 'score' => Matching::score($name, $f['food_name'], ($f['food_type'] ?? null) === 'Brand' ? ($f['brand_name'] ?? null) : null)];
            }, FatSecretClient::search(Matching::searchQuery($name)));
            $hits = Js::filter($hits, function ($h) use ($product) {
                // Brands are judged on their ingredients once fetched; names are enough to drop other foods.
                return $h['score'] >= Matching::MIN_SUGGEST_CONFIDENCE
                    && Identity::check(array_merge($product, ['form' => null]), ['name' => $h['f']['food_name']])['ok'];
            });
            $order = array_keys($hits);
            usort($order, function ($a, $b) use ($hits) { return ($hits[$b]['score'] <=> $hits[$a]['score']) ?: ($a <=> $b); });
            $foods = [];
            foreach (array_slice($order, 0, self::FATSECRET_DETAILS) as $i) {
                $food = FatSecretClient::get((string) $hits[$i]['f']['food_id']);
                if ($food) $foods[] = $food;
            }
            return $foods;
        } catch (\Throwable $e) {
            $warnings[] = $e->getMessage();
            return [];
        }
    }

    private static function storeFatSecret(array $food, $confidence, array $identity): array
    {
        $mapped = FatSecret::map($food);
        $record = SourceLinks::upsertRecord([
            'source' => 'FATSECRET',
            'externalId' => $mapped['externalId'],
            'name' => $mapped['name'],
            'brand' => $mapped['brand'],
            'dataType' => $mapped['dataType'],
            'payload' => $food,
            'values' => $mapped['values'],
        ]);
        return self::toCandidate($record, $confidence, false, $identity);
    }

    /**
     * Writes the values merged from every linked record to the product, with
     * the origin of each (all label fields are replaced).
     */
    private static function apply(int $productId, ?array $existing, string $userId, array $hint): array
    {
        $inputs = SourceLinks::inputs($productId);
        $merged = Merge::mergeSources($inputs, ['packaged' => self::ownLabelMicros($hint['form'], $hint['wholeFood'])]);
        if (!$merged) throw new \RuntimeException('No linked record has energy, protein, carbs and fat');

        // A name match is a similar food, not this product: its grading facts need a human check.
        $kindOf = function (array $from) use ($inputs) {
            $input = Js::find($inputs, function ($i) use ($from) { return $i['recordId'] === $from['recordId']; });
            return $input['kind'] ?? null;
        };
        $needsReview = false;
        foreach ($merged['provenance'] as $field => $from) {
            if ((isset(Merge::COMPARED_FIELDS[$field]) || $field === 'ingredients') && $kindOf($from) === 'NAME_MATCH') $needsReview = true;
        }

        // A loose raw food (vegetable, chicken, dal) is just itself: an
        // ingredient list from a similar packaged product does not belong to it.
        $ownLabel = isset($merged['provenance']['ingredients']) && $kindOf($merged['provenance']['ingredients']) === 'BARCODE';
        $rawFood = $hint['wholeFood'] && !$ownLabel;
        $ingredients = $rawFood ? null : $merged['values']['label']['ingredients'];
        $values = $merged['values'];
        $values['label']['ingredients'] = $ingredients;
        $derived = Derive::values($values, ['wholeFood' => $rawFood, 'form' => $hint['form'], 'foodCategory' => $hint['foodCategory']]);
        $v = $derived['values'];
        $provenance = array_merge($merged['provenance'], self::calculatedProvenance($derived['calculated']));

        $profile = Profiles::upsert($productId, array_merge([
            'basisGrams' => 100,
            'calories' => $v['calories'],
            'protein' => $v['protein'],
            'carbs' => $v['carbs'],
            'fat' => $v['fat'],
            'fiber' => $v['fiber'],
            'sugar' => $v['sugar'],
            'servingGrams' => $v['servingGrams'] ?? ($existing['servingGrams'] ?? null),
            'saturatedFat' => $v['label']['saturatedFat'],
            'transFat' => $v['label']['transFat'],
            'addedSugar' => $v['label']['addedSugar'],
            'sodium' => $v['label']['sodium'],
            'cholesterol' => $v['label']['cholesterol'],
            'micronutrients' => $v['label']['micronutrients'],
            'ingredients' => $ingredients,
            'allergens' => $rawFood ? [] : Js::unique(array_merge($v['label']['allergens'], Additives::detectAllergens($ingredients))),
            'additives' => $rawFood ? [] : Js::sortStrings(Js::unique(array_merge($v['label']['additives'], Additives::extract($ingredients)))),
            'novaGroup' => $rawFood ? 1 : $v['label']['novaGroup'],
            'nutriScoreDeclared' => $v['label']['nutriScoreDeclared'],
            // The store knows a juice is a drink even when the source does not say so.
            'isBeverage' => $hint['isBeverage'] || !empty($v['label']['isBeverage']),
            'proteinSource' => $v['label']['proteinSource'] ?? ($existing['proteinSource'] ?? null),
            // An admin's choice, then what the store category says, then the source.
            'foodCategory' => self::keptCategory($existing['foodCategory'] ?? null, $hint)
                ?? ($merged['core']['source'] === IndianDishes::SOURCE ? $v['label']['foodCategory'] : null)
                ?? $hint['foodCategory'] ?? $v['label']['foodCategory'] ?? null,
            // Loose, freshly prepared or packaged: an admin's choice, else the store category.
            'productForm' => ($existing['productForm'] ?? null) ?: ($v['barcode'] ?? null ? 'PACKAGED' : $hint['form']),
            // Merged only from barcode matches: a similar product's barcode or brand is never taken over.
            'barcode' => $v['barcode'] ?? ($existing['barcode'] ?? null),
            'brandName' => $v['brandName'] ?? ($existing['brandName'] ?? null),
            'source' => $merged['core']['source'],
            'isVerified' => false,
            'verifiedAt' => null,
            'sourceRecordId' => $merged['core']['recordId'],
            'matchConfidence' => $merged['core']['confidence'] ?? null,
            'provenance' => $provenance,
            'needsReview' => $needsReview,
            'updatedBy' => $userId,
        ], Profiles::CLEARED_REVIEW));
        Catalog::invalidate();

        ScoreHistory::record($profile, 'AUTO_FILL', $userId);
        Combos::recalculateContaining($productId, $userId);
        $sources = Js::unique(array_map(function ($p) { return $p['source']; }, array_values($merged['provenance'])));
        return ['core' => $merged['core'], 'sources' => $sources];
    }

    private static function toCandidate(array $record, $confidence, bool $byBarcode, array $identity): array
    {
        $values = $record['values'];
        $missing = [];
        if ($values['sugar'] === null) $missing[] = 'sugar';
        if ($values['label']['saturatedFat'] === null) $missing[] = 'saturatedFat';
        if ($values['label']['sodium'] === null) $missing[] = 'sodium';
        if ($record['source'] === 'USDA') $url = "https://fdc.nal.usda.gov/food-details/{$record['externalId']}/nutrients";
        elseif ($record['source'] === 'FATSECRET') $url = $record['payload']['food_url'] ?? null;
        elseif ($record['source'] === Ifct::SOURCE || $record['source'] === IndianDishes::SOURCE) $url = null;
        else $url = "https://world.openfoodfacts.org/product/{$record['externalId']}";
        return [
            '_ref' => ++self::$refs,
            'recordId' => $record['id'],
            'source' => $record['source'],
            'externalId' => $record['externalId'],
            'name' => $record['name'],
            'brand' => $record['brand'],
            'dataType' => $record['dataType'],
            'url' => $url,
            'imageUrl' => null,
            'confidence' => Js::round($confidence * 100) / 100,
            'byBarcode' => $byBarcode,
            'values' => $values,
            'missing' => $missing,
            'identity' => $identity,
        ];
    }

    /** Open Food Facts lists packaged products; FatSecret both brands and generic foods. */
    private static function identityOf(array $hit): array
    {
        $label = $hit['mapped']['values']['label'];
        return [
            'name' => $hit['mapped']['name'] ?? '',
            'brand' => in_array($hit['kind'], ['usda', 'ifct', 'recipe'], true) ? null : $hit['mapped']['values']['brandName'],
            'branded' => $hit['kind'] === 'off' || ($hit['kind'] === 'fatsecret' && ($hit['raw']['food_type'] ?? null) === 'Brand'),
            'ingredients' => $label['ingredients'],
            'additives' => $label['additives'],
            'novaGroup' => $label['novaGroup'],
        ];
    }

    private static function recordIdentity(array $record): array
    {
        $label = $record['values']['label'] ?? [];
        return [
            'name' => $record['name'],
            'brand' => $record['brand'],
            'branded' => $record['source'] === 'OPEN_FOOD_FACTS' || ($record['source'] === 'FATSECRET' && $record['dataType'] === 'Brand'),
            'ingredients' => $label['ingredients'] ?? null,
            'additives' => $label['additives'] ?? [],
            'novaGroup' => $label['novaGroup'] ?? null,
        ];
    }

    /**
     * An admin's or earlier category is kept, except the BEVERAGE every juice
     * was filed under before fruit and vegetable juices had their own rule.
     */
    private static function keptCategory(?string $existing, array $hint): ?string
    {
        $juice = $hint['isBeverage'] && ($hint['foodCategory'] === 'FRUIT' || $hint['foodCategory'] === 'VEGETABLE');
        return $juice && $existing === 'BEVERAGE' ? null : $existing;
    }

    /** "USDA: no entry -> Open Food Facts: "X" is sweetened -> FatSecret: Beetroot juice" */
    public static function describeSteps(array $steps): string
    {
        $shown = Js::filter($steps, function ($s) { return $s['outcome'] !== 'SKIPPED'; });
        return implode(' -> ', array_map(function ($s) {
            return self::STEP_NAMES[$s['source']] . ': ' . ($s['outcome'] === 'MATCHED' ? "matched {$s['detail']}" : $s['detail']);
        }, $shown));
    }

    /**
     * Source preferences between equally named candidates: dishes and generic
     * foods trust the USDA reference tables over one shop's ready meal; Open
     * Food Facts products sold in India beat foreign packs. FatSecret brands
     * are mostly foreign packs too; its generic foods are averages, like USDA's.
     */
    public static function sourceBonus(string $kind, ?array $countries, bool $isDish, bool $branded = false, bool $isFresh = false, bool $packaged = false): float
    {
        // IFCT measured the Indian raw food itself: best for loose food, never a
        // restaurant's dish, and only a suggestion for a packaged product (its label wins).
        // A standard recipe is the dish itself; a pack has its own label.
        if ($kind === 'recipe') return $packaged ? -0.2 : ($isDish ? 0.08 : 0.03);
        if ($kind === 'ifct') return $isDish ? -0.2 : ($packaged ? -0.15 : ($isFresh ? 0.08 : 0.04));
        if ($kind === 'usda') return $isDish || $isFresh ? 0.05 : 0;
        if ($kind === 'fatsecret') return $branded ? -0.1 : ($isFresh ? 0.02 : 0);
        $indian = in_array('en:india', $countries ?? [], true);
        // Even with an exact name, a foreign ready meal must never be saved as a
        // restaurant's dish: suggest it at most. A loose raw food is not the
        // packaged product of the same name.
        return ($indian ? 0.03 : -0.2) + ($isDish ? -0.05 : 0) + ($isFresh ? -0.1 : 0);
    }

    private static function hasMacros(array $v): bool
    {
        return $v['calories'] !== null && $v['protein'] !== null && $v['carbs'] !== null && $v['fat'] !== null;
    }

    /**
     * A packaged product's vitamins and minerals come only from its own label;
     * a loose or freshly made food's may come from any entry for the same food.
     * Unknown form: treated as packaged unless the store sells it whole.
     */
    public static function ownLabelMicros(?string $form, bool $wholeFood): bool
    {
        return $form === 'PACKAGED' || (!$form && !$wholeFood);
    }

    public static function fillableGaps(array $v, bool $ownLabelOnly): array
    {
        $flat = Merge::flatten($v);
        return Js::filter(Merge::mergedFields(), function ($f) use ($flat, $ownLabelOnly) {
            return !in_array($f, self::NOT_GAPS, true) && $flat[$f] === null && !($ownLabelOnly && Js::startsWith($f, 'micronutrients.'));
        });
    }

    private static function asInput(array $c): array
    {
        return [
            'source' => $c['source'],
            'recordId' => $c['recordId'],
            'kind' => $c['byBarcode'] ? 'BARCODE' : 'NAME_MATCH',
            'confidence' => $c['confidence'],
            'values' => $c['values'],
        ];
    }

    /** The match with gaps filled from the other entries; the match stays the main source. */
    private static function completeFrom(array $best, array $fillers, bool $ownLabelOnly): array
    {
        // Ranked first so it supplies energy and macros even when a filler's database ranks higher.
        $merged = Merge::mergeSources(
            array_merge([array_merge(self::asInput($best), ['source' => 'LAB_TESTED'])], array_map([self::class, 'asInput'], $fillers)),
            ['packaged' => $ownLabelOnly]
        );
        if (!$merged) throw new \RuntimeException('A match always has the macros');
        $provenance = [];
        foreach ($merged['provenance'] as $f => $p) {
            $provenance[$f] = $p['recordId'] === $best['recordId'] ? ['source' => $best['source'], 'recordId' => $best['recordId']] : $p;
        }
        return ['values' => $merged['values'], 'provenance' => $provenance];
    }

    /** The match's values with every gap filled that can be: from other entries for this food, or calculated. */
    public static function completeValues(array $best, array $fillers, array $hint): array
    {
        $ownLabelOnly = self::ownLabelMicros($hint['form'], $hint['wholeFood']);
        $merged = self::completeFrom($best, $fillers, $ownLabelOnly);
        // A loose raw food has no ingredient list of its own (as in apply).
        $rawFood = $hint['wholeFood'] && !$best['byBarcode'];
        $values = $merged['values'];
        if ($rawFood) {
            $values['label'] = array_merge($values['label'], ['ingredients' => null, 'allergens' => [], 'additives' => []]);
        }
        $derived = Derive::values($values, ['wholeFood' => $rawFood, 'form' => $hint['form'], 'foodCategory' => $hint['foodCategory']]);
        $provenance = array_merge($merged['provenance'], self::calculatedProvenance($derived['calculated']));
        $fills = [];
        foreach ($fillers as $candidate) {
            $fields = [];
            foreach ($provenance as $f => $p) if ($p['recordId'] === $candidate['recordId']) $fields[] = (string) $f;
            if ($fields) $fills[] = ['candidate' => $candidate, 'fields' => $fields];
        }
        return [
            'values' => $derived['values'],
            'provenance' => $provenance,
            'calculated' => $derived['calculated'],
            'fills' => $fills,
            'missing' => self::fillableGaps($derived['values'], $ownLabelOnly),
        ];
    }

    private static function calculatedProvenance(array $calculated): array
    {
        $out = [];
        foreach (array_keys($calculated) as $f) $out[$f] = ['source' => 'CALCULATED', 'recordId' => null];
        return $out;
    }

    /** "micronutrients.iron" -> "iron", "saturatedFat" -> "saturated fat" */
    private static function fieldName(string $field): string
    {
        $code = str_replace('micronutrients.', '', $field);
        if (isset(Merge::COMPARED_FIELDS[$code])) return strtolower(Merge::COMPARED_FIELDS[$code]['name']);
        return strtolower(preg_replace('/([A-Z])/', ' $1', $code));
    }
}
