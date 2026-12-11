<?php

namespace App\Libraries\Subscriptions;

use App\Libraries\Nutrition\Db;

/**
 * Pack prices and availability, always read from the database (the app never
 * sends a price). Uses the cart's formula (CartModel::getCartList): the offer
 * price when the pack has an offer, else the price, plus C-GST and S-GST, and
 * the delivery total rounded to the rupee like an order's total_roundoff.
 * Subscriptions have no delivery charge or platform fee.
 */
class Pricing
{
    /**
     * The packs (product_price rows) with their product and store, keyed by
     * price id. `sellable` is false, with `unavailableReason`, when the pack,
     * product, store listing or store is switched off: such a pack can't be
     * subscribed to or planned. `available` also needs it to be in stock: stock
     * changes daily, so it is checked when each delivery becomes an order.
     * @param int[] $priceIds
     */
    public static function packs(array $priceIds): array
    {
        if (!$priceIds) return [];
        $rows = Db::rows(
            "SELECT pp.id AS price_id, pp.product_id, pp.store_id, pp.quantity AS pack, pp.price, pp.offer, pp.offer_price,
                    pp.c_gst, pp.s_gst, pp.gsp_percentage, pp.status AS pack_status,
                    p.product_name, p.image_path, p.status AS product_status,
                    s.name AS store_name, s.status AS store_status,
                    (SELECT MAX(sp.status = 'YES' AND sp.product_availability = 'YES') FROM store_product sp
                      WHERE sp.store_id = pp.store_id AND sp.product_id = pp.product_id) AS listed,
                    (SELECT MAX(sp.status = 'YES' AND sp.product_availability = 'YES' AND sp.stock_availability = 'YES') FROM store_product sp
                      WHERE sp.store_id = pp.store_id AND sp.product_id = pp.product_id) AS in_stock
             FROM product_price pp
             JOIN product_nutrition p ON p.id = pp.product_id
             LEFT JOIN store s ON s.id = pp.store_id
             WHERE pp.id IN " . Db::in($priceIds),
            array_values($priceIds)
        );
        $out = [];
        foreach ($rows as $r) {
            $reason = null;
            if ($r['product_status'] !== 'ACTIVE' || $r['pack_status'] !== 'YES') $reason = 'This product is no longer sold';
            elseif ($r['store_status'] !== 'YES') $reason = 'This store is not taking orders';
            elseif (!(int) $r['listed']) $reason = 'This product is not available at this store';
            $sellable = $reason === null;
            if ($sellable && !(int) $r['in_stock']) $reason = 'This product is out of stock';
            $out[(int) $r['price_id']] = $r + ['sellable' => $sellable, 'available' => $reason === null, 'unavailableReason' => $reason];
        }
        return $out;
    }

    /** One pack's price before GST: the offer price when there is an offer. */
    public static function unitPrice(array $pack): float
    {
        return (float) $pack['offer'] > 0 ? (float) $pack['offer_price'] : (float) $pack['price'];
    }

    /** Price of one pack including GST, for display. */
    public static function pricePerItem(array $pack): float
    {
        $unit = self::unitPrice($pack);
        return round($unit + $unit * ((float) $pack['c_gst'] + (float) $pack['s_gst']) / 100, 2);
    }

    /** One line of a delivery or order: the figures order_item needs. */
    public static function line(array $pack, int $quantity): array
    {
        $unit = self::unitPrice($pack);
        $tax = $quantity * $unit * ((float) $pack['c_gst'] + (float) $pack['s_gst']) / 100;
        return [
            'product_id' => (int) $pack['product_id'],
            'price_id' => (int) $pack['price_id'],
            'product_name' => (string) $pack['product_name'],
            'pack' => (string) $pack['pack'],
            'quantity' => $quantity,
            'mrp' => round((float) $pack['price'], 2),
            'unit_price' => round($unit, 2),
            'c_gst' => (float) $pack['c_gst'],
            's_gst' => (float) $pack['s_gst'],
            'item_cost' => $quantity * $unit,                    // before GST
            'mrp_cost' => $quantity * (float) $pack['price'],
            'tax' => $tax,
            'line_total' => round($quantity * $unit + $tax, 2),  // incl. GST
            'app_share' => $quantity * $unit * ((float) $pack['gsp_percentage']) / 100,
        ];
    }

    /**
     * What one delivery costs: the lines incl. GST, rounded to the rupee. Sums the
     * unrounded figures, as the cart's ROUND(SUM(...)) does, so the order total matches.
     */
    public static function total(array $lines): float
    {
        $sum = 0.0;
        foreach ($lines as $l) $sum += isset($l['item_cost']) ? $l['item_cost'] + $l['tax'] : (float) $l['line_total'];
        return (float) round($sum);
    }
}
