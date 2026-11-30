<?php

declare(strict_types=1);

namespace App\Models;

/**
 * purchase_order_item: lines of a purchase order (cost price excl. tax, copied from the product source or typed).
 */
class PurchaseOrderItemModel extends BaseModel
{
    protected $table           = 'purchase_order_item';
    protected array $lowercase = ['item_title'];
    protected $allowedFields   = [
        'purchase_order_id', 'product_id', 'variant_id', 'proposal_item_id', 'delivery_note_item_id', 'item_title', 'item_description', 'unit_code', 'item_type',
        'quantity', 'unit_price', 'discount_amount', 'tax_rate', 'tax_code', 'dpp_num', 'dpp_den', 'tax_formula', 'dpp_amount', 'price_base', 'tax_amount', 'line_total',
    ];
    protected array $nullable = ['variant_id', 'proposal_item_id', 'delivery_note_item_id', 'item_description', 'tax_code'];

    /**
     * Lines of a PO with the SKU, the quantity received so far (received_qty) and still open (open_qty, at least 0).
     *
     * @param int $poId PO id.
     *
     * @return list<array<string, mixed>>
     */
    public function forOrder(int $poId): array
    {
        $rows = $this->select('purchase_order_item.*, COALESCE(product_variant.pv_sku, product_list.pl_sku) AS pl_sku,'
            . ' (SELECT COALESCE(SUM(gi.quantity), 0) FROM goods_receipt_item gi JOIN goods_receipt g ON g.id = gi.goods_receipt_id'
            . '  WHERE gi.purchase_order_item_id = purchase_order_item.id AND g.deleted_at IS NULL AND gi.deleted_at IS NULL) AS received_qty')
            ->join('product_list', 'product_list.id = purchase_order_item.product_id', 'left')
            ->join('product_variant', 'product_variant.id = purchase_order_item.variant_id', 'left')
            ->where('purchase_order_id', $poId)
            ->orderBy('purchase_order_item.id')
            ->findAll();

        return array_map(static fn (array $r): array => $r + ['open_qty' => \App\Services\CreditNoteService::positive(bcsub((string) $r['quantity'], (string) $r['received_qty'], 3), 3)], $rows);
    }

    /**
     * Latest prices paid for a product on sent purchase orders (all vendors), newest first.
     *
     * @param int $productId Product id.
     * @param int $limit     Rows.
     *
     * @return list<array<string, mixed>> unit_price, quantity, unit_code, variant name, po id / number, order_date, vendor.
     */
    public function priceHistory(int $productId, int $limit = 8): array
    {
        return $this->select('purchase_order_item.unit_price, purchase_order_item.quantity, purchase_order_item.unit_code,'
            . ' product_variant.pv_name, purchase_order.id AS po_id, purchase_order.po_number, purchase_order.order_date,'
            . ' purchase_order.vendor_id, vendor_list.vd_name')
            ->join('purchase_order', 'purchase_order.id = purchase_order_item.purchase_order_id')
            ->join('vendor_list', 'vendor_list.id = purchase_order.vendor_id')
            ->join('product_variant', 'product_variant.id = purchase_order_item.variant_id', 'left')
            ->where('purchase_order_item.product_id', $productId)
            ->where('purchase_order.deleted_at', null)
            ->whereNotIn('purchase_order.status', ['DRAFT', 'CANCELLED'])
            ->orderBy('purchase_order.order_date', 'DESC')->orderBy('purchase_order_item.id', 'DESC')
            ->findAll($limit);
    }
}
