<?php

declare(strict_types=1);

namespace App\Exports\Datasets;

use App\Exports\Dataset;
use App\Services\AccessScope;

/**
 * Credit notes: one row per credit note.
 */
class CreditNotes extends Dataset
{
    public function key(): string
    {
        return 'credit_notes';
    }

    public function icon(): string
    {
        return 'arrow-return-left';
    }

    public function anyOf(): array
    {
        return ['credit_notes.manage', 'invoices.view'];
    }

    protected function table(): string
    {
        return 'credit_note';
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
        return 'credit_issue_date';
    }

    protected function define(): void
    {
        $this->rel('invoice', 'invoice i ON i.id = b.invoice_id');
        $this->rel('school', 'customer_list c ON c.id = i.customer_id', 'invoice');
        $this->creditNoteFields(null, 'b', true);
        $this->invoiceFields('invoice', 'i');
        $this->schoolFields('school', 'c');
        $this->markDefault('invoice.invoice_number', 'school.school_name');
    }
}
