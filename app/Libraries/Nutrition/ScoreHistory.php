<?php

namespace App\Libraries\Nutrition;

use App\Libraries\Nutrition\Engine\HealthScore;
use App\Libraries\Nutrition\Engine\ScoreChange;

/**
 * A score history row: the score with everything needed to explain or
 * recompute it later (engine input, field provenance, breakdown).
 */
class ScoreHistory
{
    /** The row to save and the health report it came from. reason: EDIT / AUTO_FILL / RESCORE / COMBO. */
    public static function entry(array $profile, string $reason, ?string $updatedBy): array
    {
        $inputs = Catalog::healthInput($profile);
        $health = HealthScore::report($inputs);
        $row = [
            'product_id' => $profile['productId'],
            'score_version' => HealthScore::SCORE_VERSION,
            'score' => $health['breakdown']['score'],
            'grade' => $health['grade'],
            'nutri_score' => $health['nutriScore']['grade'] ?? null,
            'nova_group' => $health['nova']['group'] ?? null,
            'updated_by' => $updatedBy,
            'reason' => $reason,
            'confidence' => $health['confidence']['level'],
            'data_completeness' => $health['dataCompleteness'],
            'food_category' => $health['foodCategory']['code'] ?? null,
            'inputs' => Db::json(array_merge($inputs, ['fieldProvenance' => SourceLinks::provenanceOf($profile) ?: new \stdClass()])),
            'breakdown' => Db::json($health['breakdown']),
            'created_at' => Db::now(),
        ];
        return ['row' => $row, 'health' => $health];
    }

    public static function record(array $profile, string $reason, ?string $updatedBy): array
    {
        $entry = self::entry($profile, $reason, $updatedBy);
        Db::insert('nutrition_score_history', $entry['row']);
        return $entry['health'];
    }

    public static function fromRow(array $r, bool $withInputs = false): array
    {
        $out = [
            'id' => (int) $r['id'],
            'productId' => (int) $r['product_id'],
            'scoreVersion' => $r['score_version'],
            'score' => (int) $r['score'],
            'grade' => $r['grade'],
            'nutriScore' => $r['nutri_score'],
            'novaGroup' => Db::int($r['nova_group']),
            'updatedBy' => $r['updated_by'],
            'reason' => $r['reason'],
            'confidence' => $r['confidence'],
            'dataCompleteness' => Db::int($r['data_completeness']),
            'foodCategory' => $r['food_category'],
            'breakdown' => Db::decode($r['breakdown']),
            'createdAt' => Db::iso($r['created_at']),
        ];
        if ($withInputs) $out['inputs'] = Db::decode($r['inputs']);
        return $out;
    }

    /** History newest first, each entry with why it differs from the one before. */
    public static function withChanges(array $newestFirst): array
    {
        $out = [];
        foreach ($newestFirst as $i => $entry) {
            $previous = $newestFirst[$i + 1] ?? null;
            $entry['change'] = $previous ? ScoreChange::explain($previous, $entry) : null;
            $out[] = $entry;
        }
        return $out;
    }

    /** Latest history row per product, keyed by product id. */
    public static function latest(): array
    {
        $rows = Db::rows(
            'SELECT h.product_id, h.score_version, h.score, h.grade FROM nutrition_score_history h
             JOIN (SELECT product_id, MAX(id) AS id FROM nutrition_score_history GROUP BY product_id) last ON last.id = h.id'
        );
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['product_id']] = ['scoreVersion' => $r['score_version'], 'score' => (int) $r['score'], 'grade' => $r['grade']];
        }
        return $out;
    }
}
