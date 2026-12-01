<?php

declare(strict_types=1);

namespace App\Exports\Datasets;

use App\Exports\Dataset;
use App\Services\AccessScope;

/**
 * Payments received: one row per payment (cash; withheld taxes as a total).
 */
class Payments extends Dataset
{
    public function key(): string
    {
        return 'payments';
    }

    public function icon(): string
    {
        return 'cash-coin';
    }

    public function anyOf(): array
    {
        return ['payments.view'];
    }

    protected function table(): string
    {
        return 'payment';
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
        return 'payment_date';
    }

    protected function define(): void
    {
        $this->rel('invoice', 'invoice i ON i.id = b.invoice_id');
        $this->rel('school', 'customer_list c ON c.id = i.customer_id', 'invoice');
        $this->field('receipt_number', 'b.receipt_number', 'text', null, ['filter' => true, 'default' => true]);
        $this->field('payment_date', 'b.payment_date', 'date', null, ['filter' => true, 'default' => true]);
        $this->field('cash_amount', 'b.amount', 'money', null, ['filter' => true, 'default' => true]);
        $this->field('withheld_amount', '(SELECT COALESCE(SUM(pw.amount), 0) FROM payment_withholding pw WHERE pw.payment_id = b.id AND pw.deleted_at IS NULL)', 'money', null, ['default' => true]);
        $this->field('settled_amount', '(b.amount + (SELECT COALESCE(SUM(pw.amount), 0) FROM payment_withholding pw WHERE pw.payment_id = b.id AND pw.deleted_at IS NULL))', 'money');
        $this->field('payment_method', self::lookup('payment_method', 'b.payment_method_id'), 'text', null, ['filter' => true, 'default' => true]);
        $this->field('bank_account', "(SELECT CONCAT(ba.bank_name, ' ', ba.bank_account_number) FROM bank_account_list ba WHERE ba.id = b.bank_account_id)", 'name');
        $this->field('reference_number', 'b.reference_number', 'text', null, ['filter' => true]);
        $this->field('note', 'b.note', 'text');
        $this->field('reversed', '(b.reversed_at IS NOT NULL)', 'bool', null, ['filter' => true, 'default' => true]);
        $this->field('reversed_at', 'b.reversed_at', 'datetime');
        $this->field('reversal_reason', 'b.reversal_reason', 'text');
        $this->field('recorded_by', self::userName('b.recorded_by'), 'name');
        $this->field('created_at', 'b.created_at', 'datetime', null, ['filter' => true]);
        $this->invoiceFields('invoice', 'i');
        $this->schoolFields('school', 'c');
        $this->markDefault('invoice.invoice_number', 'school.school_name');
    }
}
