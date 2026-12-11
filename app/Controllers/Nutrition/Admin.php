<?php

namespace App\Controllers\Nutrition;

use App\Libraries\Nutrition\ApiError;
use App\Libraries\Nutrition\Auth;
use App\Libraries\Nutrition\Clients\AiNutrition;
use App\Libraries\Nutrition\Clients\OpenFoodFactsClient;
use App\Libraries\Nutrition\Db;
use App\Libraries\Nutrition\Dto;
use App\Libraries\Nutrition\Engine\Rules;
use App\Libraries\Nutrition\Enrichment;
use App\Libraries\Nutrition\Input;
use App\Libraries\Nutrition\Intelligence;
use App\Libraries\Nutrition\NutritionService;
use App\Libraries\Nutrition\Shop;
use App\Libraries\Nutrition\SourceLinks;
use App\Libraries\Nutrition\Storefront;
use App\Libraries\Nutrition\Worklist;

/** Admin: worklist, external lookups and auto-fill, sources, intelligence dashboard. */
class Admin extends NutritionController
{
    /** GET nutrition/admin/worklist — products whose nutrition needs work, most widely stocked first. */
    public function worklist()
    {
        return $this->handle(function () {
            $this->requireAll(Auth::PRODUCT_UPDATE);
            return Worklist::worklist(Dto::worklist($this->query()));
        });
    }

    /** GET nutrition/admin/lookup/barcode/:barcode — label values from Open Food Facts (not saved). */
    public function lookupBarcode($barcode)
    {
        return $this->handle(function () use ($barcode) {
            $this->requireAll(Auth::PRODUCT_UPDATE);
            return OpenFoodFactsClient::lookup((string) $barcode);
        });
    }

    /** POST nutrition/admin/lookup — best matches in the food databases for a barcode or name (saves nothing). */
    public function lookup()
    {
        return $this->handle(function () {
            $this->requireAll(Auth::PRODUCT_UPDATE);
            return Enrichment::lookupForProduct(Dto::lookup($this->body()));
        });
    }

    /** POST nutrition/admin/estimate-from-ingredients — a mixed product added up from its ingredients. */
    public function estimate()
    {
        return $this->handle(function () {
            $this->requireAll(Auth::PRODUCT_UPDATE);
            return Enrichment::estimateFromIngredients(Dto::estimateRecipe($this->body()));
        });
    }

    /** POST nutrition/admin/ai-assess: AI values for the Indian food + NIN / WHO / FSSAI verdict. Saves nothing. */
    public function aiAssess()
    {
        return $this->handle(function () {
            $this->requireAll(Auth::PRODUCT_UPDATE);
            return AiNutrition::assess(Dto::aiAssess($this->body()));
        });
    }

    /** POST nutrition/admin/products/:id/auto-fill — fill from external databases and save. */
    public function autoFill($productId)
    {
        return $this->handle(function () use ($productId) {
            $user = $this->requireAll(Auth::PRODUCT_UPDATE);
            $dto = Dto::autoFill($this->body());
            return Enrichment::autoFill((int) $productId, [
                'barcode' => $dto['barcode'],
                'sourceRecordId' => $dto['sourceRecordId'],
                'force' => $dto['force'],
                'userId' => $user['sub'],
            ]);
        });
    }

    /**
     * GET nutrition/admin/auto-fill/batch — progress of the catalog auto-fill.
     * Each call also works on the batch for a few seconds, so polling the
     * progress keeps it moving (or run `php spark nutrition:autofill` from cron).
     */
    public function batchProgress()
    {
        return $this->handle(function () {
            $this->requireAll(Auth::PRODUCT_UPDATE);
            return Enrichment::batchProgress((int) config('Nutrition')->batchSecondsPerRequest);
        });
    }

    /** POST nutrition/admin/auto-fill/batch — start filling products that need work. */
    public function startBatch()
    {
        return $this->handle(function () {
            $this->requireAll(Auth::PRODUCT_UPDATE);
            return Enrichment::startBatch(Dto::startBatch($this->body()));
        });
    }

    /** POST nutrition/admin/auto-fill/batch/cancel */
    public function cancelBatch()
    {
        return $this->handle(function () {
            $this->requireAll(Auth::PRODUCT_UPDATE);
            return Enrichment::cancelBatch();
        });
    }

    /** GET nutrition/admin/products/:id — raw stored values for the edit form. */
    public function product($productId)
    {
        return $this->handle(function () use ($productId) {
            $this->requireAny(Auth::PRODUCT_UPDATE, Auth::NUTRITION_REVIEW);
            return NutritionService::adminProduct((int) $productId);
        });
    }

    /** GET nutrition/admin/products/:id/sources — linked records, value origins and conflicts. */
    public function sources($productId)
    {
        return $this->handle(function () use ($productId) {
            $this->requireAny(Auth::PRODUCT_UPDATE, Auth::NUTRITION_REVIEW);
            return SourceLinks::comparison((int) $productId);
        });
    }

    /** DELETE nutrition/admin/products/:id/sources/:recordId — stop using a record; values are merged again. */
    public function unlinkSource($productId, $recordId)
    {
        return $this->handle(function () use ($productId, $recordId) {
            $user = $this->requireAll(Auth::PRODUCT_UPDATE);
            SourceLinks::unlink((int) $productId, (int) $recordId);
            Enrichment::remerge((int) $productId, $user['sub']);
            return SourceLinks::comparison((int) $productId);
        }, self::RECORD_DELETED_SUCCESS);
    }

    /** GET nutrition/admin/intelligence/summary */
    public function summary()
    {
        return $this->handle(function () {
            $this->requireAny(Auth::PRODUCT_UPDATE, Auth::NUTRITION_REVIEW);
            return Intelligence::summary();
        });
    }

    /** POST nutrition/admin/intelligence/rescore — record every score under the current algorithm version. */
    public function rescore()
    {
        return $this->handle(function () {
            $user = $this->requireAll(Auth::PRODUCT_UPDATE);
            return Intelligence::rescore($user['sub']);
        });
    }

    /** GET nutrition/admin/intelligence/compare — live vs next algorithm version, nothing saved. */
    public function compare()
    {
        return $this->handle(function () {
            $this->requireAny(Auth::PRODUCT_UPDATE, Auth::NUTRITION_REVIEW);
            return Intelligence::compareVersions();
        });
    }

    /** GET nutrition/admin/rules — every scoring rule and reference, read-only. */
    public function rules()
    {
        return $this->handle(function () {
            $this->requireAny(Auth::PRODUCT_UPDATE, Auth::NUTRITION_REVIEW);
            return Rules::scoring();
        });
    }

    /** GET nutrition/admin/data-quality — products with suspicious nutrition data. */
    public function dataQuality()
    {
        return $this->handle(function () {
            $this->requireAll(Auth::PRODUCT_UPDATE);
            return NutritionService::dataQuality(Dto::dataQuality($this->query()));
        });
    }

    /** GET nutrition/admin/products/:id/shop-details — local name, quality tags, attributes, badge. */
    public function shopDetails($productId)
    {
        return $this->handle(function () use ($productId) {
            $this->requireAll(Auth::PRODUCT_UPDATE);
            return $this->readShopDetails((int) $productId);
        });
    }

    /** PUT nutrition/admin/products/:id/shop-details */
    public function saveShopDetails($productId)
    {
        return $this->handle(function () use ($productId) {
            $this->requireAll(Auth::PRODUCT_UPDATE);
            $id = (int) $productId;
            if (!Shop::findProduct($id)) throw ApiError::notFound("Product $id not found");
            $in = new Input($this->body());
            $tags = $in->list('qualityTags', ['max' => 10, 'each' => function ($t) { return is_string($t) && mb_strlen($t) <= 40 ? null : 'each value must be a string of at most 40 characters'; }]);
            $attributes = $in->list('attributes', ['unique' => true, 'each' => function ($a) {
                return in_array($a, Storefront::ATTRIBUTES, true) ? null : 'each value must be one of: ' . implode(', ', Storefront::ATTRIBUTES);
            }]);
            $row = [
                'local_name' => $in->string('localName', ['max' => 255]),
                'badge' => $in->string('badge', ['max' => 60]),
                'quality_tags' => Db::json($tags ?? []),
                'attributes' => Db::json($attributes ?? []),
                'updated_at' => Db::now(),
            ];
            $in->done();
            if (Db::row('SELECT product_id FROM nutrition_product_shop WHERE product_id = ?', [$id])) {
                Db::conn()->table('nutrition_product_shop')->where('product_id', $id)->update($row);
            } else {
                Db::insert('nutrition_product_shop', $row + ['product_id' => $id]);
            }
            return $this->readShopDetails($id);
        }, self::RECORD_CREATED_UPDATED_SUCCESS);
    }

    private function readShopDetails(int $id): array
    {
        $r = Db::row('SELECT * FROM nutrition_product_shop WHERE product_id = ?', [$id]);
        return [
            'productId' => $id,
            'localName' => $r['local_name'] ?? null,
            'qualityTags' => Db::decode($r['quality_tags'] ?? null) ?? [],
            'attributes' => Db::decode($r['attributes'] ?? null) ?? [],
            'badge' => $r['badge'] ?? null,
        ];
    }
}
