<?php

namespace App\Libraries\Nutrition;

use App\Libraries\Nutrition\Engine\Additives;
use App\Libraries\Nutrition\Engine\Diet;
use App\Libraries\Nutrition\Engine\FoodCategory;
use App\Libraries\Nutrition\Engine\HealthScore;
use App\Libraries\Nutrition\Engine\Js;
use App\Libraries\Nutrition\Engine\Micronutrients;
use App\Libraries\Nutrition\Engine\NutriScore;
use App\Libraries\Nutrition\Engine\NutritionEngine;
use App\Libraries\Nutrition\Engine\ProteinCalculator;
use App\Libraries\Nutrition\Engine\Recommend;
use App\Libraries\Nutrition\Engine\StoreCategory;
use App\Libraries\Nutrition\Engine\Targets;

/**
 * Request bodies and query strings, validated as the NestJS DTOs were.
 * Each reader returns the cleaned values or throws a 400 listing every problem.
 */
class Dto
{
    public const SOURCES = [
        'LEGACY_IMPORT', 'MANUAL', 'LAB_TESTED', 'PRODUCT_LABEL', 'OPEN_FOOD_FACTS', 'USDA', 'ICMR_NIN', 'INDIAN_RECIPE', 'FATSECRET', 'COMBO_CONTENTS',
    ];
    /** COMBO_CONTENTS is set only by the combo calculation. */
    public const ADMIN_SOURCES = ['MANUAL', 'LAB_TESTED', 'PRODUCT_LABEL', 'OPEN_FOOD_FACTS', 'USDA', 'ICMR_NIN', 'INDIAN_RECIPE', 'FATSECRET'];
    public const FOOD_SORTS = ['protein_score', 'eatprotein_score', 'protein', 'protein_density', 'calories_asc', 'calories_desc'];
    public const GOALS = ['WEIGHT_LOSS', 'MAINTENANCE', 'MUSCLE_GAIN'];
    /** Goals a family member can have: the calorie goals plus the two display-only ones. */
    public const MEMBER_GOALS = ['WEIGHT_LOSS', 'MAINTENANCE', 'MUSCLE_GAIN', 'HEALTHY_GROWTH', 'MANAGE_HEALTH'];
    public const WORKLIST_STATUSES = ['NO_DATA', 'SUSPECT', 'CONFLICT', 'UNRATED', 'REVIEW', 'RATED'];
    public const WORKLIST_FORMS = ['PACKAGED', 'LOOSE_OR_FRESH', 'LOOSE', 'FRESH_PREPARED', 'UNKNOWN'];
    public const BARCODE = '/^\d{8,14}$/D';

    /** Per 100 g; sodium and cholesterol in mg. */
    private const LABEL_LIMITS_PER_100G = ['saturatedFat' => 100, 'transFat' => 100, 'addedSugar' => 100, 'sodium' => 40000, 'cholesterol' => 5000];

    private static function basisOf(array $body): float
    {
        $basis = $body['basisGrams'] ?? null;
        return (is_int($basis) || is_float($basis)) && $basis > 0 ? (float) $basis : 100.0;
    }

    /** At most `limit` per 100 g, for a value given per the body's basisGrams. */
    private static function maxPer100g(Input $in, string $key, $value, float $limit, float $basis, string $prefix = ''): void
    {
        if ($value !== null && ($value * 100) / $basis > $limit) {
            $in->fail($key, 'must not be greater than ' . Js::num(Js::round(($limit * $basis / 100) * 10) / 10) . ' per ' . Js::num($basis) . ' g');
        }
    }

    /** calories, protein, carbs, fat, fiber?, sugar?, basisGrams?, servingGrams?, dietType?, isVerified? */
    private static function nutrition(Input $in, array $body): array
    {
        $basis = self::basisOf($body);
        $out = [];
        foreach (['calories' => 1000, 'protein' => 100, 'carbs' => 100, 'fat' => 100] as $key => $limit) {
            $out[$key] = $in->number($key, ['required' => true, 'min' => 0]);
            self::maxPer100g($in, $key, $out[$key], $limit, $basis);
        }
        foreach (['fiber', 'sugar'] as $key) {
            if (!$in->has($key)) continue;
            $out[$key] = $in->number($key, ['min' => 0]);
            self::maxPer100g($in, $key, $out[$key], 100, $basis);
        }
        if ($in->has('basisGrams')) $out['basisGrams'] = $in->number('basisGrams', ['min' => 1]);
        if ($in->has('servingGrams')) $out['servingGrams'] = $in->number('servingGrams', ['min' => 1]);
        if ($in->has('dietType')) $out['dietType'] = $in->oneOf('dietType', Diet::DIETS);
        if ($in->has('isVerified')) $out['isVerified'] = $in->bool('isVerified');
        return $out;
    }

    /** Everything on a pack's label beyond the macros; only the fields sent. */
    // Public: passed to Input::object(), which calls it from outside this class.
    public static function label(Input $l): array
    {
        $out = [];
        foreach (['saturatedFat', 'transFat', 'addedSugar', 'sodium', 'cholesterol'] as $key) {
            if ($l->has($key)) $out[$key] = $l->number($key, ['min' => 0]);
        }
        if ($l->has('micronutrients')) {
            $out['micronutrients'] = $l->object('micronutrients', function (Input $m) {
                $micros = [];
                foreach (Micronutrients::codes() as $code) {
                    if ($m->has($code)) $micros[$code] = $m->number($code, ['min' => 0]);
                }
                return $micros;
            });
        }
        if ($l->has('ingredients')) $out['ingredients'] = $l->string('ingredients', ['max' => 5000]);
        if ($l->has('allergens')) {
            $out['allergens'] = $l->list('allergens', ['each' => function ($a) {
                return in_array($a, Additives::ALLERGENS, true) ? null : 'must be one of the following values: ' . implode(', ', Additives::ALLERGENS);
            }]);
        }
        if ($l->has('additives')) {
            $out['additives'] = $l->list('additives', ['each' => function ($a) {
                return is_string($a) && preg_match('/^(ins|e)?\s*-?\s*\d{3,4}[a-d]?$/iD', $a) ? null : 'each value must be an INS number like "INS 211"';
            }]);
        }
        if ($l->has('novaGroup')) $out['novaGroup'] = $l->int('novaGroup', ['min' => 1, 'max' => 4]);
        if ($l->has('nutriScoreDeclared')) $out['nutriScoreDeclared'] = $l->oneOf('nutriScoreDeclared', NutriScore::GRADES);
        if ($l->has('fruitVegLegumePct')) $out['fruitVegLegumePct'] = $l->number('fruitVegLegumePct', ['min' => 0, 'max' => 100]);
        if ($l->has('isBeverage')) $out['isBeverage'] = $l->bool('isBeverage');
        if ($l->has('proteinSource')) $out['proteinSource'] = $l->oneOf('proteinSource', array_keys(HealthScore::PROTEIN_SOURCES));
        if ($l->has('foodCategory')) $out['foodCategory'] = $l->oneOf('foodCategory', FoodCategory::ALL);
        // null = from the store category again
        if ($l->sent('productForm')) $out['productForm'] = $l->has('productForm') ? $l->oneOf('productForm', StoreCategory::PRODUCT_FORMS) : null;
        if ($l->has('pdcaas')) $out['pdcaas'] = $l->number('pdcaas', ['min' => 0, 'max' => 1]);
        return $out;
    }

    private static function labelWithLimits(Input $in, array $body): ?array
    {
        if (!$in->has('label')) return null;
        $basis = self::basisOf($body);
        $label = $in->object('label', [self::class, 'label']);
        if (is_array($label)) {
            foreach (self::LABEL_LIMITS_PER_100G as $field => $limit) {
                self::maxPer100g($in, "label.$field", $label[$field] ?? null, $limit, $basis);
            }
        }
        return $label;
    }

    /** name, categoryId, subCategoryId?, description? (accepted for compatibility; the product lives in product_nutrition). */
    // Public: passed to Input::object(), which calls it from outside this class.
    public static function productBasics(Input $p): array
    {
        return [
            'name' => $p->string('name', ['required' => true, 'max' => 255]),
            'categoryId' => $p->int('categoryId', ['required' => true]),
            'subCategoryId' => $p->int('subCategoryId'),
            'description' => $p->string('description', ['max' => 5000]),
        ];
    }

    /** PUT /nutrition/products/:productId */
    public static function upsertProductNutrition($body): array
    {
        $body = is_array($body) ? $body : [];
        $in = new Input($body);
        $out = self::nutrition($in, $body);
        if ($in->has('product')) $out['product'] = $in->object('product', [self::class, 'productBasics']);
        $label = self::labelWithLimits($in, $body);
        if ($label !== null) $out['label'] = $label;
        if ($in->has('barcode')) $out['barcode'] = $in->string('barcode', ['max' => 32]);
        if ($in->has('brandName')) $out['brandName'] = $in->string('brandName', ['max' => 120]);
        if ($in->has('source')) $out['source'] = $in->oneOf('source', self::ADMIN_SOURCES);
        if ($in->has('sourceRecordId')) $out['sourceRecordId'] = $in->int('sourceRecordId');
        if ($in->has('matchConfidence')) $out['matchConfidence'] = $in->number('matchConfidence', ['min' => 0, 'max' => 1]);
        if ($in->has('fills')) {
            $out['fills'] = $in->list('fills', ['max' => 5, 'each' => function ($f) {
                $ok = is_array($f) && is_int($f['recordId'] ?? null)
                    && (is_int($f['confidence'] ?? null) || is_float($f['confidence'] ?? null))
                    && $f['confidence'] >= 0 && $f['confidence'] <= 1;
                return $ok ? null : 'each item needs recordId (integer) and confidence (0-1)';
            }]);
        }
        if ($in->has('calculatedFields')) {
            $out['calculatedFields'] = $in->list('calculatedFields', ['max' => 60, 'each' => function ($f) {
                return is_string($f) && mb_strlen($f) <= 40 ? null : 'each value must be a string of at most 40 characters';
            }]);
        }
        $in->done();
        return $out;
    }

    /** POST /nutrition/score/preview */
    public static function scorePreview($body): array
    {
        $body = is_array($body) ? $body : [];
        $in = new Input($body);
        $out = self::nutrition($in, $body);
        $label = self::labelWithLimits($in, $body);
        if ($label !== null) $out['label'] = $label;
        if ($in->has('source')) $out['source'] = $in->oneOf('source', self::SOURCES);
        // The product being edited: its store category fills fields left on "auto", as a save does.
        if ($in->has('product')) $out['product'] = $in->object('product', [self::class, 'productBasics']);
        if ($in->has('barcode')) $out['barcode'] = $in->string('barcode', ['max' => 32]);
        $in->done();
        return $out;
    }

    /** ?ids=1,2,3 */
    public static function batchIds(array $query): array
    {
        $ids = [];
        foreach (explode(',', (string) ($query['ids'] ?? '')) as $v) {
            $v = trim($v);
            if (preg_match('/^-?\d+$/D', $v)) $ids[] = (int) $v;
        }
        if (count($ids) < 1) throw ApiError::badRequest('ids must contain at least 1 elements');
        if (count($ids) > 100) throw ApiError::badRequest('ids must contain no more than 100 elements');
        return $ids;
    }

    public static function storeIdQuery(array $query): ?int
    {
        $in = new Input($query);
        $storeId = $in->int('storeId', ['query' => true]);
        $in->done();
        return $storeId;
    }

    /** grams | priceId + quantity | quantity (servings) */
    public static function portionQuery(array $query): array
    {
        $in = new Input($query);
        $out = [
            'grams' => $in->number('grams', ['query' => true, 'min' => 1, 'max' => 200000]),
            'priceId' => $in->int('priceId', ['query' => true]),
            'quantity' => $in->number('quantity', ['query' => true, 'min' => 0.1, 'max' => 100]),
        ];
        $in->done();
        return array_filter($out, function ($v) { return $v !== null; });
    }

    /** One meal item: productId + grams, productId + quantity, or priceId + quantity. */
    public static function mealItem(Input $i): array
    {
        return array_filter([
            'productId' => $i->int('productId'),
            'grams' => $i->number('grams', ['min' => 1, 'max' => 200000]),
            'priceId' => $i->int('priceId'),
            'quantity' => $i->number('quantity', ['min' => 0.1, 'max' => 100]),
        ], function ($v) { return $v !== null; });
    }

    public static function bodyProfile(Input $b): array
    {
        return [
            'weightKg' => $b->number('weightKg', ['required' => true, 'min' => 25, 'max' => 300]),
            'heightCm' => $b->number('heightCm', ['required' => true, 'min' => 100, 'max' => 250]),
            // The Mifflin-St Jeor formula used here is validated for adults.
            'age' => $b->int('age', ['required' => true, 'min' => 18, 'max' => 100]),
            'gender' => $b->oneOf('gender', Targets::GENDERS, ['required' => true]),
            'activityLevel' => $b->oneOf('activityLevel', array_keys(Targets::ACTIVITY_FACTOR), ['required' => true]),
            'goal' => $b->oneOf('goal', self::GOALS, ['required' => true]),
        ];
    }

    /** POST /nutrition/targets */
    public static function targets($body): array
    {
        $in = new Input($body);
        $out = self::bodyProfile($in);
        $in->done();
        return $out;
    }

    /**
     * POST /nutrition/protein-calculator — one person's daily protein + BMI.
     * Takes `category` (ADULT, KID, PREGNANT, LACTATING, BODYBUILDER); ADULT /
     * KID always come from age.
     */
    public static function proteinCalculator($body): array
    {
        $in = new Input(self::convertUnits($body));
        [$lifeStage, $requestedCategory] = self::category($in, true);
        // Pregnant / breastfeeding are female by definition, so gender is optional there.
        $expectant = in_array($lifeStage, ['PREGNANT', 'LACTATING'], true);
        $gender = $in->oneOf('gender', ProteinCalculator::GENDERS, ['required' => !$expectant]);
        $age = $in->int('age', ['required' => true, 'min' => 1, 'max' => 120]);
        $weightKg = $in->number('weightKg', ['required' => true, 'min' => 2, 'max' => 400]);
        $heightCm = $in->number('heightCm', ['required' => true, 'min' => 30, 'max' => 260]);
        if ($expectant && $gender === null && !$in->has('gender')) $gender = 'FEMALE';
        self::checkPerson($in, $age, $gender, $lifeStage, $weightKg, $heightCm);
        $in->done();
        return [
            'lifeStage' => $lifeStage,
            'requestedCategory' => $requestedCategory,
            'gender' => $gender,
            'age' => $age,
            'weightKg' => $weightKg,
            'heightCm' => $heightCm,
        ];
    }

    /**
     * The `category` field as [stored life stage, category sent]. ADULT and KID
     * are stored as NONE (age decides them); PREGNANT, LACTATING and BODYBUILDER
     * are stored as they are. Not sent: [NONE, null] (an error when required).
     */
    private static function category(Input $in, bool $required = false): array
    {
        $category = $in->oneOf('category', ProteinCalculator::CATEGORIES, ['required' => $required]);
        if ($category === null) return ['NONE', null];
        return [in_array($category, ['ADULT', 'KID'], true) ? 'NONE' : $category, $category];
    }

    /** Adds the age / gender / life stage / BMI problems of one person (only known values are checked). */
    private static function checkPerson(Input $in, ?int $age, ?string $gender, ?string $lifeStage, ?float $weightKg, ?float $heightCm): void
    {
        // Skip what already failed its own rule, so one mistake gives one message.
        $failed = array_column($in->errors(), 'field');
        $known = function ($field, $v) use ($failed) { return in_array($field, $failed, true) ? null : $v; };
        $in->failAll(ProteinCalculator::personProblems(
            $known('age', $age), $known('gender', $gender), $lifeStage, $known('weightKg', $weightKg), $known('heightCm', $heightCm)
        ));
    }

    public const RELATIONS = [
        'Self', 'Spouse', 'Son', 'Daughter', 'Father',
        'Mother', 'Brother', 'Sister', 'Other',
    ];

    /** Family member fields that must be set on create and can't be cleared later. */
    private const MEMBER_REQUIRED = ['name', 'relation', 'gender', 'weightKg', 'heightCm'];

    /** Returns the option equal to $value ignoring case; otherwise $value unchanged. */
    private static function matchOption($value, array $options)
    {
        if (!is_string($value)) return $value;
        $value = trim($value);
        foreach ($options as $option) {
            if (strcasecmp((string) $option, $value) === 0) return $option;
        }
        return $value;
    }

    /**
     * Height and weight may be sent in either unit.
     *   Height: heightCm, or heightFt (decimal feet, 2.5) and/or heightIn (5 ft + 7 in).
     *   Weight: weightKg, or weightLbs (also accepted as weightLb).
     * The metric value wins when both are sent. The API stores cm and kg, so the
     * imperial keys are converted and removed here, before validation.
     */
    private static function convertUnits($body)
    {
        if (!is_array($body)) return $body;

        if (array_key_exists('heightFt', $body) || array_key_exists('heightIn', $body)) {
            if (!array_key_exists('heightCm', $body)) {
                $ft = $body['heightFt'] ?? null;
                $in = $body['heightIn'] ?? null;
                $numeric = ($ft === null || is_numeric($ft)) && ($in === null || is_numeric($in)) && ($ft !== null || $in !== null);
                // A value that is not a number is passed on as heightCm so validation reports it.
                $body['heightCm'] = $numeric
                    ? round(((float) ($ft ?? 0) * 12 + (float) ($in ?? 0)) * 2.54, 1)
                    : ($ft ?? $in);
            }
            unset($body['heightFt'], $body['heightIn']);
        }

        foreach (['weightLbs', 'weightLb'] as $key) {
            if (!array_key_exists($key, $body)) continue;
            if (!array_key_exists('weightKg', $body)) {
                $lbs = $body[$key];
                $body['weightKg'] = is_numeric($lbs) ? round((float) $lbs * 0.45359237, 2) : $lbs;
            }
            unset($body[$key]);
        }

        return $body;
    }

    /**
     * Turns whatever goal the frontend sends into a stored goal code.
     * Accepts the key fitnessGoal or goal, and the code, the app's id or the title
     * the user selected, in any case:
     *   "Stay Healthy & Fit" / stay_healthy -> MAINTENANCE
     *   "Weight Loss"        / weight_loss  -> WEIGHT_LOSS
     *   "Build Muscle"       / build_muscle -> MUSCLE_GAIN
     *   "Healthy Growth"     / healthy_growth -> HEALTHY_GROWTH
     *   "Manage Health"      / manage_health  -> MANAGE_HEALTH
     * Unknown text is left as it is, so validation still reports it.
     * $forProfile: the profile's goal drives calorie targets, which have no
     * MANAGE_HEALTH, so there it is stored as MAINTENANCE.
     */
    private static function normalizeGoal($body, bool $forProfile = false)
    {
        if (!is_array($body)) return $body;

        if (array_key_exists('goal', $body)) {
            if (!array_key_exists('fitnessGoal', $body)) $body['fitnessGoal'] = $body['goal'];
            unset($body['goal']);
        }

        if (isset($body['fitnessGoal']) && is_string($body['fitnessGoal'])) {
            $key = strtoupper(trim(preg_replace('/[^A-Za-z0-9]+/', '_', trim($body['fitnessGoal'])), '_'));
            $aliases = [
                // Stay Healthy & Fit
                'STAY_HEALTHY_FIT' => 'MAINTENANCE', 'STAY_HEALTHY_AND_FIT' => 'MAINTENANCE', 'STAY_HEALTHY' => 'MAINTENANCE',
                'STAY_FIT' => 'MAINTENANCE', 'MAINTENANCE' => 'MAINTENANCE', 'MAINTAIN' => 'MAINTENANCE',
                'MAINTAIN_WEIGHT' => 'MAINTENANCE',
                // Weight Loss
                'WEIGHT_LOSS' => 'WEIGHT_LOSS', 'WEIGHTLOSS' => 'WEIGHT_LOSS', 'LOSE_WEIGHT' => 'WEIGHT_LOSS',
                'FAT_LOSS' => 'WEIGHT_LOSS', 'LOSS' => 'WEIGHT_LOSS',
                // Build Muscle
                'BUILD_MUSCLE' => 'MUSCLE_GAIN', 'MUSCLE_GAIN' => 'MUSCLE_GAIN', 'MUSCLEGAIN' => 'MUSCLE_GAIN',
                'GAIN_MUSCLE' => 'MUSCLE_GAIN',
                // Healthy Growth
                'HEALTHY_GROWTH' => 'HEALTHY_GROWTH', 'GROWTH' => 'HEALTHY_GROWTH',
                // Manage Health
                'MANAGE_HEALTH' => 'MANAGE_HEALTH', 'MANAGE_HEALTH_CONDITIONS' => 'MANAGE_HEALTH',
            ];
            $goal = $aliases[$key] ?? $body['fitnessGoal'];
            if ($forProfile && $goal === 'MANAGE_HEALTH') $goal = 'MAINTENANCE';
            $body['fitnessGoal'] = $goal;
        }

        return $body;
    }

    /**
     * Cleans the app's family member body so it matches what familyMember() validates.
     * The owner (userId) is not part of the member: the controller reads it from the
     * request or the token and passes it to Family::create(), so it is dropped here.
     */
    private static function normalizeMemberBody($body)
    {
        if (!is_array($body)) return $body;

        // Sent by the app but not part of the member itself.
        unset($body['userId'], $body['type']);

        // Whatever goal the frontend selected is taken (key goal / fitnessGoal, code or label).
        $body = self::normalizeGoal($body);

        // Gender first: the CHILD relation alias below depends on it.
        if (isset($body['gender']) && is_string($body['gender'])) {
            $g = strtoupper(trim($body['gender']));
            $aliases = ['GIRL' => 'FEMALE', 'WOMAN' => 'FEMALE', 'F' => 'FEMALE',
                        'BOY' => 'MALE', 'MAN' => 'MALE', 'M' => 'MALE'];
            if (isset($aliases[$g])) $g = $aliases[$g];
            $body['gender'] = self::matchOption($g, Targets::GENDERS);
        }

        if (isset($body['relation'])) {
            $relation = $body['relation'];
            // RELATIONS stays as is; a generic CHILD / KID becomes Son or Daughter by gender.
            if (is_string($relation) && in_array(strtoupper(trim($relation)), ['CHILD', 'KID'], true)) {
                $gender = $body['gender'] ?? null;
                if ($gender === 'MALE') $relation = 'Son';
                elseif ($gender === 'FEMALE') $relation = 'Daughter';
            }
            $body['relation'] = self::matchOption($relation, self::RELATIONS);
        }

        if (isset($body['category']) && is_string($body['category'])) {
            $c = strtoupper(trim($body['category']));
            $aliases = ['KIDS' => 'KID', 'CHILD' => 'KID', 'CHILDREN' => 'KID', 'ADULTS' => 'ADULT'];
            if (isset($aliases[$c])) $c = $aliases[$c];
            $body['category'] = self::matchOption($c, ProteinCalculator::CATEGORIES);
        }

        if (isset($body['activityLevel'])) {
            $body['activityLevel'] = self::matchOption($body['activityLevel'], array_keys(Targets::ACTIVITY_FACTOR));
        }
        if (isset($body['fitnessGoal'])) {
            $body['fitnessGoal'] = self::matchOption($body['fitnessGoal'], self::MEMBER_GOALS);
        }
        if (isset($body['foodPreference'])) {
            $body['foodPreference'] = self::matchOption($body['foodPreference'], Diet::DIETS);
        }

        return self::convertUnits($body);
    }

    /**
     * A family member for the Family Protein Planner.
     * On create every required field must be present; on update ($partial)
     * only the fields sent are validated and returned. The birth date may be
     * sent as dateOfBirth or, from the calculator, as age (stored estimated).
     * The owner (userId) and the one-SELF-per-user rule are handled outside:
     * the controller requires userId, and Family::create()/update() enforce SELF.
     */
    public static function familyMember($body, bool $partial): array
    {
        $in = new Input(self::normalizeMemberBody($body));
        $out = [];
        $req = !$partial;
        $read = [
            'name' => function () use ($in, $req) { return $in->string('name', ['required' => $req, 'notEmpty' => true, 'max' => 100]); },
            'relation' => function () use ($in, $req) { return $in->oneOf('relation', self::RELATIONS, ['required' => $req]); },
            'gender' => function () use ($in, $req) { return $in->oneOf('gender', Targets::GENDERS, ['required' => $req]); },
            'weightKg' => function () use ($in, $req) { return $in->number('weightKg', ['required' => $req, 'min' => 2, 'max' => 400]); },
            'heightCm' => function () use ($in, $req) { return $in->number('heightCm', ['required' => $req, 'min' => 30, 'max' => 260]); },
            'activityLevel' => function () use ($in) { return $in->oneOf('activityLevel', array_keys(Targets::ACTIVITY_FACTOR)); },
            // HEALTHY_GROWTH (kids) and MANAGE_HEALTH are display labels; neither changes the protein number.
            'fitnessGoal' => function () use ($in) { return $in->oneOf('fitnessGoal', self::MEMBER_GOALS); },
            'foodPreference' => function () use ($in) { return $in->oneOf('foodPreference', Diet::DIETS); },
            'proteinGoalOverride' => function () use ($in) { return $in->number('proteinGoalOverride', ['min' => 0, 'max' => 500]); },
        ];
        foreach ($read as $field => $fn) {
            // On update only the fields sent; null clears an optional field.
            if ($partial && !$in->sent($field)) continue;
            if ($partial && !$in->has($field) && in_array($field, self::MEMBER_REQUIRED, true)) {
                $in->fail($field, 'cannot be cleared', 'REQUIRED');
                continue;
            }
            $out[$field] = $fn();
        }
        // category ADULT / KID / PREGNANT / LACTATING / BODYBUILDER; null = by age.
        if (!$partial || $in->sent('category')) $out['lifeStage'] = self::category($in)[0];
        $out += self::birthDateOrAge($in, !$partial, false);
        $in->done();
        if ($partial && !$out) throw ApiError::badRequest('No fields to update');
        return $out;
    }

    /**
     * dateOfBirth, or age turned into an estimated birth date, as
     * [dateOfBirth, dobEstimated]; [] when neither was sent.
     */
    private static function birthDateOrAge(Input $in, bool $required, bool $clearable): array
    {
        $dobSent = $in->sent('dateOfBirth');
        $ageSent = $in->sent('age');
        if ($in->has('dateOfBirth') && $in->has('age')) {
            $in->fail('age', 'cannot be sent together with dateOfBirth', 'CONFLICTING_FIELDS');
            return [];
        }
        if ($in->has('age')) {
            $age = $in->int('age', ['min' => 1, 'max' => 120]);
            return $age === null ? [] : ['dateOfBirth' => Engine\Dates::birthDateForAge($age), 'dobEstimated' => 1];
        }
        if ($in->has('dateOfBirth')) {
            $dob = $in->string('dateOfBirth', ['pattern' => self::DAY, 'patternMessage' => 'must be YYYY-MM-DD']);
            self::checkBirthDate($in, $dob);
            return $dob === null ? [] : ['dateOfBirth' => $dob, 'dobEstimated' => 0];
        }
        if ($required) {
            $in->fail('age', 'is required (or send dateOfBirth)', 'REQUIRED');
        } elseif ($dobSent || $ageSent) {
            // An explicit null.
            if ($clearable) return ['dateOfBirth' => null, 'dobEstimated' => 0];
            $in->fail('age', 'cannot be cleared', 'REQUIRED');
        }
        return [];
    }

    /** PUT /nutrition/admin/family-packs { packs: [{ productId, priceId?, title?, subtitle?, imagePath?, badge?, tags?, active? }] } */
    public static function familyPacks($body): array
    {
        $in = new Input($body);
        $packs = $in->list('packs', ['required' => true, 'max' => 20, 'each' => function ($p) {
            return is_array($p) ? null : 'each value must be an object';
        }]);
        $out = [];
        foreach ($packs ?? [] as $i => $p) {
            $n = new Input($p, "packs.$i.");
            $out[] = array_filter([
                'productId' => $n->int('productId', ['required' => true, 'positive' => true]),
                'priceId' => $n->int('priceId', ['positive' => true]),
                'title' => $n->string('title', ['max' => 100]),
                'subtitle' => $n->string('subtitle', ['max' => 150]),
                'imagePath' => $n->string('imagePath', ['max' => 500]),
                'badge' => $n->string('badge', ['max' => 30]),
                'tags' => $n->list('tags', ['max' => 4, 'each' => function ($t) {
                    return is_string($t) && mb_strlen($t) <= 40 ? null : 'each value must be text up to 40 characters';
                }]),
                'active' => $n->bool('active'),
            ], function ($v) { return $v !== null; });
            $in->merge($n);
        }
        $in->done();
        return $out;
    }

    /** PUT /nutrition/me/family/goal { proteinGoal } — null clears the manual goal. */
    public static function familyGoal($body): array
    {
        $in = new Input($body);
        // The key must be sent: an empty body would otherwise clear the goal by accident.
        if (!$in->sent('proteinGoal')) $in->fail('proteinGoal', 'is required (send null to clear the goal)', 'REQUIRED');
        $goal = $in->number('proteinGoal', ['min' => 0, 'max' => 2000]);
        $in->done();
        return ['proteinGoal' => $goal];
    }

    /** A real calendar date, not in the future and at most 120 years ago. */
    private static function checkBirthDate(Input $in, ?string $dob): void
    {
        if ($dob === null) return;
        if (!Engine\Dates::isDay($dob)) {
            $in->fail('dateOfBirth', 'is not a valid date');
            return;
        }
        $today = Engine\Dates::todayIst();
        if ($dob > $today) $in->fail('dateOfBirth', 'cannot be in the future');
        elseif ($dob < ((int) substr($today, 0, 4) - 120) . substr($today, 4)) $in->fail('dateOfBirth', 'is more than 120 years ago');
    }

    /** POST /nutrition/meals/calculate */
    public static function calculateMeal($body): array
    {
        $in = new Input($body);
        $items = $in->list('items', ['required' => true, 'min' => 1, 'max' => 50, 'each' => function ($item) {
            return is_array($item) ? null : 'each value must be an object';
        }]);
        $parsed = [];
        foreach ($items ?? [] as $i => $item) {
            $nested = new Input($item, "items.$i.");
            $parsed[] = self::mealItem($nested);
            $in->merge($nested);
        }
        $profile = $in->has('profile') ? $in->object('profile', [self::class, 'bodyProfile']) : null;
        $in->done();
        return ['items' => $parsed, 'profile' => $profile];
    }

    private static function page(Input $in, int $default, int $max): array
    {
        return [
            'page' => $in->int('page', ['query' => true, 'min' => 1, 'default' => 1]) ?? 1,
            'limit' => $in->int('limit', ['query' => true, 'min' => 1, 'max' => $max, 'default' => $default]) ?? $default,
        ];
    }

    /** GET /nutrition/foods */
    public static function listFoods(array $query): array
    {
        $in = new Input($query);
        $out = [
            'categoryId' => $in->int('categoryId', ['query' => true]),
            'subCategoryId' => $in->int('subCategoryId', ['query' => true]),
            'storeId' => $in->int('storeId', ['query' => true]),
            'q' => $in->string('q', ['max' => 100, 'query' => true]),
            'labels' => $in->list('labels', ['query' => true, 'each' => function ($l) {
                return in_array($l, NutritionEngine::LABELS, true) ? null : 'each value must be one of: ' . implode(', ', NutritionEngine::LABELS);
            }]) ?? [],
            // diet=VEG | diet=VEG,EGG | diet[]=VEG&diet[]=EGG
            'diet' => $in->list('diet', ['query' => true, 'unique' => true, 'each' => function ($d) {
                return in_array($d, Diet::DIETS, true) ? null : 'each value must be one of: ' . implode(', ', Diet::DIETS);
            }]) ?: null,
            'goal' => $in->oneOf('goal', self::GOALS),
            'sort' => $in->oneOf('sort', self::FOOD_SORTS),
            'minProtein' => $in->number('minProtein', ['query' => true]),
            'maxCalories' => $in->number('maxCalories', ['query' => true]),
        ] + self::page($in, 20, 100);
        $in->done();
        return $out;
    }

    /** GET /nutrition/admin/data-quality */
    public static function dataQuality(array $query): array
    {
        $in = new Input($query);
        $out = ['code' => $in->oneOf('code', NutritionEngine::QUALITY_CODES)] + self::page($in, 50, 100);
        $in->done();
        return $out;
    }

    /** GET /nutrition/admin/worklist */
    public static function worklist(array $query): array
    {
        $in = new Input($query);
        $out = [
            'status' => $in->oneOf('status', self::WORKLIST_STATUSES),
            'form' => $in->oneOf('form', self::WORKLIST_FORMS),
            'micronutrients' => $in->oneOf('micronutrients', ['MISSING', 'PRESENT']),
            'categoryId' => $in->int('categoryId', ['query' => true]),
            'q' => $in->string('q', ['max' => 100]),
        ] + self::page($in, 25, 100);
        $in->done();
        return $out;
    }

    /** GET /nutrition/admin/reviews */
    public static function reviews(array $query): array
    {
        $in = new Input($query);
        $out = [
            'review' => $in->oneOf('review', ['PENDING', 'APPROVED', 'REJECTED', 'ALL'], ['default' => 'PENDING']),
            'source' => $in->oneOf('source', array_keys(Review::SOURCE_GROUPS)),
            'categoryId' => $in->int('categoryId', ['query' => true]),
            'q' => $in->string('q', ['max' => 100]),
        ] + self::page($in, 25, 100);
        $in->done();
        return $out;
    }

    /** POST /nutrition/admin/lookup */
    public static function lookup($body): array
    {
        $in = new Input($body);
        $out = [
            'barcode' => $in->string('barcode', ['pattern' => self::BARCODE, 'patternMessage' => 'must be 8-14 digits']),
            'name' => $in->string('name', ['max' => 255]),
            'categoryId' => $in->int('categoryId', ['query' => true]),
            'subCategoryId' => $in->int('subCategoryId', ['query' => true]),
            'productForm' => $in->oneOf('productForm', StoreCategory::PRODUCT_FORMS),
        ];
        $in->done();
        return $out;
    }

    /** POST /nutrition/admin/estimate-from-ingredients */
    public static function estimateRecipe($body): array
    {
        $in = new Input($body);
        $out = [
            'ingredients' => $in->string('ingredients', ['required' => true, 'max' => 1000]),
            'name' => $in->string('name', ['max' => 255]),
            'categoryId' => $in->int('categoryId', ['query' => true]),
            'subCategoryId' => $in->int('subCategoryId', ['query' => true]),
        ];
        $in->done();
        return $out;
    }

    /** POST /nutrition/admin/ai-assess */
    public static function aiAssess($body): array
    {
        $in = new Input($body);
        $out = [
            'name' => $in->string('name', ['required' => true, 'max' => 255]),
            'brand' => $in->string('brand', ['max' => 120]),
            'category' => $in->string('category', ['max' => 120]),
            'description' => $in->string('description', ['max' => 2000]),
            'ingredients' => $in->string('ingredients', ['max' => 2000]),
            'productForm' => $in->oneOf('productForm', StoreCategory::PRODUCT_FORMS),
            'packLabel' => $in->string('packLabel', ['max' => 1000]),
        ];
        $in->done();
        return $out;
    }

    /** POST /nutrition/admin/products/:productId/auto-fill */
    public static function autoFill($body): array
    {
        $in = new Input($body);
        $out = [
            'barcode' => $in->string('barcode', ['pattern' => self::BARCODE, 'patternMessage' => 'must be 8-14 digits']),
            'product' => $in->has('product') ? $in->object('product', [self::class, 'productBasics']) : null,
            'sourceRecordId' => $in->int('sourceRecordId'),
            'force' => $in->bool('force'),
        ];
        $in->done();
        return $out;
    }

    /** POST /nutrition/admin/auto-fill/batch */
    public static function startBatch($body): array
    {
        $in = new Input($body);
        $out = [
            'limit' => $in->int('limit', ['min' => 1, 'max' => 5000]),
            'retryAfterDays' => $in->int('retryAfterDays', ['min' => 0, 'max' => 365]),
        ];
        $in->done();
        return $out;
    }

    /** Combo items: productId, priceId?, grams?, quantity (default 1). */
    public static function comboItems(Input $in): array
    {
        $items = $in->list('items', ['required' => true, 'min' => 1, 'max' => 100, 'each' => function ($item) {
            return is_array($item) ? null : 'each value must be an object';
        }]);
        $parsed = [];
        foreach ($items ?? [] as $i => $item) {
            $n = new Input($item, "items.$i.");
            $row = [
                'productId' => $n->int('productId', ['required' => true]),
                'priceId' => $n->int('priceId'),
                'grams' => $n->number('grams', ['positive' => true, 'max' => 100000]),
                'quantity' => $n->number('quantity', ['positive' => true, 'max' => 1000]) ?? 1.0,
            ];
            $in->merge($n);
            $parsed[] = $row;
        }
        return $parsed;
    }

    /** PUT /nutrition/admin/combos/:productId */
    public static function saveCombo($body): array
    {
        $in = new Input($body);
        $out = [
            'items' => self::comboItems($in),
            'days' => $in->int('days', ['min' => 1, 'max' => 366]),
            'people' => $in->int('people', ['min' => 1, 'max' => 20]),
        ];
        $in->done();
        return $out;
    }

    /** POST /nutrition/admin/combos/preview */
    public static function previewCombo($body): array
    {
        $in = new Input($body);
        $items = self::comboItems($in);
        $in->done();
        return $items;
    }

    /** GET /nutrition/admin/combo-products */
    public static function comboProductSearch(array $query): array
    {
        $in = new Input($query);
        $out = [
            'search' => $in->string('search', ['required' => true, 'min' => 2, 'max' => 100]),
            'limit' => $in->int('limit', ['query' => true, 'min' => 1, 'max' => 30, 'default' => 15]) ?? 15,
            'ready' => ($query['ready'] ?? null) === 'true' || ($query['ready'] ?? null) === true,
        ];
        $in->done();
        return $out;
    }

    /** POST / PATCH recipes; `partial` for PATCH. */
    public static function recipe($body, bool $partial): array
    {
        $in = new Input($body);
        $strings = function (int $maxLength) {
            return function ($s) use ($maxLength) {
                return is_string($s) && mb_strlen($s) <= $maxLength ? null : "each value must be a string of at most $maxLength characters";
            };
        };
        $out = [];
        $fields = [
            'name' => function () use ($in, $partial) { return $in->string('name', ['required' => !$partial, 'notEmpty' => true, 'max' => 200]); },
            'imagePath' => function () use ($in) { return $in->string('imagePath', ['max' => 1000]); },
            'imageCredit' => function () use ($in) { return $in->string('imageCredit', ['max' => 300]); },
            'cookMinutes' => function () use ($in, $partial) { return $in->int('cookMinutes', ['required' => !$partial, 'min' => 1, 'max' => 1440]); },
            'servings' => function () use ($in) { return $in->int('servings', ['min' => 1, 'max' => 100]); },
            'description' => function () use ($in) { return $in->string('description', ['max' => 2000]); },
            'ingredients' => function () use ($in, $strings) { return $in->list('ingredients', ['max' => 60, 'each' => $strings(300)]); },
            'steps' => function () use ($in, $strings) { return $in->list('steps', ['max' => 60, 'each' => $strings(1000)]); },
            'productIds' => function () use ($in, $partial) {
                return $in->list('productIds', ['required' => !$partial, 'max' => 50, 'unique' => true, 'each' => function ($id) {
                    return is_int($id) ? null : 'each value must be an integer number';
                }]);
            },
            'isActive' => function () use ($in) { return $in->bool('isActive'); },
        ];
        foreach ($fields as $field => $read) {
            if ($in->has($field) || !$partial) {
                $value = $read();
                if ($in->has($field)) $out[$field] = $value;
            }
        }
        $in->done();
        return $out;
    }

    /** GET /nutrition/admin/recipes */
    public static function listRecipes(array $query): array
    {
        $in = new Input($query);
        $out = ['q' => $in->string('q', ['max' => 100]), 'productId' => $in->int('productId', ['query' => true])] + self::page($in, 20, 100);
        $in->done();
        return $out;
    }

    public static function productRecipes(array $query): int
    {
        $in = new Input($query);
        $limit = $in->int('limit', ['query' => true, 'min' => 1, 'max' => 50, 'default' => 20]) ?? 20;
        $in->done();
        return $limit;
    }

    private const DAY = '/^\d{4}-\d{2}-\d{2}$/D';

    private static function day(Input $in, string $key): ?string
    {
        $day = $in->string($key, ['pattern' => self::DAY, 'patternMessage' => 'must be YYYY-MM-DD']);
        // The pattern lets 2026-13-45 through; only real calendar days are accepted.
        if ($day !== null && !Engine\Dates::isDay($day)) {
            $in->fail($key, 'is not a valid date', 'INVALID_FORMAT');
            return null;
        }
        return $day;
    }

    public static function dayQuery(array $query): ?string
    {
        $in = new Input($query);
        $date = self::day($in, 'date');
        $in->done();
        return $date;
    }

    /** POST /nutrition/me/logs */
    public static function createFoodLog($body): array
    {
        $in = new Input($body);
        // A scanned food outside the catalogue: { scanItem, grams } instead of { productId, ... }.
        // A food typed by hand: { name, protein (g, for the portion eaten), grams?, calories?, carbs?, fat? }.
        if ($in->has('name') || $in->has('protein')) {
            if ($in->has('productId') || $in->has('priceId') || $in->has('quantity') || $in->has('scanItem')) {
                throw ApiError::field('name', 'CONFLICT', 'a food typed by hand cannot be sent with productId, priceId, quantity or scanItem');
            }
            $manual = [
                'name' => $in->string('name', ['required' => true, 'notEmpty' => true, 'max' => 200]),
                'protein' => $in->number('protein', ['required' => true, 'min' => 0, 'max' => 1000]),
                'grams' => $in->number('grams', ['min' => 1, 'max' => 5000]),
                'calories' => $in->number('calories', ['min' => 0, 'max' => 20000]),
                'carbs' => $in->number('carbs', ['min' => 0, 'max' => 1000]),
                'fat' => $in->number('fat', ['min' => 0, 'max' => 1000]),
            ];
            $out = ['manual' => array_filter($manual, function ($v) { return $v !== null; })] + array_filter([
                'date' => self::day($in, 'date'),
                'meal' => $in->oneOf('meal', Recommend::MEALS),
                'memberId' => $in->int('memberId', ['positive' => true]),
            ], function ($v) { return $v !== null; });
            $in->done();
            return $out;
        }
        $scanItem = $in->string('scanItem', ['notEmpty' => true, 'max' => 4000]);
        if ($scanItem !== null && ($in->has('productId') || $in->has('priceId') || $in->has('quantity'))) {
            throw ApiError::field('scanItem', 'CONFLICT', 'cannot be sent with productId, priceId or quantity');
        }
        $item = $scanItem !== null
            ? ['scanItem' => $scanItem, 'grams' => $in->number('grams', ['required' => true, 'min' => 1, 'max' => 5000])]
            : self::mealItem($in);
        $out = $item + array_filter([
            'date' => self::day($in, 'date'),
            'meal' => $in->oneOf('meal', Recommend::MEALS),
            'memberId' => $in->int('memberId', ['positive' => true]),
        ], function ($v) { return $v !== null; });
        $in->done();
        return $out;
    }

    /** PATCH /nutrition/me/logs/:id */
    public static function updateFoodLog($body): array
    {
        $in = new Input($body);
        $out = array_filter([
            'meal' => $in->oneOf('meal', Recommend::MEALS),
            'grams' => $in->number('grams', ['min' => 1, 'max' => 10000]),
            'quantity' => $in->number('quantity', ['min' => 0.1, 'max' => 100]),
        ], function ($v) { return $v !== null; });
        $in->done();
        return $out;
    }

    public static function trends(array $query): array
    {
        $in = new Input($query);
        $out = [
            'days' => $in->oneOf('days', [7, 14, 30, 90], ['query' => true, 'default' => 7]) ?? 7,
            'endDate' => self::day($in, 'endDate'),
        ];
        $in->done();
        return $out;
    }

    public static function recommendations(array $query): array
    {
        $in = new Input($query);
        $out = [
            'date' => self::day($in, 'date'),
            'meal' => $in->oneOf('meal', Recommend::MEALS),
            'storeId' => $in->int('storeId', ['query' => true]),
            'limit' => $in->int('limit', ['query' => true, 'min' => 1, 'max' => 20, 'default' => 10]) ?? 10,
        ];
        $in->done();
        return $out;
    }

    /**
     * PUT /nutrition/me/profile: every field optional; null clears it.
     * Accepts the protein calculator's body as is (age, and `category` from
     * current app builds), so "Save to my profile" needs no second form.
     */
    public static function userProfile($body): array
    {
        $in = new Input(self::convertUnits(self::normalizeGoal($body, true)));
        $out = [];
        // category ADULT / KID / PREGNANT / LACTATING / BODYBUILDER; null = by age.
        if ($in->sent('category')) $out['lifeStage'] = self::category($in)[0];
        $read = [
            // Same ranges as the protein calculator so "Save to my profile" always works;
            // the BMI plausibility check runs on the saved pair.
            'weightKg' => function () use ($in) { return $in->number('weightKg', ['min' => 2, 'max' => 400]); },
            'heightCm' => function () use ($in) { return $in->number('heightCm', ['min' => 30, 'max' => 260]); },
            'gender' => function () use ($in) { return $in->oneOf('gender', Targets::GENDERS); },
            'activityLevel' => function () use ($in) { return $in->oneOf('activityLevel', array_keys(Targets::ACTIVITY_FACTOR)); },
            'fitnessGoal' => function () use ($in) { return $in->oneOf('fitnessGoal', self::GOALS); },
            'foodPreference' => function () use ($in) { return $in->oneOf('foodPreference', Diet::DIETS); },
        ];
        foreach ($read as $field => $fn) {
            if ($in->sent($field)) $out[$field] = $in->has($field) ? $fn() : null;
        }
        $out += self::birthDateOrAge($in, false, true);
        $in->done();
        return $out;
    }

    /** POST /nutrition/admin/reviews/:productId/approve | reject */
    public static function reviewNote($body, bool $required): ?string
    {
        $in = new Input($body);
        $note = $in->string('note', ['required' => $required, 'notEmpty' => $required, 'max' => 1000]);
        $in->done();
        return $note;
    }

    /** GET /nutrition/storefront/stores/:storeId/products */
    public static function shopProducts(array $query): array
    {
        $in = new Input($query);
        $out = [
            'categoryId' => $in->int('categoryId', ['query' => true]),
            'subCategoryId' => $in->int('subCategoryId', ['query' => true]),
            'search' => $in->string('search', ['max' => 100]),
            'filter' => $in->oneOf('filter', Storefront::FILTERS, ['default' => 'ALL']) ?? 'ALL',
            'sort' => $in->oneOf('sort', Storefront::SORTS, ['default' => 'relevance']) ?? 'relevance',
            // Legacy app user id: adds cart quantities, like Product/storeProducts?userId=
            'userId' => $in->int('userId', ['query' => true]),
        ] + self::page($in, 20, 50);
        $in->done();
        return $out;
    }

    public static function shopProduct(array $query): array
    {
        $in = new Input($query);
        $out = [
            'lat' => $in->number('lat', ['query' => true, 'min' => -90, 'max' => 90]),
            'lng' => $in->number('lng', ['query' => true, 'min' => -180, 'max' => 180]),
            'userId' => $in->int('userId', ['query' => true]),
        ];
        $in->done();
        return $out;
    }
}