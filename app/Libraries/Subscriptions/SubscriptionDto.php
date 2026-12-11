<?php

namespace App\Libraries\Subscriptions;

use App\Libraries\Nutrition\ApiError;
use App\Libraries\Nutrition\Input;

/**
 * Request bodies and query strings of the subscription API. Unknown fields
 * are refused (a typo never goes unnoticed) and every problem is reported
 * with its field, in the API's usual `errors` list.
 */
class SubscriptionDto
{
    public const STATUSES = ['PENDING_PAYMENT', 'PENDING_ACCEPTANCE', 'ACTIVE', 'PAUSED', 'CANCELLED', 'COMPLETED'];
    public const SCHEDULE_TYPES = ['EVERY_DAY', 'ALTERNATE_DAYS', 'SELECTED_DAYS'];
    public const DELIVERY_STATUSES = ['SCHEDULED', 'CONFIRMED', 'OUT_FOR_DELIVERY', 'DELIVERED', 'SKIPPED', 'CANCELLED', 'FAILED'];
    public const PAYMENT_METHODS = ['COD', 'PREPAID'];
    private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/Di';

    private static function config(): \Config\Subscription
    {
        return config('Subscription');
    }

    public static function isUuid($id): bool
    {
        return is_string($id) && preg_match(self::UUID, strtolower($id)) === 1;
    }

    /** A subscription id from the URL (404 when it can't be one). */
    public static function id($id): string
    {
        if (!self::isUuid($id)) throw ApiError::notFound('Subscription not found');
        return strtolower($id);
    }

    /**
     * POST /subscriptions and /subscriptions/preview: a prepaid plan.
     * scheduleType EVERY_DAY | ALTERNATE_DAYS | SELECTED_DAYS (with
     * deliveryDays); planDeliveries one of the plan sizes (7, 15, 30 by default).
     */
    public static function create($body): array
    {
        $in = new Input($body);
        $in->rejectUnknown(['items', 'startDate', 'scheduleType', 'deliveryDays', 'planDeliveries', 'deliveryTimeSlotId', 'deliveryAddressId']);
        $out = [
            'items' => self::items($in, true),
            'startDate' => self::day($in, 'startDate', true),
        ] + self::schedule($in, true) + [
            'planDeliveries' => self::planSize($in),
            'deliveryTimeSlotId' => self::uuid($in, 'deliveryTimeSlotId', true),
            'deliveryAddressId' => $in->int('deliveryAddressId', ['required' => true, 'positive' => true]),
        ];
        self::done($in);
        return $out;
    }

    /** POST /subscriptions/:id/payment/confirm { razorpayOrderId?, razorpayPaymentId?, razorpaySignature? } */
    public static function confirmPayment($body): array
    {
        $in = new Input($body ?? []);
        $in->rejectUnknown(['razorpayOrderId', 'razorpayPaymentId', 'razorpaySignature']);
        $id = ['max' => 100, 'pattern' => '/^[A-Za-z0-9_]+$/D', 'patternMessage' => 'must be the id Razorpay returned'];
        $out = [
            'razorpayOrderId' => $in->string('razorpayOrderId', $id),
            'razorpayPaymentId' => $in->string('razorpayPaymentId', $id),
            'razorpaySignature' => $in->string('razorpaySignature', ['max' => 200, 'pattern' => '/^[a-f0-9]+$/D', 'patternMessage' => 'must be the signature Razorpay returned']),
        ];
        if ($in->sent('razorpayPaymentId') !== $in->sent('razorpaySignature')) {
            $in->fail($in->sent('razorpayPaymentId') ? 'razorpaySignature' : 'razorpayPaymentId', 'send razorpayPaymentId and razorpaySignature together', 'REQUIRED');
        }
        self::done($in);
        return $out;
    }

    /**
     * scheduleType + deliveryDays → ['scheduleType', 'deliveryDays' (stored
     * weekdays)]. EVERY_DAY and ALTERNATE_DAYS keep all seven days; only
     * SELECTED_DAYS takes deliveryDays. deliveryDays alone means SELECTED_DAYS.
     * On update ($required false) both may be left out: [].
     */
    private static function schedule(Input $in, bool $required): array
    {
        $sentType = $in->sent('scheduleType');
        $sentDays = $in->sent('deliveryDays');
        if (!$required && !$sentType && !$sentDays) return [];
        $type = $in->oneOf('scheduleType', self::SCHEDULE_TYPES) ?? ($sentDays ? 'SELECTED_DAYS' : 'EVERY_DAY');
        if ($type === 'SELECTED_DAYS') {
            $days = self::weekdays($in, true);
        } else {
            if ($sentDays) $in->fail('deliveryDays', 'is only used with scheduleType SELECTED_DAYS', 'NOT_ALLOWED');
            $days = [0, 1, 2, 3, 4, 5, 6];
        }
        return ['scheduleType' => $type, 'deliveryDays' => $days];
    }

    private static function planSize(Input $in): ?int
    {
        $sizes = self::config()->planSizes();
        $n = $in->int('planDeliveries', ['required' => true, 'positive' => true]);
        if ($n !== null && !in_array($n, $sizes, true)) {
            $in->fail('planDeliveries', 'must be one of ' . implode(', ', $sizes), 'INVALID_OPTION');
            return null;
        }
        return $n;
    }

    /** PUT /subscriptions/:id: only the fields sent change. */
    public static function update($body): array
    {
        $in = new Input($body);
        $in->rejectUnknown(['items', 'startDate', 'endDate', 'scheduleType', 'deliveryDays', 'deliveryTimeSlotId', 'deliveryAddressId']);
        $out = [];
        if ($in->sent('items')) $out['items'] = self::items($in, true);
        $out += self::schedule($in, false);
        if ($in->sent('deliveryTimeSlotId')) $out['deliveryTimeSlotId'] = self::uuid($in, 'deliveryTimeSlotId', true);
        if ($in->sent('deliveryAddressId')) $out['deliveryAddressId'] = $in->int('deliveryAddressId', ['required' => true, 'positive' => true]);
        if ($in->sent('startDate')) $out['startDate'] = self::day($in, 'startDate', true);
        if ($in->sent('endDate')) $out['endDate'] = self::day($in, 'endDate', true);
        if (!empty($out['startDate']) && !empty($out['endDate']) && $out['endDate'] < $out['startDate']) {
            $in->fail('endDate', 'must be on or after startDate', 'INVALID_RANGE');
        }
        self::done($in);
        if (!$out) throw ApiError::badRequest('Send at least one field to change: startDate, scheduleType, deliveryDays, deliveryTimeSlotId or deliveryAddressId', null, 'NO_FIELDS');
        return $out;
    }

    /** PATCH /subscriptions/:id/pause { pauseStart?, pauseEnd? } (no end = until resumed). There is no pause reason: nothing would store it. */
    public static function pause($body): array
    {
        $in = new Input($body);
        $in->rejectUnknown(['pauseStart', 'pauseEnd']);
        $out = [
            'pauseStart' => self::day($in, 'pauseStart', false),
            'pauseEnd' => self::day($in, 'pauseEnd', false),
        ];
        if ($out['pauseStart'] && $out['pauseEnd'] && $out['pauseEnd'] < $out['pauseStart']) {
            $in->fail('pauseEnd', 'must be on or after pauseStart', 'INVALID_RANGE');
        }
        self::done($in);
        return $out;
    }

    /** POST /subscriptions/:id/skip and /unskip { deliveryDate, reason? }. */
    public static function skip($body, bool $withReason = true): array
    {
        $in = new Input($body);
        $in->rejectUnknown($withReason ? ['deliveryDate', 'reason'] : ['deliveryDate']);
        $out = ['deliveryDate' => self::day($in, 'deliveryDate', true), 'reason' => $withReason ? self::reason($in) : null];
        self::done($in);
        return $out;
    }

    /** PATCH /subscriptions/:id/cancel { reason? }. */
    public static function cancel($body): ?string
    {
        $in = new Input($body);
        $in->rejectUnknown(['reason']);
        $reason = self::reason($in);
        self::done($in);
        return $reason;
    }

    /** GET /subscriptions/my?status=&page=&limit= */
    public static function listQuery(array $query): array
    {
        $in = new Input($query);
        $in->rejectUnknown(['status', 'page', 'limit']);
        $out = ['status' => $in->oneOf('status', self::STATUSES)] + self::page($in, 10, 50);
        self::done($in);
        return $out;
    }

    /** GET /subscriptions/:id/deliveries?from=&to=&status=&page=&limit= */
    public static function deliveriesQuery(array $query, string $today): array
    {
        $in = new Input($query);
        $in->rejectUnknown(['from', 'to', 'status', 'page', 'limit']);
        $from = self::day($in, 'from', false) ?? $today;
        $max = (int) self::config()->maxRangeDays;
        $to = self::day($in, 'to', false) ?? Schedule::addDays($from, 29);
        if ($to < $from) $in->fail('to', 'must be on or after from', 'INVALID_RANGE');
        elseif ($to > Schedule::addDays($from, $max - 1)) $in->fail('to', "must be within $max days of from", 'OUT_OF_RANGE');
        $out = ['from' => $from, 'to' => $to, 'status' => $in->oneOf('status', self::DELIVERY_STATUSES)] + self::page($in, 20, 100);
        self::done($in);
        return $out;
    }

    /**
     * GET /subscriptions/:id/calendar?startDate=&endDate= or ?month=YYYY-MM
     * (default: this month). Returns ['month' => ?string, 'from' => day, 'to' => day].
     */
    public static function calendarQuery(array $query, string $today): array
    {
        $in = new Input($query);
        $in->rejectUnknown(['month', 'startDate', 'endDate']);
        $month = $in->string('month', ['pattern' => '/^\d{4}-(0[1-9]|1[0-2])$/D', 'patternMessage' => 'must be YYYY-MM']);
        $from = self::day($in, 'startDate', false);
        $to = self::day($in, 'endDate', false);
        $out = null;
        if ($month !== null && ($in->sent('startDate') || $in->sent('endDate'))) {
            $in->fail('month', 'send either month or startDate and endDate, not both', 'CONFLICT');
        } elseif ($in->sent('startDate') || $in->sent('endDate')) {
            $max = (int) self::config()->maxRangeDays;
            if (!$in->sent('startDate')) $in->fail('startDate', 'is required with endDate', 'REQUIRED');
            elseif (!$in->sent('endDate')) $in->fail('endDate', 'is required with startDate', 'REQUIRED');
            elseif ($from !== null && $to !== null) {
                if ($to < $from) $in->fail('endDate', 'must be on or after startDate', 'INVALID_RANGE');
                elseif ($to > Schedule::addDays($from, $max - 1)) $in->fail('endDate', "must be within $max days of startDate", 'OUT_OF_RANGE');
                else $out = ['month' => null, 'from' => $from, 'to' => $to];
            }
        }
        self::done($in);
        if ($out) return $out;
        $month = $month ?? substr($today, 0, 7);
        [$first, $last] = Schedule::month($month);
        return ['month' => $month, 'from' => $first, 'to' => $last];
    }

    /** Admin: GET /subscriptions/admin/deliveries?date=&storeId=&status= */
    public static function adminDeliveries(array $query, string $today): array
    {
        $in = new Input($query);
        $in->rejectUnknown(['date', 'storeId', 'status', 'page', 'limit']);
        $out = [
            'date' => self::day($in, 'date', false) ?? $today,
            'storeId' => $in->int('storeId', ['query' => true, 'positive' => true]),
            'status' => $in->oneOf('status', self::DELIVERY_STATUSES),
        ] + self::page($in, 50, 200);
        self::done($in);
        return $out;
    }

    /** Admin: a time slot; on update ($partial) only the fields sent. */
    public static function timeSlot($body, bool $partial): array
    {
        $in = new Input($body);
        $in->rejectUnknown(['label', 'startTime', 'endTime', 'isActive', 'sortOrder']);
        $time = ['pattern' => '/^([01]\d|2[0-3]):[0-5]\d$/D', 'patternMessage' => 'must be HH:MM (24-hour)'];
        $out = [];
        foreach ([
            'label' => function () use ($in, $partial) { return $in->string('label', ['required' => !$partial, 'notEmpty' => true, 'max' => 50]); },
            'startTime' => function () use ($in, $partial, $time) { return $in->string('startTime', ['required' => !$partial] + $time); },
            'endTime' => function () use ($in, $partial, $time) { return $in->string('endTime', ['required' => !$partial] + $time); },
            'isActive' => function () use ($in) { return $in->bool('isActive'); },
            'sortOrder' => function () use ($in) { return $in->int('sortOrder', ['min' => 0, 'max' => 1000]); },
        ] as $field => $read) {
            if (!$partial || $in->sent($field)) {
                $v = $read();
                if ($in->sent($field)) $out[$field] = $v;
            }
        }
        if (isset($out['startTime'], $out['endTime']) && $out['endTime'] <= $out['startTime']) $in->fail('endTime', 'must be after startTime', 'INVALID_RANGE');
        self::done($in);
        if (!$out) throw ApiError::badRequest('No fields to update', null, 'NO_FIELDS');
        return $out;
    }

    /** Admin: POST /subscriptions/admin/holidays { date, storeId?, reason? } */
    public static function holiday($body): array
    {
        $in = new Input($body);
        $in->rejectUnknown(['date', 'storeId', 'reason']);
        $out = [
            'date' => self::day($in, 'date', true),
            'storeId' => $in->int('storeId', ['min' => 0]) ?? 0,
            'reason' => $in->string('reason', ['max' => 200]) ?? '',
        ];
        self::done($in);
        return $out;
    }

    /** Admin: GET /subscriptions/admin/holidays?from= */
    public static function holidayQuery(array $query, string $today): string
    {
        $in = new Input($query);
        $in->rejectUnknown(['from']);
        $from = self::day($in, 'from', false);
        self::done($in);
        return $from ?? $today;
    }

    // ---------------------------------------------------------------- parts

    /** [{ priceId, quantity, productId? }] — a pack (price id) fixes the product, size and store. */
    private static function items(Input $in, bool $required): ?array
    {
        $max = (int) self::config()->maxItems;
        $list = $in->list('items', ['required' => $required, 'min' => 1, 'max' => $max, 'each' => function ($item) {
            return is_array($item) && $item !== [] && array_keys($item) !== range(0, count($item) - 1) ? null : 'each value must be an object';
        }]);
        if ($list === null) return null;
        $items = [];
        $seen = [];
        foreach ($list as $i => $item) {
            $n = new Input($item, "items.$i.");
            $n->rejectUnknown(['priceId', 'productId', 'quantity']);
            $priceId = $n->int('priceId', ['required' => true, 'positive' => true]);
            $productId = $n->int('productId', ['positive' => true]);
            $quantity = $n->int('quantity', ['required' => true, 'min' => 1, 'max' => (int) self::config()->maxQuantity]);
            if ($priceId !== null && isset($seen[$priceId])) $n->fail('priceId', 'is already in the list; change its quantity instead', 'DUPLICATE');
            $in->merge($n);
            if ($priceId !== null) $seen[$priceId] = true;
            $items[] = ['priceId' => $priceId, 'productId' => $productId, 'quantity' => $quantity];
        }
        return $items;
    }

    /**
     * Weekdays as names, "SUNDAY" to "SATURDAY" (any case), the values every
     * response uses. Numbers 0 (Sunday) to 6 (Saturday) are still accepted.
     * At least one, each once; returned as sorted numbers (the stored day_of_week).
     */
    private static function weekdays(Input $in, bool $required): ?array
    {
        $toNumber = function ($d) {
            if (is_int($d)) return $d >= 0 && $d <= 6 ? $d : null;
            return Schedule::weekdayNumber($d);
        };
        $days = $in->list('deliveryDays', ['required' => $required, 'min' => 1, 'max' => 7, 'each' => function ($d) use ($toNumber) {
            return $toNumber($d) !== null ? null : 'each value must be a weekday: SUNDAY, MONDAY, TUESDAY, WEDNESDAY, THURSDAY, FRIDAY or SATURDAY';
        }]);
        if ($days === null) return null;
        $days = array_map($toNumber, $days);
        if (count(array_unique($days)) !== count($days)) {
            $in->fail('deliveryDays', 'each weekday can be chosen only once', 'DUPLICATE');
            return null;
        }
        sort($days);
        return $days;
    }

    private static function day(Input $in, string $key, bool $required): ?string
    {
        $day = $in->string($key, ['required' => $required, 'pattern' => '/^\d{4}-\d{2}-\d{2}$/D', 'patternMessage' => 'must be YYYY-MM-DD']);
        if ($day !== null && !Schedule::isDay($day)) {
            $in->fail($key, 'is not a valid date', 'INVALID_FORMAT');
            return null;
        }
        return $day;
    }

    private static function uuid(Input $in, string $key, bool $required): ?string
    {
        $v = $in->string($key, ['required' => $required, 'pattern' => self::UUID, 'patternMessage' => 'must be a valid id']);
        return $v === null ? null : strtolower($v);
    }

    private static function reason(Input $in): ?string
    {
        $r = $in->string('reason', ['max' => 500]);
        return $r === null || trim($r) === '' ? null : trim(strip_tags($r));
    }

    private static function page(Input $in, int $default, int $max): array
    {
        return [
            'page' => $in->int('page', ['query' => true, 'min' => 1, 'default' => 1]) ?? 1,
            'limit' => $in->int('limit', ['query' => true, 'min' => 1, 'max' => $max, 'default' => $default]) ?? $default,
        ];
    }

    /**
     * Throws the collected problems with messages a customer can read next to
     * the field ("Choose a quantity from 1 to 50."). Codes, fields and the
     * developer text in `result` stay as they are.
     */
    private static function done(Input $in): void
    {
        if (!$in->errors()) return;
        $problems = array_map(function ($p) {
            $text = self::friendly($p['field'], $p['code']);
            return $text === null ? $p : ['message' => $text] + $p;
        }, $in->errors());
        throw ApiError::validation($problems);
    }

    private static function friendly(string $field, string $code): ?string
    {
        if ($code === 'UNKNOWN_FIELD') return "\"$field\" is not a supported field.";
        $base = preg_replace('/^items\.\d+\./', '', $field);
        $cfg = self::config();
        switch ($base) {
            case 'quantity': return 'Choose a quantity from 1 to ' . (int) $cfg->maxQuantity . '.';
            case 'priceId': return $code === 'DUPLICATE' ? 'This product pack is already in the list; change its quantity instead.' : 'Choose a product pack.';
            case 'productId': return 'Send the product id of the chosen pack, or leave it out.';
            case 'items': return 'Add at least one product (up to ' . (int) $cfg->maxItems . ').';
            case 'deliveryDays':
                if ($code === 'DUPLICATE') return 'Choose each delivery day only once.';
                if ($code === 'NOT_ALLOWED') return 'Delivery days are only chosen with "Selected days".';
                return 'Choose at least one delivery day: SUNDAY, MONDAY, TUESDAY, WEDNESDAY, THURSDAY, FRIDAY or SATURDAY.';
            case 'startDate': return $code === 'REQUIRED' ? 'Choose a start date.' : 'Choose a valid start date (YYYY-MM-DD).';
            case 'endDate':
                if ($code === 'INVALID_RANGE') return 'The end date must be on or after the start date.';
                if ($code === 'OUT_OF_RANGE') return 'Choose a range of at most ' . (int) $cfg->maxRangeDays . ' days.';
                if ($code === 'REQUIRED') return 'Choose an end date.';
                return 'Choose a valid end date (YYYY-MM-DD).';
            case 'deliveryDate': return 'Choose a valid delivery date (YYYY-MM-DD).';
            case 'pauseStart': return 'Choose a valid pause start date (YYYY-MM-DD).';
            case 'pauseEnd': return $code === 'INVALID_RANGE' ? 'The pause must end on or after the day it starts.' : 'Choose a valid pause end date (YYYY-MM-DD).';
            case 'deliveryTimeSlotId': return 'Choose a delivery time slot.';
            case 'deliveryAddressId': return 'Choose a delivery address.';
            case 'scheduleType': return 'Choose EVERY_DAY, ALTERNATE_DAYS or SELECTED_DAYS.';
            case 'planDeliveries': return 'Choose a plan: ' . implode(', ', $cfg->planSizes()) . ' deliveries.';
            case 'razorpayOrderId': case 'razorpayPaymentId': case 'razorpaySignature': return 'Send the payment details exactly as Razorpay returned them.';
            case 'reason': return 'Keep the reason under 500 characters.';
            case 'month': return $code === 'CONFLICT' ? 'Send either a month or a start and end date, not both.' : 'Choose a month as YYYY-MM.';
            case 'from': case 'to': case 'date': return $code === 'OUT_OF_RANGE' ? 'Choose a range of at most ' . (int) $cfg->maxRangeDays . ' days.' : ($code === 'INVALID_RANGE' ? '"to" must be on or after "from".' : 'Choose a valid date (YYYY-MM-DD).');
            case 'status': return 'Choose one of the listed statuses.';
            case 'page': case 'limit': return 'Use a positive page number and limit.';
        }
        return null;
    }
}
