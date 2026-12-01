<?php

declare(strict_types=1);

namespace App\Exports\Datasets;

use App\Exports\Dataset;
use App\Services\AccessScope;

/**
 * Delivery notes (surat jalan / BAST): one row per note.
 */
class Deliveries extends Dataset
{
    public function key(): string
    {
        return 'deliveries';
    }

    public function icon(): string
    {
        return 'truck';
    }

    public function anyOf(): array
    {
        return ['deliveries.view'];
    }

    protected function table(): string
    {
        return 'delivery_note';
    }

    public function conditions(): array
    {
        return ['b.deleted_at IS NULL', 'EXISTS (SELECT 1 FROM invoice xi WHERE xi.id = b.invoice_id AND xi.deleted_at IS NULL)'];
    }

    public function scopeSql(AccessScope $scope): ?string
    {
        return $scope->seesAll() ? null : 'b.invoice_id IN (SELECT vi.id FROM invoice vi WHERE ' . $scope->invoiceSql('vi') . ')';
    }

    public function dateField(): ?string
    {
        return 'ship_date';
    }

    protected function define(): void
    {
        $this->rel('invoice', 'invoice i ON i.id = b.invoice_id');
        $this->rel('school', 'customer_list c ON c.id = i.customer_id', 'invoice');
        $this->deliveryFields(null, 'b', true);
        $this->field('line_count', '(SELECT COUNT(*) FROM delivery_note_item di WHERE di.delivery_note_id = b.id AND di.deleted_at IS NULL)', 'int');
        $this->invoiceFields('invoice', 'i');
        $this->schoolFields('school', 'c');
        $this->markDefault('invoice.invoice_number', 'school.school_name');
    }
}
