<?php

namespace App\Libraries\Nutrition\Engine;

use App\Libraries\Nutrition\Sources\Identity;
use App\Libraries\Nutrition\Sources\Merge;

/**
 * Every rule the EatProtein Score uses, read straight from the engine
 * constants, with the reference behind it. Shown read-only to the team:
 * rules change in code, with tests and a new SCORE_VERSION, never in a form.
 */
class Rules
{
    /** Where each standard comes from; `usedFor` says what the engine takes from it. */
    public static function references(): array
    {
        return [
            [
                'code' => 'WHO_HEALTHY_DIET',
                'name' => 'WHO Healthy diet fact sheet; WHO sugars (2015) and sodium (2012) guidelines',
                'usedFor' => 'Limit free sugars, sodium, saturated and trans fat; eat more fruit, vegetables, legumes, nuts and whole grains',
            ],
            [
                'code' => 'WHO_FREE_SUGARS',
                'name' => 'WHO Guideline: Sugars intake for adults and children (2015)',
                'usedFor' => 'Sugar in fruit and vegetable juice is free sugar, even freshly pressed with nothing added',
            ],
            [
                'code' => 'WHO_IARC_PROCESSED_MEAT',
                'name' => 'WHO / IARC Monographs Vol. 114 (2015)',
                'usedFor' => 'Processed meat capped at Limit',
            ],
            [
                'code' => 'ICMR_NIN_RDA_2020',
                'name' => 'ICMR-NIN Nutrient Requirements for Indians (2020)',
                'usedFor' => 'Micronutrient %RDA and the ' . HealthScore::REFERENCE_DAILY_PROTEIN_G . ' g reference daily protein',
            ],
            [
                'code' => 'ICMR_NIN_DGI_2024',
                'name' => 'ICMR-NIN Dietary Guidelines for Indians (2024), "My Plate for the Day"',
                'usedFor' => 'Food groups that earn points (vegetables, fruit, pulses, whole grains, milk/curd, eggs, nuts); refined grains flagged (whole grains and millets preferred)',
            ],
            [
                'code' => 'EP_INDIAN_RECIPES',
                'name' => 'EatProtein standard Indian recipes, calculated from IFCT 2017 (INDB method)',
                'usedFor' => 'Restaurant and home dishes: raw ingredients in grams, divided by the cooked weight; checked by an admin before customers see a grade',
            ],
            [
                'code' => 'FSSAI_HFSS',
                'name' => 'FSSAI HFSS definition (Labelling and Display Amendment, 2022 draft)',
                'usedFor' => 'Processed food is HFSS when energy from total sugar > 10%, energy from saturated fat > 10% or sodium > 1 mg/kcal',
            ],
            [
                'code' => 'FSSAI_LABELLING_2020',
                'name' => 'FSSAI (Labelling and Display) Regulations 2020; Claims Regulations 2018',
                'usedFor' => '"Source of" (15% RDA) and "high in fibre" thresholds; trans-fat-free limit (0.2 g / 100 g)',
            ],
            [
                'code' => 'UK_FSA_FOP',
                'name' => 'UK FSA front-of-pack guidance (2016)',
                'usedFor' => 'Low / high thresholds for fat, saturated fat, sugar and salt (India has no final front-of-pack thresholds yet)',
            ],
            [
                'code' => 'NUTRI_SCORE_2023',
                'name' => 'Nutri-Score algorithm update (2023)',
                'usedFor' => 'Nutri-Score grade; saturated fat as a share of total fat for oils, nuts and seeds',
            ],
            ['code' => 'NOVA', 'name' => 'NOVA food classification (Monteiro et al.)', 'usedFor' => 'Processing points and the ultra-processed cap'],
            ['code' => 'FAO_WHO_PDCAAS', 'name' => 'FAO/WHO protein quality (PDCAAS)', 'usedFor' => 'Protein quality by protein source'],
        ];
    }

    public static function scoring(): array
    {
        $w = HealthScore::WEIGHTS;
        $limits = HealthScore::LIMITS;
        $mds = HealthScore::MDS_POINTS;
        $satRatio = FoodCategory::SAT_FAT_RATIO;

        $novaPoints = [];
        foreach (HealthScore::NOVA_POINTS as $group => $points) {
            $novaPoints[] = ['group' => $group, 'label' => Additives::NOVA_LABELS[$group], 'points' => $points];
        }
        $categories = [];
        foreach (FoodCategory::ALL as $code) {
            $categories[] = array_merge(['code' => $code, 'name' => FoodCategory::NAMES[$code]], FoodCategory::rules()[$code]);
        }
        $micronutrients = [];
        foreach (Micronutrients::ALL as $code => $m) $micronutrients[] = array_merge(['code' => $code], $m);
        $proteinSources = [];
        foreach (HealthScore::PROTEIN_SOURCES as $code => $s) {
            // Optional `limiting` is left out when not set, as in the TypeScript constant.
            $proteinSources[$code] = $s;
        }

        return [
            'scoreVersion' => HealthScore::SCORE_VERSION,
            'status' => 'Proposed: thresholds need review by a qualified nutrition professional before launch',
            'references' => self::references(),
            'weights' => $w,
            'grades' => array_map(function ($g) {
                return ['grade' => $g['grade'], 'min' => $g['min'], 'label' => $g['label'], 'verdict' => $g['verdict']];
            }, HealthScore::GRADES),
            'components' => [
                ['code' => 'PROTEIN_DENSITY', 'max' => $w['proteinDensity'], 'rule' => 'Full points at ' . HealthScore::FULL_DENSITY . ' g protein per 100 kcal', 'reference' => null],
                [
                    'code' => 'PROTEIN_QUALITY',
                    'max' => $w['proteinQuality'],
                    'rule' => 'PDCAAS of the protein source; only when at least ' . HealthScore::PROTEIN_SOURCE_ENERGY_PCT . '% of energy is protein',
                    'reference' => 'FAO_WHO_PDCAAS',
                ],
                [
                    'code' => 'FIBER',
                    'max' => $w['fiber'],
                    'rule' => 'Full points at ' . HealthScore::FULL_FIBER['per100g'] . ' g per 100 g or ' . HealthScore::FULL_FIBER['per100kcal'] . ' g per 100 kcal',
                    'reference' => 'FSSAI_LABELLING_2020',
                ],
                [
                    'code' => 'MICRONUTRIENTS',
                    'max' => $w['micronutrients'],
                    'rule' => 'Sum of %RDA (each capped at 100%), per 100 g or 100 kcal; full points at ' . HealthScore::FULL_MICRO_PCT . '%',
                    'reference' => 'ICMR_NIN_RDA_2020',
                ],
                ['code' => 'PROCESSING', 'max' => $w['processing'], 'rule' => 'Points by NOVA group', 'reference' => 'NOVA'],
                [
                    'code' => 'FOOD_GROUP',
                    'max' => 25,
                    'rule' => 'Points by food category, reduced by processing; fruit or vegetable juice gets ' . Js::num(HealthScore::JUICE_GROUP_FACTOR * 100) . '%',
                    'reference' => 'ICMR_NIN_DGI_2024',
                ],
                [
                    'code' => 'FAT_QUALITY',
                    'max' => $w['fatQuality'],
                    'rule' => "Oils and fats only: falls as saturated fat goes from {$satRatio[0]}% to {$satRatio[1]}% of total fat",
                    'reference' => 'NUTRI_SCORE_2023',
                ],
                [
                    'code' => 'SUGAR',
                    'max' => -$w['sugar'],
                    'rule' => 'Added sugar (or total sugar in processed food and in any juice), low → high threshold',
                    'reference' => 'WHO_FREE_SUGARS',
                ],
                ['code' => 'SODIUM', 'max' => -$w['sodium'], 'rule' => 'Salt, low → high threshold', 'reference' => 'UK_FSA_FOP'],
                [
                    'code' => 'SATURATED_FAT',
                    'max' => -$w['saturatedFat'],
                    'rule' => 'Low threshold → 2× high threshold (category rules may differ)',
                    'reference' => 'UK_FSA_FOP',
                ],
                ['code' => 'ADDITIVES', 'max' => -$w['additives'], 'rule' => 'High concern −5, moderate −2 each', 'reference' => null],
            ],
            'trafficLights' => HealthScore::TRAFFIC_LIGHTS,
            'novaPoints' => $novaPoints,
            'limits' => [
                [
                    'code' => 'TRANS_FAT',
                    'rule' => 'More than ' . Js::num($limits['transFatLimit']) . ' g trans fat per 100 g',
                    'maxScore' => $limits['transFatMaxScore'],
                    'reference' => 'FSSAI_LABELLING_2020',
                ],
                ['code' => 'HIGH_CONCERN_ADDITIVE', 'rule' => 'Contains a high-concern additive', 'maxScore' => $limits['highConcernAdditiveMaxScore'], 'reference' => null],
                ['code' => 'ULTRA_PROCESSED', 'rule' => 'NOVA 4', 'maxScore' => $limits['ultraProcessedMaxScore'], 'reference' => 'NOVA'],
                [
                    'code' => 'FSSAI_HFSS',
                    'rule' => 'Processed food (not NOVA 1) meeting one HFSS criterion; two or more: ' . $limits['hfssManyMaxScore']
                        . '. Saturated fat not counted for dairy, nuts, seeds and oils; only added sugar for dairy, fruit and vegetables',
                    'maxScore' => $limits['hfssOneMaxScore'],
                    'reference' => 'FSSAI_HFSS',
                ],
                ['code' => 'WHOLE_FOOD', 'rule' => 'Unprocessed food with nothing to limit', 'minScore' => $limits['wholeFoodFloor'], 'reference' => null],
                [
                    'code' => 'COOKING_FAT',
                    'rule' => 'Ghee, butter and oils are judged by fat quality and amount, not by being fat: oils with saturated fat up to '
                        . HealthScore::COOKING_FAT['unsaturatedMaxSatPct'] . '% of the fat are at least Good (' . HealthScore::COOKING_FAT['unsaturatedFloor']
                        . '); ghee, butter, coconut and palm oil at least Moderate (' . HealthScore::COOKING_FAT['saturatedFloor']
                        . '); hydrogenated fat (vanaspati, margarine, shortening) gets no floor. Advice: 20–30 g visible fat a day in all',
                    'minScore' => HealthScore::COOKING_FAT['saturatedFloor'],
                    'reference' => 'ICMR_NIN_DGI_2024',
                ],
                [
                    'code' => 'WITHIN_LIMITS',
                    'rule' => 'Crosses no FSSAI HFSS, WHO SEARO, trans fat or high-concern additive limit: never Limit',
                    'minScore' => $limits['withinLimitsFloor'],
                    'reference' => 'ICMR_NIN_DGI_2024',
                ],
            ],
            'categories' => $categories,
            'proteinSources' => $proteinSources,
            'micronutrients' => $micronutrients,
            'sourceOfRdaPct' => Micronutrients::SOURCE_OF_RDA_PCT,
            // Scored side by side (GET admin/intelligence/compare), not live until approved.
            'nextVersion' => [
                'scoreVersion' => HealthScore::NEXT_SCORE_VERSION,
                'status' => 'Proposed: awaiting nutrition team approval; live grades still use the current version',
                'changes' => [[
                    'code' => 'MICRONUTRIENTS',
                    'max' => $mds['max'],
                    'rule' => 'Micronutrient Density Score over ' . count(Micronutrients::MDS_NUTRIENTS) . ' vitamins and minerals: per nutrient, the average of '
                        . '% daily need per 100 g and per 100 kcal (energy floor ' . Micronutrients::MDS_KCAL_FLOOR . ' kcal), each capped at 100%; '
                        . "full points at {$mds['full']}. Missing nutrients add nothing; at most {$mds['partialMax']} points "
                        . "while fewer than {$mds['minKnown']} are known; juice counts " . Js::num(HealthScore::JUICE_MDS_FACTOR * 100) . '%',
                    'reference' => 'ICMR_NIN_RDA_2020',
                ]],
            ],
            'dataSources' => [
                // Barcode first, then these by name; the first with this exact food wins, else manual entry.
                'searchOrder' => array_merge(['BARCODE'], Identity::NAME_SEARCH_ORDER),
                'identityRules' => Identity::RULES,
                // Customers see healthy / not healthy only once an admin verified or an expert approved the values.
                'customerGradeNeeds' => 'VERIFIED',
                'priority' => Merge::SOURCE_PRIORITY,
                'conflictRatio' => Merge::CONFLICT_RATIO,
                'comparedFields' => Merge::COMPARED_FIELDS,
            ],
        ];
    }
}
