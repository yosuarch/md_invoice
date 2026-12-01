<?php

declare(strict_types=1);

namespace App\Exports\Datasets;

use App\Exports\Dataset;
use App\Services\AccessScope;

/**
 * Invoices: one row per invoice.
 */
class Invoices extends Dataset
{
    public function key(): string
    {
        return 'invoices';
    }

    public function icon(): string
    {
        return 'receipt';
    }

    public function anyOf(): array
    {
        return ['invoices.view'];
    }

    protected function table(): string
    {
        return 'invoice';
    }

    public function scopeSql(AccessScope $scope): ?string
    {
        return $scope->seesAll() ? null : $scope->invoiceSql('b');
    }

    public function dateField(): ?string
    {
        return 'issue_date';
    }

    protected function define(): void
    {
        $this->rel('school', 'customer_list c ON c.id = b.customer_id');
        $this->rel('proposal', 'client_proposal_list p ON p.id = b.proposal_id');
        $this->invoiceFields(null, 'b', true);
        $this->field('payment_count', '(SELECT COUNT(*) FROM payment py WHERE py.invoice_id = b.id AND py.deleted_at IS NULL AND py.reversed_at IS NULL)', 'int');
        $this->field('last_payment_date', '(SELECT MAX(py.payment_date) FROM payment py WHERE py.invoice_id = b.id AND py.deleted_at IS NULL AND py.reversed_at IS NULL)', 'date', null, ['filter' => true]);
        $this->field('withholding_proofs', "(SELECT GROUP_CONCAT(pw.document_number ORDER BY pw.id SEPARATOR ', ') FROM payment_withholding pw JOIN payment py ON py.id = pw.payment_id WHERE py.invoice_id = b.id AND py.reversed_at IS NULL AND py.deleted_at IS NULL AND pw.deleted_at IS NULL AND pw.document_number IS NOT NULL)", 'text');
        $this->field('credit_note_numbers', "(SELECT GROUP_CONCAT(cn.credit_note_number ORDER BY cn.id SEPARATOR ', ') FROM credit_note cn WHERE cn.invoice_id = b.id AND cn.deleted_at IS NULL)", 'text');
        $this->field('delivery_numbers', "(SELECT GROUP_CONCAT(dn.delivery_number ORDER BY dn.id SEPARATOR ', ') FROM delivery_note dn WHERE dn.invoice_id = b.id AND dn.deleted_at IS NULL AND dn.cancelled_at IS NULL)", 'text');
        $this->schoolFields('school', 'c', true);
        $this->proposalFields('proposal', 'p');
        $this->field('proposal.agreement_number', '(SELECT ag.agreement_number FROM agreement ag WHERE ag.proposal_id = p.id AND ag.deleted_at IS NULL)', 'text', 'proposal');
        $this->field('proposal.customer_reference', '(SELECT ag.customer_reference FROM agreement ag WHERE ag.proposal_id = p.id AND ag.deleted_at IS NULL)', 'text', 'proposal');
    }
}
