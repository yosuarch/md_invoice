<?php

declare(strict_types=1);

namespace App\Exports\Datasets;

use App\Exports\Dataset;
use App\Services\AccessScope;

/**
 * Delivery note lines: one row per delivered invoice line.
 */
class DeliveryLines extends Dataset
{
    public function key(): string
    {
        return 'delivery_lines';
    }

    public function icon(): string
    {
        return 'box-seam';
    }

    public function anyOf(): array
    {
        return ['deliveries.view'];
    }

    protected function table(): string
    {
        return 'delivery_note_item';
    }

    public function conditions(): array
    {
        return ['b.deleted_at IS NULL', 'EXISTS (SELECT 1 FROM delivery_note xd JOIN invoice xi ON xi.id = xd.invoice_id WHERE xd.id = b.delivery_note_id AND xd.deleted_at IS NULL AND xi.deleted_at IS NULL)'];
    }

    public function scopeSql(AccessScope $scope): ?string
    {
        return $scope->seesAll() ? null : 'b.delivery_note_id IN (SELECT vd.id FROM delivery_note vd JOIN invoice vi ON vi.id = vd.invoice_id WHERE ' . $scope->invoiceSql('vi') . ')';
    }

    public function dateField(): ?string
    {
        return 'delivery.ship_date';
    }

    protected function define(): void
    {
        $this->rel('delivery', 'delivery_note dn ON dn.id = b.delivery_note_id');
        $this->rel('invoice_line', 'invoice_item ii ON ii.id = b.invoice_item_id');
        $this->rel('invoice', 'invoice i ON i.id = dn.invoice_id', 'delivery');
        $this->rel('school', 'customer_list c ON c.id = i.customer_id', 'invoice');
        $this->field('delivered_quantity', 'b.quantity', 'qty', null, ['default' => true]);
        $this->lineFields('invoice_line', 'ii', 'quantity');
        $this->deliveryFields('delivery', 'dn');
        $this->invoiceFields('invoice', 'i');
        $this->schoolFields('school', 'c');
        $this->markDefault('delivery.delivery_number', 'delivery.delivery_status', 'delivery.ship_date', 'invoice_line.sku', 'invoice_line.item_title', 'invoice_line.unit', 'invoice.invoice_number', 'school.school_name');
    }
}
