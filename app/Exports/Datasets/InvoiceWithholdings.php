<?php

declare(strict_types=1);

namespace App\Exports\Datasets;

use App\Exports\Dataset;
use App\Services\AccessScope;

/**
 * Expected treasurer withholding: one row per invoice_withholding (PPN collected, PPh 22 / 23 / final) with what
 * was actually withheld on non-reversed payments and the proof numbers.
 */
class InvoiceWithholdings extends Dataset
{
    public function key(): string
    {
        return 'invoice_withholdings';
    }

    public function icon(): string
    {
        return 'percent';
    }

    public function anyOf(): array
    {
        return ['invoices.view'];
    }

    protected function table(): string
    {
        return 'invoice_withholding';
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
        $paid = 'FROM payment_withholding pw JOIN payment py ON py.id = pw.payment_id WHERE pw.invoice_withholding_id = b.id AND pw.deleted_at IS NULL AND py.deleted_at IS NULL AND py.reversed_at IS NULL';

        $this->rel('invoice', 'invoice i ON i.id = b.invoice_id');
        $this->rel('school', 'customer_list c ON c.id = i.customer_id', 'invoice');
        $this->field('tax_kind', 'b.tax_kind', 'code:taxKind', null, ['filter' => true, 'default' => true, 'options' => ['PPN', 'PPH22', 'PPH23', 'PPH_FINAL']]);
        $this->field('description', 'b.description', 'text', null, ['default' => true]);
        $this->field('base_amount', 'b.base_amount', 'money', null, ['default' => true]);
        $this->field('rate', 'b.rate', 'rate', null, ['default' => true]);
        $this->field('expected_amount', 'b.amount', 'money', null, ['default' => true]);
        $this->field('withheld_amount', "(SELECT COALESCE(SUM(pw.amount), 0) {$paid})", 'money', null, ['default' => true]);
        $this->field('difference', "(b.amount - (SELECT COALESCE(SUM(pw.amount), 0) {$paid}))", 'money', null, ['filter' => true]);
        $this->field('proof_numbers', "(SELECT GROUP_CONCAT(pw.document_number ORDER BY pw.id SEPARATOR ', ') {$paid} AND pw.document_number IS NOT NULL)", 'text', null, ['default' => true]);
        $this->field('proof_dates', "(SELECT GROUP_CONCAT(DATE_FORMAT(pw.document_date, '%d/%m/%Y') ORDER BY pw.id SEPARATOR ', ') {$paid} AND pw.document_date IS NOT NULL)", 'text');
        $this->field('regulation', 'b.regulation', 'text');
        $this->invoiceFields('invoice', 'i');
        $this->schoolFields('school', 'c');
        $this->markDefault('invoice.invoice_number', 'invoice.issue_date', 'school.school_name', 'school.npsn', 'school.npwp');
    }
}
