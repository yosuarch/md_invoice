<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Vendor scorecard (internal, costs.view), derived from purchase orders and goods receipts:
 * - orders sent and amount (not cancelled), cancelled orders;
 * - confirmation rate (confirmed by the vendor / sent) and average hours until confirmation;
 * - on-time rate: fully received orders whose last receipt is on or before the due date (date promised by the
 *   vendor, else the expected date); open orders past that date count as late too; average delay in days;
 * - fill rate: received / ordered quantity of the orders that are due (received, or open and past the due date);
 * - price changes per product: first vs last PO price in the period.
 * compute() and priceChanges() are pure; forVendor() / all() load the rows.
 */
final class VendorScore
{
    /**
     * Scorecard of one vendor from its orders.
     *
     * @param list<array<string, mixed>> $orders Rows: status, order_date, expected_date, confirmed_date, sent_at,
     *                                           confirmed_at, grand_total, ordered_qty, received_qty, last_received_on.
     * @param string                     $today  Y-m-d.
     *
     * @return array{orders: int, amount: string, cancelled: int, confirmed: int, confirm_rate: float|null,
     *               confirm_hours: float|null, due: int, on_time: int, late: int, on_time_rate: float|null,
     *               avg_delay_days: float|null, fill_rate: float|null}
     */
    public static function compute(array $orders, string $today): array
    {
        $out = ['orders' => 0, 'amount' => '0.00', 'cancelled' => 0, 'confirmed' => 0, 'due' => 0, 'on_time' => 0, 'late' => 0];
        $hours = [];
        $delays = [];
        $ordered = '0';
        $received = '0';

        foreach ($orders as $o) {
            if ($o['status'] === 'DRAFT') {
                continue;
            }

            $out['orders']++;

            if ($o['status'] === 'CANCELLED') {
                $out['cancelled']++;

                continue;
            }

            $out['amount'] = bcadd($out['amount'], (string) $o['grand_total'], 2);

            if (! empty($o['confirmed_at'])) {
                $out['confirmed']++;

                if (! empty($o['sent_at'])) {
                    $hours[] = max(0, strtotime((string) $o['confirmed_at']) - strtotime((string) $o['sent_at'])) / 3600;
                }
            }

            $due = PurchaseOrderService::dueDate($o);

            if ($due === null) {
                continue;
            }

            $done = $o['status'] === 'RECEIVED';

            if (! $done && $due >= $today) {
                continue; // open and not due yet: not judged
            }

            $out['due']++;
            $ordered  = bcadd($ordered, (string) $o['ordered_qty'], 3);
            $received = bcadd($received, (string) $o['received_qty'], 3);
            $arrived  = $done ? (string) $o['last_received_on'] : $today;
            $delay    = self::days($due, $arrived);

            if ($done && $delay <= 0) {
                $out['on_time']++;
            } else {
                $out['late']++;
                $delays[] = max(0, $delay);
            }
        }

        $active = $out['orders'] - $out['cancelled'];

        return $out + [
            'confirm_rate'   => $active > 0 ? round($out['confirmed'] * 100 / $active, 1) : null,
            'confirm_hours'  => $hours !== [] ? round(array_sum($hours) / count($hours), 1) : null,
            'on_time_rate'   => $out['due'] > 0 ? round($out['on_time'] * 100 / $out['due'], 1) : null,
            'avg_delay_days' => $delays !== [] ? round(array_sum($delays) / count($delays), 1) : ($out['due'] > 0 ? 0.0 : null),
            'fill_rate'      => bccomp($ordered, '0', 3) > 0 ? round((float) bcdiv(bcmul($received, '100', 3), $ordered, 3), 1) : null,
        ];
    }

    /**
     * Price change per product / variant: first and last PO price in the given lines (ordered by date).
     *
     * @param list<array<string, mixed>> $lines Rows: product_id, variant_id, item_title, unit_code, unit_price, order_date.
     *
     * @return list<array{title: string, unit: string, first: string, last: string, orders: int, change: float|null}>
     *         Biggest change first.
     */
    public static function priceChanges(array $lines): array
    {
        $groups = [];

        usort($lines, static fn (array $a, array $b): int => [$a['order_date'], $a['id'] ?? 0] <=> [$b['order_date'], $b['id'] ?? 0]);

        foreach ($lines as $l) {
            $key = $l['product_id'] . ':' . (int) ($l['variant_id'] ?? 0);
            $groups[$key] ??= ['title' => (string) $l['item_title'], 'unit' => (string) $l['unit_code'], 'first' => (string) $l['unit_price'], 'orders' => 0];
            $groups[$key]['last'] = (string) $l['unit_price'];
            $groups[$key]['orders']++;
        }

        $out = [];

        foreach ($groups as $g) {
            $g['change'] = bccomp($g['first'], '0', 6) > 0 ? round((float) bcdiv(bcmul(bcsub($g['last'], $g['first'], 6), '100', 6), $g['first'], 6), 1) : null;
            $out[]       = $g;
        }

        usort($out, static fn (array $a, array $b): int => abs($b['change'] ?? 0) <=> abs($a['change'] ?? 0));

        return $out;
    }

    /**
     * Scorecard of one vendor for orders dated in a period.
     *
     * @param int    $vendorId Vendor id.
     * @param string $from     Y-m-d.
     * @param string $to       Y-m-d.
     *
     * @return array{score: array<string, mixed>, prices: list<array<string, mixed>>}
     */
    public function forVendor(int $vendorId, string $from, string $to): array
    {
        return [
            'score'  => self::compute($this->orders($from, $to, $vendorId), date('Y-m-d')),
            'prices' => self::priceChanges($this->priceLines($from, $to, $vendorId)),
        ];
    }

    /**
     * Scorecards of every vendor with orders in a period, most ordered first.
     *
     * @param string $from Y-m-d.
     * @param string $to   Y-m-d.
     *
     * @return list<array<string, mixed>> Score + vendor_id, vd_name.
     */
    public function all(string $from, string $to): array
    {
        $byVendor = [];

        foreach ($this->orders($from, $to) as $o) {
            $byVendor[(int) $o['vendor_id']]['name']     = $o['vd_name'];
            $byVendor[(int) $o['vendor_id']]['orders'][] = $o;
        }

        $out   = [];
        $today = date('Y-m-d');

        foreach ($byVendor as $id => $v) {
            $out[] = ['vendor_id' => $id, 'vd_name' => $v['name']] + self::compute($v['orders'], $today);
        }

        usort($out, static fn (array $a, array $b): int => bccomp((string) $b['amount'], (string) $a['amount'], 2));

        return $out;
    }

    /**
     * PO rows with ordered / received quantity and the last receipt date.
     *
     * @param string   $from     Y-m-d (order date).
     * @param string   $to       Y-m-d.
     * @param int|null $vendorId One vendor, or all.
     *
     * @return list<array<string, mixed>>
     */
    private function orders(string $from, string $to, ?int $vendorId = null): array
    {
        $sql = 'SELECT p.id, p.vendor_id, v.vd_name, p.status, p.order_date, p.expected_date, p.confirmed_date, p.sent_at, p.confirmed_at, p.grand_total,'
            . ' (SELECT COALESCE(SUM(i.quantity), 0) FROM purchase_order_item i WHERE i.purchase_order_id = p.id AND i.deleted_at IS NULL) AS ordered_qty,'
            . ' (SELECT COALESCE(SUM(gi.quantity), 0) FROM goods_receipt_item gi JOIN goods_receipt g ON g.id = gi.goods_receipt_id'
            . '   WHERE g.purchase_order_id = p.id AND g.deleted_at IS NULL AND gi.deleted_at IS NULL) AS received_qty,'
            . ' (SELECT MAX(g.received_on) FROM goods_receipt g WHERE g.purchase_order_id = p.id AND g.deleted_at IS NULL) AS last_received_on'
            . ' FROM purchase_order p JOIN vendor_list v ON v.id = p.vendor_id'
            . " WHERE p.deleted_at IS NULL AND p.status <> 'DRAFT' AND p.order_date BETWEEN ? AND ?";
        $binds = [$from, $to];

        if ($vendorId !== null) {
            $sql    .= ' AND p.vendor_id = ?';
            $binds[] = $vendorId;
        }

        return db_connect()->query($sql . ' ORDER BY p.order_date, p.id', $binds)->getResultArray();
    }

    /**
     * PO lines of a vendor (sent, not cancelled) in a period, for the price changes.
     *
     * @param string $from     Y-m-d.
     * @param string $to       Y-m-d.
     * @param int    $vendorId Vendor id.
     *
     * @return list<array<string, mixed>>
     */
    private function priceLines(string $from, string $to, int $vendorId): array
    {
        return db_connect()->query(
            'SELECT i.id, i.product_id, i.variant_id, i.item_title, i.unit_code, i.unit_price, p.order_date'
            . ' FROM purchase_order_item i JOIN purchase_order p ON p.id = i.purchase_order_id'
            . " WHERE i.deleted_at IS NULL AND p.deleted_at IS NULL AND p.status NOT IN ('DRAFT', 'CANCELLED')"
            . ' AND p.vendor_id = ? AND p.order_date BETWEEN ? AND ?',
            [$vendorId, $from, $to],
        )->getResultArray();
    }

    /**
     * Whole days from one date to another (negative when earlier).
     *
     * @param string $from Y-m-d.
     * @param string $to   Y-m-d.
     *
     * @return int
     */
    private static function days(string $from, string $to): int
    {
        return (int) round((strtotime($to . ' 12:00:00') - strtotime($from . ' 12:00:00')) / 86400);
    }
}
