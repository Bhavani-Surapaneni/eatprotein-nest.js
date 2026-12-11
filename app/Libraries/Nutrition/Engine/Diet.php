<?php

namespace App\Libraries\Nutrition\Engine;

/**
 * Veg / egg / non-veg classification. Vegetarian users must never be
 * shown meat, so anything uncertain stays unclassified (null) and is only
 * offered to NON_VEG users.
 */
class Diet
{
    public const DIETS = ['VEG', 'EGG', 'NON_VEG'];

    // English + Telugu (the catalog is bilingual)
    private const NON_VEG = [
        '/\bnon[\s-]?veg/u', '/chicken/u', '/mutton/u', '/\bfish/u', '/prawn/u', '/shrimp/u', '/\bcrab/u',
        '/lobster/u', '/\btuna\b/u', '/salmon/u', '/\bseer\b/u', '/sea ?food/u', '/\bmeat/u', '/keema|kheema/u',
        '/\blamb\b/u', '/\bgoat\b/u', '/\bbeef\b/u', '/\bpork\b/u', '/\bliver\b/u', '/\bkodi\b/u',
        '/\bquail\b/u', '/\bduck\b/u', '/\bbirds?\b/u',
        '/చికెన్|మటన్|చేప|రొయ్య|మాంసం|కోడి/u',
    ];

    private const EGG = ['/\beggs?\b/u', '/omelet+e?|omlet/u', '/గుడ్డు|గుడ్లు/u'];

    private const EGGLESS = '/egg\s?less|without egg/u';

    /** "కోడి గుడ్లు" / "kodi guddu" = hen's eggs, not chicken meat. */
    private const HEN_EGGS = '/కోడి\s?గుడ్(లు|డు)|kodi\s?gudd?u/u';

    /** Categories where every product is vegetarian. */
    private const VEG_CATEGORIES = ['veg', 'dairy foods', 'fruits & vegetables', 'fruits and vegetables'];

    private const VEG_HINTS = ['/\bpure veg\b/u', '/\bveg\b/u', '/\bvegetarian\b/u', '/\bvegan\b/u', self::EGGLESS];

    private static function normalize(?string $text): string
    {
        return Additives::trim(preg_replace('/\s+/u', ' ', mb_strtolower($text ?? '')) ?? '');
    }

    private static function any(array $patterns, string $text): bool
    {
        foreach ($patterns as $re) if (preg_match($re, $text)) return true;
        return false;
    }

    /** Input: name, categoryName?, subCategoryName?. VEG, EGG, NON_VEG or null. */
    public static function classify(array $input): ?string
    {
        $name = self::normalize($input['name'] ?? '');
        $category = self::normalize($input['categoryName'] ?? null);
        $subCategory = self::normalize($input['subCategoryName'] ?? null);
        $all = preg_replace(self::HEN_EGGS, ' eggs ', "$name | $category | $subCategory");
        $withoutEggless = preg_replace(self::EGGLESS, ' ', $all, 1);

        if (self::any(self::NON_VEG, $all)) return 'NON_VEG';
        if ($category === 'eggs' || self::any(self::EGG, $withoutEggless)) return 'EGG';
        if (in_array($category, self::VEG_CATEGORIES, true)) return 'VEG';
        if (self::any(self::VEG_HINTS, $all)) return 'VEG';

        return null;
    }

    /** Which product diets a user with `preference` may be offered. */
    public static function allowed(?string $preference): array
    {
        switch ($preference) {
            case 'VEG':
                return ['VEG'];
            case 'EGG':
                return ['VEG', 'EGG'];
            default:
                return ['VEG', 'EGG', 'NON_VEG', null];
        }
    }
}
