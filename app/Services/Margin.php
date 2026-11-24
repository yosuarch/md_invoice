<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Order margin (internal, costs.view): what the school pays excl. tax per line against the cost of the purchase
 * orders for that line (non-cancelled POs), plus an estimate for quantities not ordered yet (preferred source cost).
 * A falling vendor price is simply a higher margin; nothing is passed outside the documents (see compliance.md).
 *
 * compute() is pure; forProposal() loads the data.
 */
final class Margin
{
    /**
     * Margin per line and in total.
     *
     * @param list<array{title: string, quantity: string, sale_total: string, ordered_qty: string, ordered_cost: string, estimate_unit_cost: ?string}> $lines
     *
     * @return array{lines: list<array<string, mixed>>, sale_total: string, cost_total: string, margin: string, percent: ?string, estimated: bool, loss: bool, unknown: int}
     */
    public static function compute(array $lines): array
    {
        $sale    = '0';
        $cost    = '0';
        $out     = [];
        $est     = false;
        $unknown = 0;

        foreach ($lines as $line) {
            $rest     = bcsub($line['quantity'], $line['ordered_qty'], 3);
            $lineCost = $line['ordered_cost'];
            $estimate = false;
            $missing  = false;

            if (bccomp($rest, '0', 3) > 0) {
                if ($line['estimate_unit_cost'] !== null) {
                    $lineCost = bcadd($lineCost, bcmul($rest, $line['estimate_unit_cost'], 6), 6);
                    $estimate = true;
                } else {
                    $missing = true;
                    $unknown++;
                }
            }

            $lineCost = number_format((float) $lineCost, 2, '.', '');
            $sale     = bcadd($sale, $line['sale_total'], 2);
            $cost     = bcadd($cost, $lineCost, 2);
            $est      = $est || $estimate;
            $margin   = bcsub($line['sale_total'], $lineCost, 2);
            $out[]    = $line + ['cost_total' => $lineCost, 'margin' => $margin, 'estimated' => $estimate, 'missing' => $missing];
        }

        $margin = bcsub($sale, $cost, 2);

        return [
            'lines'      => $out,
            'sale_total' => $sale,
            'cost_total' => $cost,
            'margin'     => $margin,
            'percent'    => bccomp($sale, '0', 2) > 0 ? bcdiv(bcmul($margin, '100', 4), $sale, 1) : null,
            'estimated'  => $est,
            'loss'       => bccomp($margin, '0', 2) < 0,
            'unknown'    => $unknown,
        ];
    }

    /**
     * Margin of a proposal's goods and service lines.
     *
     * @param int $proposalId Proposal id.
     *
     * @return array<string, mixed> compute() result.
     */
    public function forProposal(int $proposalId): array
    {
        $db    = db_connect();
        $lines = [];

        foreach ((new \App\Models\ProposalItemModel())->where('proposal_id', $proposalId)->orderBy('id')->findAll() as $item) {
            $po = $db->query(
                'SELECT COALESCE(SUM(i.quantity), 0) AS qty, COALESCE(SUM(i.line_total), 0) AS cost FROM purchase_order_item i'
                . ' JOIN purchase_order p ON p.id = i.purchase_order_id'
                . " WHERE i.proposal_item_id = ? AND i.deleted_at IS NULL AND p.deleted_at IS NULL AND p.status <> 'CANCELLED'",
                [$item['id']],
            )->getRowArray();
            $source = $db->table('product_vendor')->select('cost_price')
                ->where('product_id', $item['product_id'])->whereIn('variant_key', [(int) ($item['variant_id'] ?? 0), 0])
                ->orderBy('is_preferred', 'DESC')->orderBy('variant_key', 'DESC')->orderBy('cost_price')->get()->getRowArray();

            $lines[] = [
                'title'              => (string) $item['item_title'],
                'quantity'           => (string) $item['cpi_quantity'],
                'sale_total'         => (string) $item['line_total'],
                'ordered_qty'        => (string) $po['qty'],
                'ordered_cost'       => (string) $po['cost'],
                'estimate_unit_cost' => $source['cost_price'] ?? null,
                'item_type'          => (string) $item['item_type'],
            ];
        }

        return self::compute($lines);
    }
}
