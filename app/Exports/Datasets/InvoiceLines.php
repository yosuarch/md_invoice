<?php

declare(strict_types=1);

namespace App\Exports\Datasets;

use App\Exports\Dataset;
use App\Services\AccessScope;

/**
 * Invoice lines: one row per invoice line (accountant / tax view: DPP, PPN per line).
 */
class InvoiceLines extends Dataset
{
    public function key(): string
    {
        return 'invoice_lines';
    }

    public function icon(): string
    {
        return 'list-columns';
    }

    public function anyOf(): array
    {
        return ['invoices.view'];
    }

    protected function table(): string
    {
        return 'invoice_item';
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
        return 'invoice.issue_date';
    }

    protected function define(): void
    {
        $this->rel('invoice', 'invoice i ON i.id = b.invoice_id');
        $this->rel('school', 'customer_list c ON c.id = i.customer_id', 'invoice');
        $this->rel('proposal', 'client_proposal_list p ON p.id = i.proposal_id', 'invoice');
        $this->lineFields(null, 'b', 'quantity', true);
        $this->field('delivered_quantity', '(SELECT COALESCE(SUM(di.quantity), 0) FROM delivery_note_item di JOIN delivery_note dn ON dn.id = di.delivery_note_id WHERE di.invoice_item_id = b.id AND di.deleted_at IS NULL AND dn.deleted_at IS NULL AND dn.cancelled_at IS NULL AND dn.delivered_at IS NOT NULL)', 'qty');
        $this->field('credited_amount', '(SELECT COALESCE(SUM(ci.line_total), 0) FROM credit_note_item ci WHERE ci.invoice_item_id = b.id AND ci.deleted_at IS NULL)', 'money');
        $this->invoiceFields('invoice', 'i');
        $this->schoolFields('school', 'c');
        $this->proposalFields('proposal', 'p');
        $this->markDefault('invoice.invoice_number', 'invoice.issue_date', 'invoice.invoice_status', 'school.school_name', 'school.npsn');
    }
}
