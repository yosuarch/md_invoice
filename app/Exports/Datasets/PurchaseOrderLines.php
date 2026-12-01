<?php

declare(strict_types=1);

namespace App\Exports\Datasets;

use App\Exports\Dataset;

/**
 * Purchase order lines (internal cost data): one row per PO line with the received quantity.
 */
class PurchaseOrderLines extends Dataset
{
    public function key(): string
    {
        return 'purchase_order_lines';
    }

    public function icon(): string
    {
        return 'list-check';
    }

    public function anyOf(): array
    {
        return ['purchases.view'];
    }

    public function allOf(): array
    {
        return ['costs.view'];
    }

    public function needsViewAll(): bool
    {
        return true;
    }

    protected function table(): string
    {
        return 'purchase_order_item';
    }

    public function conditions(): array
    {
        return ['b.deleted_at IS NULL', 'EXISTS (SELECT 1 FROM purchase_order xo WHERE xo.id = b.purchase_order_id AND xo.deleted_at IS NULL)'];
    }

    public function dateField(): ?string
    {
        return 'po.order_date';
    }

    protected function define(): void
    {
        $this->rel('po', 'purchase_order po ON po.id = b.purchase_order_id');
        $this->rel('vendor', 'vendor_list v ON v.id = po.vendor_id', 'po');
        $this->lineFields(null, 'b', 'quantity', true, false);
        $this->field('received_quantity', '(SELECT COALESCE(SUM(gi.quantity), 0) FROM goods_receipt_item gi JOIN goods_receipt g ON g.id = gi.goods_receipt_id WHERE gi.purchase_order_item_id = b.id AND g.deleted_at IS NULL)', 'qty', null, ['default' => true]);
        $this->purchaseOrderFields('po', 'po');
        $this->vendorFields('vendor', 'v');
        $this->markDefault('po.po_number', 'po.po_status', 'po.order_date', 'vendor.vendor_name');
    }
}
