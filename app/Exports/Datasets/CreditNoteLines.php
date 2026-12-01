<?php

declare(strict_types=1);

namespace App\Exports\Datasets;

use App\Exports\Dataset;
use App\Services\AccessScope;

/**
 * Credit note lines: one row per credited line.
 */
class CreditNoteLines extends Dataset
{
    public function key(): string
    {
        return 'credit_note_lines';
    }

    public function icon(): string
    {
        return 'list-nested';
    }

    public function anyOf(): array
    {
        return ['credit_notes.manage', 'invoices.view'];
    }

    protected function table(): string
    {
        return 'credit_note_item';
    }

    public function conditions(): array
    {
        return ['b.deleted_at IS NULL', 'EXISTS (SELECT 1 FROM credit_note xc JOIN invoice xi ON xi.id = xc.invoice_id WHERE xc.id = b.credit_note_id AND xc.deleted_at IS NULL AND xi.deleted_at IS NULL)'];
    }

    public function scopeSql(AccessScope $scope): ?string
    {
        return $scope->seesAll() ? null : 'b.credit_note_id IN (SELECT vc.id FROM credit_note vc JOIN invoice vi ON vi.id = vc.invoice_id WHERE ' . $scope->invoiceSql('vi') . ')';
    }

    public function dateField(): ?string
    {
        return 'credit_note.credit_issue_date';
    }

    protected function define(): void
    {
        $this->rel('credit_note', 'credit_note cn ON cn.id = b.credit_note_id');
        $this->rel('invoice', 'invoice i ON i.id = cn.invoice_id', 'credit_note');
        $this->rel('school', 'customer_list c ON c.id = i.customer_id', 'invoice');
        $this->lineFields(null, 'b', 'quantity', true);
        $this->creditNoteFields('credit_note', 'cn');
        $this->invoiceFields('invoice', 'i');
        $this->schoolFields('school', 'c');
        $this->markDefault('credit_note.credit_note_number', 'credit_note.credit_issue_date', 'invoice.invoice_number', 'school.school_name');
    }
}
