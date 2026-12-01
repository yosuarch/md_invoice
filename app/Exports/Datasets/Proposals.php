<?php

declare(strict_types=1);

namespace App\Exports\Datasets;

use App\Exports\Dataset;
use App\Services\AccessScope;

/**
 * Proposals (quotations): one row per proposal.
 */
class Proposals extends Dataset
{
    public function key(): string
    {
        return 'proposals';
    }

    public function icon(): string
    {
        return 'file-earmark-text';
    }

    public function anyOf(): array
    {
        return ['proposals.view'];
    }

    protected function table(): string
    {
        return 'client_proposal_list';
    }

    public function scopeSql(AccessScope $scope): ?string
    {
        return $scope->seesAll() ? null : $scope->proposalSql('b');
    }

    public function dateField(): ?string
    {
        return 'created_at';
    }

    protected function define(): void
    {
        $this->rel('school', 'customer_list c ON c.id = b.customer_id');
        $this->rel('agreement', 'agreement ag ON ag.proposal_id = b.id AND ag.deleted_at IS NULL');
        $this->proposalFields(null, 'b', true);
        $this->field('line_count', '(SELECT COUNT(*) FROM client_proposal_item pi WHERE pi.proposal_id = b.id AND pi.deleted_at IS NULL)', 'int');
        $this->field('invoice_numbers', "(SELECT GROUP_CONCAT(i.invoice_number ORDER BY i.id SEPARATOR ', ') FROM invoice i WHERE i.proposal_id = b.id AND i.deleted_at IS NULL)", 'text');
        $this->schoolFields('school', 'c', true);
        $this->field('agreement.agreement_number', 'ag.agreement_number', 'text', 'agreement', ['filter' => true]);
        $this->field('agreement.agreement_date', 'ag.agreement_date', 'date', 'agreement', ['filter' => true]);
        $this->field('agreement.customer_reference', 'ag.customer_reference', 'text', 'agreement');
    }
}
