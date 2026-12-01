<?php

declare(strict_types=1);

namespace App\Exports\Datasets;

use App\Exports\Dataset;
use App\Services\AccessScope;

/**
 * Taxes withheld by the treasurer: one row per payment_withholding (bukti potong / NTPN).
 */
class PaymentWithholdings extends Dataset
{
    public function key(): string
    {
        return 'payment_withholdings';
    }

    public function icon(): string
    {
        return 'file-earmark-medical';
    }

    public function anyOf(): array
    {
        return ['payments.view'];
    }

    protected function table(): string
    {
        return 'payment_withholding';
    }

    public function conditions(): array
    {
        return ['b.deleted_at IS NULL', 'EXISTS (SELECT 1 FROM payment xp JOIN invoice xi ON xi.id = xp.invoice_id WHERE xp.id = b.payment_id AND xp.deleted_at IS NULL AND xi.deleted_at IS NULL)'];
    }

    public function scopeSql(AccessScope $scope): ?string
    {
        return $scope->seesAll() ? null : 'b.payment_id IN (SELECT vp.id FROM payment vp JOIN invoice vi ON vi.id = vp.invoice_id WHERE ' . $scope->invoiceSql('vi') . ')';
    }

    public function dateField(): ?string
    {
        return 'payment.payment_date';
    }

    protected function define(): void
    {
        $this->rel('payment', 'payment py ON py.id = b.payment_id');
        $this->rel('invoice', 'invoice i ON i.id = py.invoice_id', 'payment');
        $this->rel('school', 'customer_list c ON c.id = i.customer_id', 'invoice');
        $this->field('tax_kind', 'b.tax_kind', 'code:taxKind', null, ['filter' => true, 'default' => true, 'options' => ['PPN', 'PPH22', 'PPH23', 'PPH_FINAL']]);
        $this->field('withheld_amount', 'b.amount', 'money', null, ['default' => true]);
        $this->field('proof_number', 'b.document_number', 'text', null, ['filter' => true, 'default' => true]);
        $this->field('proof_date', 'b.document_date', 'date', null, ['filter' => true, 'default' => true]);
        $this->field('proof_missing', "(b.document_number IS NULL OR b.document_number = '')", 'bool', null, ['filter' => true]);
        $this->field('expected_amount', '(SELECT iw.amount FROM invoice_withholding iw WHERE iw.id = b.invoice_withholding_id)', 'money');
        $this->field('base_amount', '(SELECT iw.base_amount FROM invoice_withholding iw WHERE iw.id = b.invoice_withholding_id)', 'money');
        $this->field('rate', '(SELECT iw.rate FROM invoice_withholding iw WHERE iw.id = b.invoice_withholding_id)', 'rate');
        $this->field('payment.receipt_number', 'py.receipt_number', 'text', 'payment', ['filter' => true]);
        $this->field('payment.payment_date', 'py.payment_date', 'date', 'payment', ['filter' => true, 'default' => true]);
        $this->field('payment.cash_amount', 'py.amount', 'money', 'payment');
        $this->field('payment.reversed', '(py.reversed_at IS NOT NULL)', 'bool', 'payment', ['filter' => true, 'default' => true]);
        $this->invoiceFields('invoice', 'i');
        $this->schoolFields('school', 'c');
        $this->markDefault('invoice.invoice_number', 'school.school_name', 'school.npwp');
    }
}
