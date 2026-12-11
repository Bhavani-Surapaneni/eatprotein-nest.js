<?php

namespace App\Libraries\Nutrition;

use App\Libraries\Nutrition\Engine\Dates;
use App\Libraries\Nutrition\Engine\Js;
use App\Libraries\Nutrition\Engine\ProteinCalculator;

/* Family Protein Planner + per-member daily tracking. */

/**
 * The Family Protein Planner (nutrition_family_member + nutrition_family_setting),
 * owned by the signed-in user. Each member's daily protein is the standard DRI
 * value from ProteinCalculator (ADULT or KID by age), unless a manual
 * protein_goal_override is set. The family goal is the sum of the members
 * (AUTO), or a manual override in nutrition_family_setting (MANUAL).
 *
 * The user is in the list once, as relation SELF: a linked copy of their body
 * profile (UserProfiles), re-synced on every profile save. Editing SELF here
 * writes the profile; SELF can't be removed. SELF's intake is the user's own
 * food log (member_id IS NULL), the same food that fills the home ring.
 *
 * fitness_goal / activity_level / food_preference are stored for display only;
 * they do not change the DRI protein number.
 */
class Family
{
    private const COLUMNS = [
        'name' => 'name',
        'relation' => 'relation',
        'dateOfBirth' => 'date_of_birth',
        'dobEstimated' => 'dob_estimated',
        'gender' => 'gender',
        'lifeStage' => 'life_stage',
        'weightKg' => 'weight_kg',
        'heightCm' => 'height_cm',
        'activityLevel' => 'activity_level',
        'fitnessGoal' => 'fitness_goal',
        'foodPreference' => 'food_preference',
        'proteinGoalOverride' => 'protein_goal_override',
    ];

    /** Fitness goals as the planner cards show them ("Goal: Weight Loss"). */
    private const GOAL_LABELS = [
        'WEIGHT_LOSS' => 'Weight Loss',
        'MAINTENANCE' => 'Maintenance',
        'MUSCLE_GAIN' => 'Muscle Gain',
        'HEALTHY_GROWTH' => 'Healthy Growth',
        'MANAGE_HEALTH' => 'Manage Health',
    ];

    /** Age below which a member with no goal shows "Healthy Growth". */
    public const GROWTH_AGE = 18;

    /** Any supported image is accepted up to this size and stored as a small JPEG. */
    private const PHOTO_MAX_BYTES = 25 * 1024 * 1024;
    /** Longest side of the stored photo, in pixels. */
    private const PHOTO_MAX_SIDE = 1024;
    /** Refuse images that would take too much memory to decode (100 megapixels). */
    private const PHOTO_MAX_PIXELS = 100000000;
    /** HEIC / HEIF file brands (iPhone photos). */
    private const HEIC_BRANDS = ['heic', 'heix', 'hevc', 'hevx', 'heim', 'heis', 'mif1', 'msf1'];
    private const PHOTO_DIR = 'api/writable/uploads/';

    /** Profile columns copied onto the SELF member. */
    private const SELF_COLUMNS = [
        'date_of_birth', 'dob_estimated', 'gender', 'life_stage', 'weight_kg', 'height_cm',
        'activity_level', 'fitness_goal', 'food_preference',
    ];

    /**
     * The whole planner: every member with their protein target + BMI + protein
     * eaten on $date (default today), the family goal and the family's total eaten.
     */
    public static function summary(string $userId, ?string $date = null): array
    {
        $date = $date ?: Dates::todayIst();
        self::syncProtein($userId); // also rolls the stored columns over to a new day
        $eaten = self::consumedByDate($userId, $date);          // [memberId => grams]

        $rows = Db::rows(
            "SELECT * FROM nutrition_family_member WHERE user_id = ? AND deleted_at IS NULL
             ORDER BY relation = 'SELF' DESC, id",
            [$userId]
        );
        $members = array_map(function ($r) use ($eaten) {
            return self::present($r, $eaten[(int) $r['id']] ?? 0);
        }, $rows);

        $familyProtein = 0.0;   // sum of members' targets
        $familyEaten = 0.0;     // sum of members' eaten today
        foreach ($members as $m) {
            $familyProtein += (float) ($m['dailyProtein'] ?? 0);
            $familyEaten += (float) ($m['consumedProtein'] ?? 0);
        }
        $familyProtein = self::grams($familyProtein);
        $familyEaten = self::grams($familyEaten);

        $setting = Db::row('SELECT protein_goal FROM nutrition_family_setting WHERE user_id = ?', [$userId]);
        $manual = isset($setting['protein_goal']) ? self::grams((float) Db::num($setting['protein_goal'])) : null;
        $goal = $manual ?? $familyProtein;

        return [
            'date' => $date,
            'members' => $members,
            'memberCount' => count($members),
            'familyProtein' => $familyProtein,                 // sum of members' targets
            'familyConsumed' => $familyEaten,                  // sum of members' eaten on $date
            'proteinGoal' => $goal,
            'goalIsManual' => $manual !== null,
            'percent' => $goal > 0 ? (int) round($familyEaten * 100 / $goal) : 0,
        ];
    }

    /**
     * The Family Protein Planner screen in one call: the same fields as the
     * family list (summary card, member cards, family goal card) plus the
     * goal card's subtitle and the Recommended Protein Packs row.
     */
    public static function planner(string $userId, ?string $date = null): array
    {
        $s = self::summary($userId, $date);
        return $s + [
            'proteinGoalBasis' => $s['goalIsManual'] ? 'Your custom goal' : 'Based on age, weight & life stage',
            'recommendedPacks' => FamilyPacks::forPlanner(),
        ];
    }

    /**
     * Saves an uploaded photo for a member and returns the member (photo in
     * imagePath). Any common image is accepted (JPG, PNG, WebP, GIF, BMP, and
     * HEIC where the server can read it) up to 25 MB. It is re-saved as a JPEG
     * of at most 1024 px, rotated upright and without EXIF data (GPS location).
     * A previous photo is deleted.
     * @param \CodeIgniter\HTTP\Files\UploadedFile|null $file
     */
    public static function setPhoto(string $userId, int $id, $file): array
    {
        $row = self::row($userId, $id);
        $maxBytes = self::photoMaxBytes();
        if ($file && in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) throw self::photoTooLarge($maxBytes);
        if (!$file || !$file->isValid()) throw ApiError::field('photo', 'REQUIRED', 'is required (multipart field "photo")');
        if ($file->getSize() > $maxBytes) throw self::photoTooLarge($maxBytes);

        $folder = 'family/' . preg_replace('/\D/', '', $userId);
        $dir = WRITEPATH . 'uploads/' . $folder;
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('Could not create the photo folder');
        }
        $name = $id . '-' . bin2hex(random_bytes(6)) . '.jpg';

        // Judge the bytes, not the name or type the client claims.
        $error = self::normalizePhoto($file->getTempName(), $dir . DIRECTORY_SEPARATOR . $name);
        if ($error === 'TOO_LARGE') throw ApiError::field('photo', 'TOO_LARGE', 'has too many pixels; choose a smaller photo');
        if ($error === 'INVALID_TYPE') throw ApiError::field('photo', 'INVALID_TYPE', 'must be an image (JPG, PNG, WebP, GIF, BMP or HEIC)');
        if ($error === 'UNSUPPORTED') throw ApiError::field('photo', 'INVALID_TYPE', 'this image format cannot be read by the server; use a JPG or PNG');
        if ($error !== null) throw new \RuntimeException('Could not save the photo');

        self::writeRow($userId, $id, ['photo_path' => self::PHOTO_DIR . $folder . '/' . $name]);
        self::deletePhotoFile($row['photo_path'] ?? null);
        return self::presentToday($userId, $id);
    }

    /** 25 MB, or less when PHP's upload_max_filesize is lower. */
    private static function photoMaxBytes(): int
    {
        $ini = trim((string) ini_get('upload_max_filesize'));
        $bytes = (int) $ini;
        $unit = strtoupper(substr($ini, -1));
        if ($unit === 'G') $bytes *= 1024 ** 3;
        elseif ($unit === 'M') $bytes *= 1024 ** 2;
        elseif ($unit === 'K') $bytes *= 1024;
        return $bytes > 0 ? min(self::PHOTO_MAX_BYTES, $bytes) : self::PHOTO_MAX_BYTES;
    }

    private static function photoTooLarge(int $maxBytes): ApiError
    {
        $mb = rtrim(rtrim(number_format($maxBytes / 1048576, 1), '0'), '.');
        return ApiError::validation([[
            'field' => 'photo',
            'code' => 'TOO_LARGE',
            'message' => "Choose a photo under $mb MB.",
            'legacy' => "photo must be $mb MB or smaller",
        ]]);
    }

    /** The image kind from the file's first bytes, or null when it is not a supported image. */
    private static function sniffImage(string $path): ?string
    {
        $h = @file_get_contents($path, false, null, 0, 16);
        if ($h === false || strlen($h) < 12) return null;
        if (substr($h, 0, 3) === "\xFF\xD8\xFF") return 'jpeg';
        if (substr($h, 0, 8) === "\x89PNG\r\n\x1a\n") return 'png';
        if (substr($h, 0, 4) === 'RIFF' && substr($h, 8, 4) === 'WEBP') return 'webp';
        if (substr($h, 0, 4) === 'GIF8') return 'gif';
        if (substr($h, 0, 2) === 'BM') return 'bmp';
        if (substr($h, 4, 4) === 'ftyp' && in_array(substr($h, 8, 4), self::HEIC_BRANDS, true)) return 'heic';
        return null;
    }

    /**
     * Re-saves any supported image as a JPEG of at most PHOTO_MAX_SIDE px.
     * Returns null on success, else an error code (INVALID_TYPE, TOO_LARGE,
     * UNSUPPORTED, FAILED).
     */
    private static function normalizePhoto(string $src, string $dest): ?string
    {
        $kind = self::sniffImage($src);
        if ($kind === null) return 'INVALID_TYPE';

        if ($kind !== 'heic') {
            $result = self::normalizeWithGd($src, $dest, $kind);
            if ($result !== 'UNSUPPORTED') return $result;
        }
        // HEIC, or a format GD could not read: Imagick, when the server has it.
        return self::normalizeWithImagick($src, $dest);
    }

    private static function normalizeWithGd(string $src, string $dest, string $kind): ?string
    {
        if (!function_exists('imagecreatefromstring')) return 'UNSUPPORTED';
        $info = @getimagesize($src);
        if (!$info) return 'UNSUPPORTED';
        if ($info[0] * $info[1] > self::PHOTO_MAX_PIXELS) return 'TOO_LARGE';

        $img = @imagecreatefromstring((string) file_get_contents($src));
        if (!$img) return 'UNSUPPORTED';

        // Phone photos carry their rotation in EXIF; turn them upright.
        if ($kind === 'jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data($src);
            $angle = [3 => 180, 6 => -90, 8 => 90][$exif['Orientation'] ?? 1] ?? 0;
            if ($angle) {
                $rotated = imagerotate($img, $angle, 0);
                if ($rotated) {
                    imagedestroy($img);
                    $img = $rotated;
                }
            }
        }

        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1, self::PHOTO_MAX_SIDE / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $out = imagecreatetruecolor($nw, $nh);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));   // PNG/GIF transparency -> white
        imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        $ok = imagejpeg($out, $dest, 85);
        imagedestroy($img);
        imagedestroy($out);
        return $ok ? null : 'FAILED';
    }

    private static function normalizeWithImagick(string $src, string $dest): ?string
    {
        if (!class_exists('Imagick')) return 'UNSUPPORTED';
        try {
            $im = new \Imagick();
            $im->readImage($src . '[0]');
            $im->setImageBackgroundColor('white');
            $im = $im->mergeImageLayers(\Imagick::LAYERMETHOD_FLATTEN);
            switch ($im->getImageOrientation()) {
                case \Imagick::ORIENTATION_BOTTOMRIGHT: $im->rotateImage('#fff', 180); break;
                case \Imagick::ORIENTATION_RIGHTTOP:    $im->rotateImage('#fff', 90); break;
                case \Imagick::ORIENTATION_LEFTBOTTOM:  $im->rotateImage('#fff', -90); break;
            }
            if (max($im->getImageWidth(), $im->getImageHeight()) > self::PHOTO_MAX_SIDE) {
                $im->thumbnailImage(self::PHOTO_MAX_SIDE, self::PHOTO_MAX_SIDE, true);
            }
            $im->setImageFormat('jpeg');
            $im->setImageCompressionQuality(85);
            $im->stripImage();
            $ok = $im->writeImage($dest);
            $im->clear();
            return $ok ? null : 'FAILED';
        } catch (\Throwable $e) {
            return 'UNSUPPORTED';
        }
    }

    /**
     * A member's stored photo for the signed-link route: the stored path (what
     * the link signs) and the file on disk, or null. Any user's member: the
     * caller checks the signature, which only this API hands to the owner.
     */
    public static function storedPhoto(int $memberId): ?array
    {
        $row = Db::row('SELECT photo_path FROM nutrition_family_member WHERE id = ? AND deleted_at IS NULL', [$memberId]);
        $path = $row['photo_path'] ?? null;
        if (!$path || strpos($path, self::PHOTO_DIR . 'family/') !== 0) return null;
        $base = realpath(WRITEPATH . 'uploads/family');
        $file = realpath(WRITEPATH . 'uploads/' . substr($path, strlen(self::PHOTO_DIR)));
        if (!$base || !$file || strpos($file, $base . DIRECTORY_SEPARATOR) !== 0 || !is_file($file)) return null;
        return ['path' => $path, 'file' => $file];
    }

    /** Removes a member's photo; the app falls back to its default avatar. */
    public static function removePhoto(string $userId, int $id): array
    {
        $row = self::row($userId, $id);
        self::writeRow($userId, $id, ['photo_path' => null]);
        self::deletePhotoFile($row['photo_path'] ?? null);
        return self::presentToday($userId, $id);
    }

    /** Deletes a stored member photo; only files inside uploads/family are touched. */
    private static function deletePhotoFile(?string $path): void
    {
        if (!$path || strpos($path, self::PHOTO_DIR . 'family/') !== 0) return;
        $base = realpath(WRITEPATH . 'uploads/family');
        $file = realpath(WRITEPATH . 'uploads/' . substr($path, strlen(self::PHOTO_DIR)));
        if ($base && $file && strpos($file, $base . DIRECTORY_SEPARATOR) === 0) @unlink($file);
    }

    private static function presentToday(string $userId, int $id): array
    {
        self::syncProtein($userId);
        $eaten = self::consumedByDate($userId, Dates::todayIst());
        return self::present(self::row($userId, $id), $eaten[$id] ?? 0);
    }

    /** "Self", "Wife", "Child"… for the card badge. */
    public static function badge(?string $relation, ?string $gender): string
    {
        $female = $gender === 'FEMALE';
        $male = $gender === 'MALE';
        switch ($relation) {
            case 'SELF': return 'Self';
            case 'SPOUSE': return $female ? 'Wife' : ($male ? 'Husband' : 'Spouse');
            case 'CHILD': return 'Child';
            case 'PARENT': return $female ? 'Mother' : ($male ? 'Father' : 'Parent');
            case 'SIBLING': return $female ? 'Sister' : ($male ? 'Brother' : 'Sibling');
            default: return 'Other';
        }
    }

    /**
     * Protein (g) eaten per family member on a date: [memberId => grams].
     * The SELF member gets the user's own log (member_id IS NULL).
     */
    public static function consumedByDate(string $userId, string $date): array
    {
        $rows = Db::rows(
            'SELECT member_id, SUM(protein) AS protein FROM nutrition_food_log
             WHERE user_id = ? AND log_date = ? AND deleted_at IS NULL
             GROUP BY member_id',
            [$userId, $date]
        );
        $out = [];
        $own = 0.0;
        foreach ($rows as $r) {
            $grams = self::grams((float) (Db::num($r['protein']) ?? 0));
            if ($r['member_id'] === null) $own = $grams;
            else $out[(int) $r['member_id']] = $grams;
        }
        $selfId = self::selfId($userId);
        if ($selfId !== null) $out[$selfId] = self::grams(($out[$selfId] ?? 0) + $own);
        return $out;
    }

    /**
     * Protein eaten by each member over a period ending on $date: today, this week
     * (Monday to $date) or this month (the 1st to $date). The goal is the daily goal
     * times the days of the period so far. Family Protein Log screen.
     */
    public static function periodProgress(string $userId, string $period, ?string $date = null): array
    {
        $end = $date ?: Dates::todayIst();
        $dt = new \DateTimeImmutable($end);
        $start = $period === 'week' ? $dt->modify('monday this week')->format('Y-m-d')
            : ($period === 'month' ? $dt->format('Y-m-01') : $end);
        $days = (int) $dt->diff(new \DateTimeImmutable($start))->days + 1;

        $rows = Db::rows(
            "SELECT * FROM nutrition_family_member WHERE user_id = ? AND deleted_at IS NULL ORDER BY relation = 'SELF' DESC, id",
            [$userId]
        );
        $sums = Db::rows(
            'SELECT member_id, SUM(protein) AS protein FROM nutrition_food_log
             WHERE user_id = ? AND log_date BETWEEN ? AND ? AND deleted_at IS NULL GROUP BY member_id',
            [$userId, $start, $end]
        );
        $eaten = [];
        $own = 0.0;
        foreach ($sums as $r) {
            if ($r['member_id'] === null) $own = (float) (Db::num($r['protein']) ?? 0);
            else $eaten[(int) $r['member_id']] = (float) (Db::num($r['protein']) ?? 0);
        }
        $selfId = self::selfId($userId);
        if ($selfId !== null) $eaten[$selfId] = ($eaten[$selfId] ?? 0) + $own;

        $members = [];
        $familyEaten = 0.0;
        $familyGoal = 0.0;
        foreach ($rows as $r) {
            $m = self::present($r, 0);
            $consumed = (float) ($eaten[(int) $r['id']] ?? 0);
            $daily = (float) ($m['dailyProtein'] ?? 0);
            $goal = self::grams($daily * $days);
            $familyEaten += $consumed;
            $familyGoal += $goal;
            $members[] = [
                'memberId' => $m['id'],
                'name' => $m['name'],
                'badge' => $m['badge'] ?? null,
                'imagePath' => $m['imagePath'] ?? null,
                'consumedProtein' => self::grams($consumed),
                'dailyProtein' => $daily,
                'goalProtein' => $goal,
                'percent' => $goal > 0 ? (int) round($consumed * 100 / $goal) : 0,
            ];
        }
        return [
            'period' => $period,
            'startDate' => $start,
            'endDate' => $end,
            'days' => $days,
            'familyConsumed' => self::grams($familyEaten),
            'familyGoal' => self::grams($familyGoal),
            'percent' => $familyGoal > 0 ? (int) round($familyEaten * 100 / $familyGoal) : 0,
            'members' => $members,
        ];
    }

    /**
     * Stores today's total / consumed / remaining protein on each member row. The food
     * log stays the source: these columns are rewritten from it after every change.
     * A failure (e.g. the columns' migration not run) never blocks the request.
     */
    public static function syncProtein(string $userId): void
    {
        try {
            $today = Dates::todayIst();
            $eaten = self::consumedByDate($userId, $today);
            $rows = Db::rows('SELECT * FROM nutrition_family_member WHERE user_id = ? AND deleted_at IS NULL', [$userId]);
            foreach ($rows as $r) {
                $m = self::present($r, $eaten[(int) $r['id']] ?? 0);
                Db::exec(
                    'UPDATE nutrition_family_member SET total_protein = ?, consumed_protein = ?, remaining_protein = ?, protein_date = ? WHERE id = ?',
                    [$m['dailyProtein'] ?? null, $m['consumedProtein'], $m['remainingProtein'], $today, $r['id']]
                );
            }
        } catch (\Throwable $e) {
            log_message('error', 'Family protein columns not updated: ' . $e->getMessage());
        }
    }

    /** The user's SELF member id, or null when they have none yet. */
    public static function selfId(string $userId): ?int
    {
        $row = Db::row(
            "SELECT id FROM nutrition_family_member WHERE user_id = ? AND relation = 'SELF' AND deleted_at IS NULL ORDER BY id LIMIT 1",
            [$userId]
        );
        return $row ? (int) $row['id'] : null;
    }

    /**
     * Copies the user's body profile onto their SELF member, creating it when
     * missing. Needs a birth date and gender (member rows require both);
     * returns the SELF member id, or null when the profile isn't far enough yet.
     */
    public static function syncSelf(string $userId): ?int
    {
        $selfId = self::selfId($userId);
        $p = Db::row('SELECT * FROM nutrition_user_profile WHERE user_id = ?', [$userId]);
        if (!$p || !$p['date_of_birth'] || !$p['gender']) return $selfId;

        $row = array_intersect_key($p, array_flip(self::SELF_COLUMNS));
        $now = Db::now();
        if ($selfId !== null) {
            Db::conn()->table('nutrition_family_member')->where('id', $selfId)->update($row + ['updated_at' => $now]);
            return $selfId;
        }
        $account = Db::row('SELECT name FROM user WHERE id = ?', [$userId]);
        $name = trim((string) ($account['name'] ?? ''));
        try {
            $id = Db::insert('nutrition_family_member', $row + [
                'user_id' => $userId,
                'name' => mb_substr($name !== '' ? $name : 'Me', 0, 100),
                'relation' => 'SELF',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } catch (\Throwable $e) {
            // Two first saves at once: the unique self_key lets only one SELF row in.
            if (stripos($e->getMessage(), 'Duplicate') === false) throw $e;
            $id = 0;
        }
        if ($id > 0) return $id;
        // The other request created it: use that row, with this save's values.
        $selfId = self::selfId($userId);
        if ($selfId === null) throw new \RuntimeException('Could not create the SELF family member');
        Db::conn()->table('nutrition_family_member')->where('id', $selfId)->update($row + ['updated_at' => $now]);
        return $selfId;
    }

    /** Throws if $memberId is not one of this user's active members. */
    public static function assertOwns(string $userId, int $memberId): void
    {
        self::row($userId, $memberId);
    }

    /** The member's progress on a date, for the ring after a food log. */
    public static function progress(string $userId, int $memberId, string $date): array
    {
        $eaten = self::consumedByDate($userId, $date);
        $m = self::present(self::row($userId, $memberId), $eaten[$memberId] ?? 0);
        return [
            'memberId' => $m['id'],
            'name' => $m['name'],
            'dailyProtein' => $m['dailyProtein'],
            'consumedProtein' => $m['consumedProtein'],
            'remainingProtein' => $m['remainingProtein'],
            'percent' => $m['percent'],
        ];
    }

    public static function create(string $userId, array $dto): array
    {
        if (($dto['relation'] ?? null) === 'SELF') {
            // Adding yourself is the same as saving your profile.
            if (self::selfId($userId) !== null) throw self::selfExists();
            if (($dto['fitnessGoal'] ?? null) === 'HEALTHY_GROWTH') throw self::growthOnSelf();
            $selfId = Db::transaction(function () use ($userId, $dto) {
                $saved = UserProfiles::save($userId, array_intersect_key($dto, UserProfiles::COLUMNS));
                self::writeRow($userId, $saved['selfMemberId'], array_diff_key(self::toRow($dto), array_flip(self::SELF_COLUMNS)));
                return $saved['selfMemberId'];
            });
            return self::present(self::row($userId, $selfId), self::consumedByDate($userId, Dates::todayIst())[$selfId] ?? 0);
        }
        self::assertFits(self::toRow($dto));
        $now = Db::now();
        $id = Db::insert('nutrition_family_member', self::toRow($dto) + [
            'user_id' => $userId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        return self::present(self::row($userId, $id));
    }

    public static function update(string $userId, int $id, array $dto): array
    {
        $current = self::row($userId, $id); // 404 if it isn't this user's member
        $row = self::toRow($dto);
        $isSelf = $current['relation'] === 'SELF';
        $becomesSelf = !$isSelf && ($dto['relation'] ?? null) === 'SELF';
        if ($isSelf && isset($dto['relation']) && $dto['relation'] !== 'SELF') {
            throw ApiError::field('relation', 'SELF_LOCKED', 'of the SELF member cannot change');
        }
        if ($becomesSelf && self::selfId($userId) !== null) throw self::selfExists();
        if (($isSelf || $becomesSelf) && ($dto['fitnessGoal'] ?? null) === 'HEALTHY_GROWTH') throw self::growthOnSelf();

        if ($isSelf || $becomesSelf) {
            // One person, one record: body fields go to the profile, which re-syncs this row.
            // All in one transaction, so a rejected profile leaves the member as it was.
            Db::transaction(function () use ($userId, $id, $current, $row, $dto, $becomesSelf) {
                if ($becomesSelf) self::writeRow($userId, $id, ['relation' => 'SELF']);
                $merged = array_merge($current, $row);
                $profile = [];
                foreach (UserProfiles::COLUMNS as $field => $column) {
                    if ($becomesSelf ? array_key_exists($column, $merged) : array_key_exists($field, $dto)) {
                        $profile[$field] = $merged[$column];
                    }
                }
                UserProfiles::save($userId, $profile);
                self::writeRow($userId, $id, array_diff_key($row, array_flip(self::SELF_COLUMNS) + ['relation' => 1]));
            });
        } else {
            // A PATCH may change one field of a pair (weight/height, life stage/gender); check what it leaves behind.
            self::assertFits(array_merge($current, $row));
            self::writeRow($userId, $id, $row);
        }
        $eaten = self::consumedByDate($userId, Dates::todayIst());
        return self::present(self::row($userId, $id), $eaten[$id] ?? 0);
    }

    /** Soft delete, like the rest of the nutrition tables. The user's own SELF row stays. */
    public static function remove(string $userId, int $id): void
    {
        $row = self::row($userId, $id);
        if ($row['relation'] === 'SELF') {
            throw ApiError::conflict("You can't remove yourself from the family.", 'SELF_NOT_REMOVABLE');
        }
        Db::exec(
            'UPDATE nutrition_family_member SET deleted_at = ?, photo_path = NULL WHERE id = ? AND user_id = ? AND deleted_at IS NULL',
            [Db::now(), $id, $userId]
        );
        self::deletePhotoFile($row['photo_path'] ?? null);
    }

    /** The custom daily protein set on the user's own SELF entry, or null. */
    public static function selfOverride(string $userId): ?float
    {
        $row = Db::row(
            "SELECT protein_goal_override FROM nutrition_family_member
             WHERE user_id = ? AND relation = 'SELF' AND deleted_at IS NULL ORDER BY id LIMIT 1",
            [$userId]
        );
        return isset($row['protein_goal_override']) ? self::grams((float) Db::num($row['protein_goal_override'])) : null;
    }

    /**
     * Protein grams as exact values: never rounded to whole grams. Rounding to 2
     * decimals only clears float noise (0.1 + 0.2 = 0.30000000000000004).
     */
    private static function grams(float $value): float
    {
        return Js::roundTo($value, 2);
    }

    /** Set or clear the manual family protein goal. */
    public static function setGoal(string $userId, ?float $goal): array
    {
        $now = Db::now();
        if (Db::row('SELECT user_id FROM nutrition_family_setting WHERE user_id = ?', [$userId])) {
            Db::conn()->table('nutrition_family_setting')->where('user_id', $userId)
                ->update(['protein_goal' => $goal, 'updated_at' => $now]);
        } else {
            Db::insert('nutrition_family_setting', [
                'user_id' => $userId, 'protein_goal' => $goal, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        return self::summary($userId);
    }

    private static function selfExists(): ApiError
    {
        return ApiError::field('relation', 'SELF_EXISTS', 'SELF already exists for this user');
    }

    /** The profile's goal drives calorie targets, which have no HEALTHY_GROWTH. */
    private static function growthOnSelf(): ApiError
    {
        return ApiError::field('fitnessGoal', 'GOAL_NOT_FOR_SELF', 'HEALTHY_GROWTH is for children, not your own profile');
    }

    private static function writeRow(string $userId, int $id, array $row): void
    {
        if (!$row) return;
        Db::conn()->table('nutrition_family_member')
            ->where('id', $id)->where('user_id', $userId)
            ->update($row + ['updated_at' => Db::now()]);
    }

    /** One member row -> this user's member, or 404. */
    private static function row(string $userId, int $id): array
    {
        $row = Db::row(
            'SELECT * FROM nutrition_family_member WHERE id = ? AND user_id = ? AND deleted_at IS NULL',
            [$id, $userId]
        );
        if (!$row) throw ApiError::notFound("Family member $id not found");
        return $row;
    }

    /** 400 when a member row's age, gender, life stage, weight and height don't fit together. */
    private static function assertFits(array $r): void
    {
        $dob = $r['date_of_birth'] ?? null;
        $problems = ProteinCalculator::personProblems(
            $dob ? Dates::ageOn($dob) : null,
            $r['gender'] ?? null,
            $r['life_stage'] ?? null,
            Db::num($r['weight_kg'] ?? null),
            Db::num($r['height_cm'] ?? null)
        );
        if ($problems) throw ApiError::validation($problems);
    }

    /** Validated DTO (camelCase) -> DB columns (snake_case). */
    private static function toRow(array $dto): array
    {
        $row = [];
        foreach ($dto as $field => $value) {
            if (isset(self::COLUMNS[$field])) $row[self::COLUMNS[$field]] = $value;
        }
        return $row;
    }

    /**
     * A person's protein worked out from their details without saving them (a guest
     * who is not logged in): the same calculation a saved member gets, id 0.
     */
    public static function preview(array $fields, string $relation): array
    {
        return self::present(self::toRow($fields) + ['id' => 0, 'relation' => $relation], 0);
    }

    /** DB row -> API shape with the member's computed protein, BMI and today's intake. */
    private static function present(array $r, float $consumed = 0): array
    {
        $dob = $r['date_of_birth'] ?? null;
        $age = $dob ? Dates::ageOn($dob) : null;
        $weightKg = Db::num($r['weight_kg'] ?? null);
        $heightCm = Db::num($r['height_cm'] ?? null);
        $override = isset($r['protein_goal_override']) ? Db::num($r['protein_goal_override']) : null;

        $gender = $r['gender'] ?? null;
        // Card label; no goal set: kids show "Healthy Growth", adults the default MAINTENANCE.
        $goal = $r['fitness_goal'] ?? null;
        if ($goal === null && $age !== null) $goal = $age < self::GROWTH_AGE ? 'HEALTHY_GROWTH' : 'MAINTENANCE';
        $genderLabel = ['MALE' => 'Male', 'FEMALE' => 'Female', 'OTHER' => 'Other'][$gender] ?? null;

        $out = [
            'id' => (int) $r['id'],
            'name' => $r['name'] ?? null,
            'relation' => $r['relation'] ?? null,
            'isSelf' => ($r['relation'] ?? null) === 'SELF',
            'badge' => self::badge($r['relation'] ?? null, $gender),
            // A signed link that expires (PhotoUrls), never the stored file's path.
            'imagePath' => PhotoUrls::forMember((int) $r['id'], $r['photo_path'] ?? null),
            'subtitle' => implode(' • ', array_filter([$age !== null ? "$age yrs" : null, $genderLabel])),
            'goalLabel' => $goal !== null ? self::GOAL_LABELS[$goal] ?? null : null,
            'dateOfBirth' => $dob,
            'dobEstimated' => !empty($r['dob_estimated']),
            'age' => $age,
            'gender' => $r['gender'] ?? null,
            'weightKg' => $weightKg,
            'heightCm' => $heightCm,
            'activityLevel' => $r['activity_level'] ?? null,
            'fitnessGoal' => $r['fitness_goal'] ?? null,
            'foodPreference' => $r['food_preference'] ?? null,
            'proteinGoalOverride' => $override,
        ];

        // Need age, weight and height to compute anything.
        if ($age !== null && $weightKg && $heightCm) {
            $calc = ProteinCalculator::forPerson($age, $r['life_stage'] ?? null, $r['gender'] ?? null, $weightKg, $heightCm);
            $out['category'] = $calc['category'];
            $out['computedProtein'] = $calc['dailyProtein'];                 // DRI value
            $out['dailyProtein'] = $override !== null ? self::grams((float) $override) : $calc['dailyProtein'];
            $out['proteinBasis'] = $override !== null ? 'MANUAL' : 'DRI';
            $out['proteinPerKg'] = $calc['proteinPerKg'];
            $out['bmi'] = $calc['bmi'];
            $out['bmiCategory'] = $calc['bmiCategory'];
            $out['bmiCategoryCode'] = $calc['bmiCategoryCode'];
            $out['bmiIsAdultScale'] = $calc['bmiIsAdultScale'];
            $out['bmiAdvisory'] = $calc['bmiAdvisory'];
        } else {
            $out['category'] = ProteinCalculator::categoryOf($r['life_stage'] ?? null, $age);
            $out['computedProtein'] = null;
            $out['dailyProtein'] = $override !== null ? self::grams((float) $override) : null;
            $out['proteinBasis'] = $override !== null ? 'MANUAL' : null;
        }

        // Today's intake for this member.
        $target = $out['dailyProtein'];
        $out['totalProtein'] = $target;
        $out['consumedProtein'] = self::grams($consumed);
        $out['remainingProtein'] = $target !== null ? self::grams(max(0, $target - $consumed)) : null;
        $out['percent'] = $target ? (int) round($consumed * 100 / $target) : 0;
        return $out;
    }
}