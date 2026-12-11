<?php

namespace App\Libraries\Nutrition;

use App\Libraries\Nutrition\Engine\Js;
use App\Libraries\Nutrition\Sources\LabelValues;
use App\Libraries\Nutrition\Sources\Merge;

/**
 * Which external records describe a product, the values merged from them
 * and where they disagree (Sources/Merge.php).
 */
class SourceLinks
{
    private const KIND_STRENGTH = ['NAME_MATCH' => 0, 'ADMIN_PICK' => 1, 'BARCODE' => 2];

    public static function record(?array $r): ?array
    {
        if (!$r) return null;
        return [
            'id' => (int) $r['id'],
            'source' => $r['source'],
            'externalId' => $r['external_id'],
            'name' => $r['name'],
            'brand' => $r['brand'],
            'dataType' => $r['data_type'],
            'payload' => Db::decode($r['payload']),
            'values' => LabelValues::normalize(Db::decode($r['label_values'])),
            'fetchedAt' => Db::iso($r['fetched_at']),
            'updatedAt' => Db::iso($r['updated_at']),
        ];
    }

    public static function findRecord(int $id): ?array
    {
        return self::record(Db::row('SELECT * FROM nutrition_source_record WHERE id = ?', [$id]));
    }

    public static function findRecordBy(string $source, string $externalId): ?array
    {
        return self::record(Db::row('SELECT * FROM nutrition_source_record WHERE source = ? AND external_id = ?', [$source, $externalId]));
    }

    public static function records(array $ids): array
    {
        if (!$ids) return [];
        return array_map([self::class, 'record'], Db::rows('SELECT * FROM nutrition_source_record WHERE id IN ' . Db::in($ids), array_values($ids)));
    }

    /** Insert or update by (source, externalId). */
    public static function upsertRecord(array $data): array
    {
        $now = Db::now();
        $row = [
            'name' => mb_substr($data['name'], 0, 500),
            'brand' => $data['brand'] === null ? null : mb_substr($data['brand'], 0, 255),
            'data_type' => $data['dataType'],
            'payload' => Db::json($data['payload']),
            'label_values' => Db::json(LabelValues::toJson($data['values'])),
            'updated_at' => $now,
        ];
        $existing = Db::row('SELECT id FROM nutrition_source_record WHERE source = ? AND external_id = ?', [$data['source'], $data['externalId']]);
        if ($existing) {
            Db::conn()->table('nutrition_source_record')->where('id', $existing['id'])->update($row);
            return self::findRecord((int) $existing['id']);
        }
        $id = Db::insert('nutrition_source_record', $row + [
            'source' => $data['source'],
            'external_id' => mb_substr($data['externalId'], 0, 191),
            'fetched_at' => $now,
        ]);
        return self::findRecord($id);
    }

    private static function links(?int $productId = null): array
    {
        $sql = 'SELECT l.id AS link_id, l.product_id, l.source_record_id, l.kind, l.confidence, l.linked_by, l.created_at AS linked_at, r.*
            FROM nutrition_source_link l JOIN nutrition_source_record r ON r.id = l.source_record_id';
        $rows = $productId === null ? Db::rows($sql) : Db::rows("$sql WHERE l.product_id = ? ORDER BY l.id", [$productId]);
        return array_map(function ($r) {
            return [
                'id' => (int) $r['link_id'],
                'productId' => (int) $r['product_id'],
                'sourceRecordId' => (int) $r['source_record_id'],
                'kind' => $r['kind'],
                'confidence' => (float) $r['confidence'],
                'linkedBy' => $r['linked_by'],
                'createdAt' => Db::iso($r['linked_at']),
                'sourceRecord' => self::record($r),
            ];
        }, $rows);
    }

    public static function productLinks(int $productId): array
    {
        return self::links($productId);
    }

    /** Adds links; an existing link only ever gets stronger (name match -> admin pick -> barcode). */
    public static function link(int $productId, array $links, string $userId): void
    {
        $existing = Db::rows('SELECT * FROM nutrition_source_link WHERE product_id = ?', [$productId]);
        foreach ($links as $l) {
            $found = Js::find($existing, function ($e) use ($l) { return (int) $e['source_record_id'] === $l['recordId']; });
            if (!$found) {
                Db::insert('nutrition_source_link', [
                    'product_id' => $productId,
                    'source_record_id' => $l['recordId'],
                    'kind' => $l['kind'],
                    'confidence' => $l['confidence'],
                    'linked_by' => $userId,
                    'created_at' => Db::now(),
                ]);
                $existing[] = ['source_record_id' => $l['recordId'], 'kind' => $l['kind'], 'confidence' => $l['confidence'], 'id' => null];
            } elseif ($found['id'] !== null && self::KIND_STRENGTH[$l['kind']] > self::KIND_STRENGTH[$found['kind']]) {
                Db::exec(
                    'UPDATE nutrition_source_link SET kind = ?, confidence = ?, linked_by = ? WHERE id = ?',
                    [$l['kind'], max((float) $found['confidence'], $l['confidence']), $userId, $found['id']]
                );
            }
        }
    }

    public static function unlink(int $productId, int $recordId): void
    {
        $count = Db::exec('DELETE FROM nutrition_source_link WHERE product_id = ? AND source_record_id = ?', [$productId, $recordId]);
        if (!$count) throw ApiError::notFound("Record $recordId is not linked to product $productId");
    }

    public static function toInput(array $link): array
    {
        return [
            'source' => $link['sourceRecord']['source'],
            'recordId' => $link['sourceRecordId'],
            'kind' => $link['kind'],
            'confidence' => $link['confidence'],
            'values' => $link['sourceRecord']['values'],
        ];
    }

    public static function inputs(int $productId): array
    {
        return array_map([self::class, 'toInput'], self::links($productId));
    }

    /**
     * Everything the admin "Sources" panel shows: linked records best first,
     * the product's value per field with its origin, and the conflicts.
     */
    public static function comparison(int $productId): array
    {
        $profile = Profiles::find($productId);
        $links = self::links($productId);
        $inputs = array_map([self::class, 'toInput'], $links);
        $order = array_keys($links);
        usort($order, function ($a, $b) use ($inputs) {
            return (Merge::sourceRank($inputs[$a]) - Merge::sourceRank($inputs[$b])) ?: ($a <=> $b);
        });
        $sorted = array_map(function ($i) use ($links) { return $links[$i]; }, $order);

        $current = $profile ? Merge::flatten(self::profileLabelValues($profile)) : null;
        $provenance = $profile ? self::provenanceOf($profile) : [];
        $conflicts = $current ? Merge::findConflicts($current, $provenance, $inputs) : [];

        $fields = [];
        foreach (Merge::COMPARED_FIELDS as $field => $info) {
            $bySource = [];
            foreach ($sorted as $l) $bySource[(string) $l['sourceRecordId']] = Merge::flatten($l['sourceRecord']['values'])[$field];
            $fields[] = [
                'field' => $field,
                'name' => $info['name'],
                'unit' => $info['unit'],
                'value' => $current[$field] ?? null,
                'from' => $provenance[$field] ?? null,
                'bySource' => $bySource,
                'conflict' => Js::some($conflicts, function ($c) use ($field) { return $c['field'] === $field; }),
            ];
        }

        return [
            'sources' => array_map(function ($l) {
                return [
                    'recordId' => $l['sourceRecordId'],
                    'source' => $l['sourceRecord']['source'],
                    'kind' => $l['kind'],
                    'confidence' => $l['confidence'],
                    'name' => $l['sourceRecord']['name'],
                    'brand' => $l['sourceRecord']['brand'],
                    'externalId' => $l['sourceRecord']['externalId'],
                    'linkedAt' => $l['createdAt'],
                    'fetchedAt' => $l['sourceRecord']['fetchedAt'],
                ];
            }, $sorted),
            'fields' => $fields,
            'provenance' => $provenance,
            'conflicts' => $conflicts,
        ];
    }

    /** Conflicts for every product with linked records (worklist), keyed by product id. */
    public static function allConflicts(): array
    {
        $byProduct = [];
        foreach (self::links() as $l) $byProduct[$l['productId']][] = self::toInput($l);
        $result = [];
        foreach (Profiles::all(array_keys($byProduct)) as $p) {
            $conflicts = Merge::findConflicts(Merge::flatten(self::profileLabelValues($p)), self::provenanceOf($p), $byProduct[$p['productId']] ?? []);
            if ($conflicts) $result[$p['productId']] = $conflicts;
        }
        return $result;
    }

    /** Field origins; profiles saved before provenance was tracked have one source for everything. */
    public static function provenanceOf(array $profile): array
    {
        if (!empty($profile['provenance'])) return $profile['provenance'];
        $from = ['source' => $profile['source'], 'recordId' => $profile['sourceRecordId']];
        return Merge::wholeProvenance(Merge::flatten(self::profileLabelValues($profile)), $from);
    }

    /** Distinct sources behind a product's values, most used first. */
    public static function sourcesOf(array $profile): array
    {
        $counts = [];
        foreach (self::provenanceOf($profile) as $p) $counts[$p['source']] = ($counts[$p['source']] ?? 0) + 1;
        $order = array_keys($counts);
        $position = array_flip($order);
        usort($order, function ($a, $b) use ($counts, $position) {
            return ($counts[$b] - $counts[$a]) ?: ($position[$a] - $position[$b]);
        });
        return array_map('strval', $order);
    }

    /** A stored profile as per-100 g label values, comparable with source records. */
    public static function profileLabelValues(array $p): array
    {
        $factor = 100 / $p['basisGrams'];
        $scale = function ($v) use ($factor) {
            return $v === null ? null : Js::round($v * $factor * 100) / 100;
        };
        $micros = [];
        foreach ($p['micronutrients'] ?? [] as $c => $v) $micros[$c] = $scale($v);
        return [
            'basisGrams' => 100,
            'calories' => $scale($p['calories']),
            'protein' => $scale($p['protein']),
            'carbs' => $scale($p['carbs']),
            'fat' => $scale($p['fat']),
            'fiber' => $scale($p['fiber']),
            'sugar' => $scale($p['sugar']),
            'servingGrams' => $p['servingGrams'],
            'label' => [
                'saturatedFat' => $scale($p['saturatedFat']),
                'transFat' => $scale($p['transFat']),
                'addedSugar' => $scale($p['addedSugar']),
                'sodium' => $scale($p['sodium']),
                'cholesterol' => $scale($p['cholesterol']),
                'micronutrients' => $micros,
                'ingredients' => $p['ingredients'],
                'allergens' => $p['allergens'],
                'additives' => $p['additives'],
                'novaGroup' => $p['novaGroup'],
                'nutriScoreDeclared' => $p['nutriScoreDeclared'],
                'isBeverage' => $p['isBeverage'],
                'proteinSource' => $p['proteinSource'],
                'foodCategory' => $p['foodCategory'],
            ],
            'brandName' => $p['brandName'],
            'barcode' => $p['barcode'],
        ];
    }
}
