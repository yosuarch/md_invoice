<?php

declare(strict_types=1);

namespace App\Exports\Datasets;

use App\Exports\Dataset;
use App\Services\AccessScope;

/**
 * Proposal lines: one row per line of a proposal.
 */
class ProposalLines extends Dataset
{
    public function key(): string
    {
        return 'proposal_lines';
    }

    public function icon(): string
    {
        return 'list-ul';
    }

    public function anyOf(): array
    {
        return ['proposals.view'];
    }

    protected function table(): string
    {
        return 'client_proposal_item';
    }

    public function conditions(): array
    {
        return ['b.deleted_at IS NULL', 'EXISTS (SELECT 1 FROM client_proposal_list xp WHERE xp.id = b.proposal_id AND xp.deleted_at IS NULL)'];
    }

    public function scopeSql(AccessScope $scope): ?string
    {
        return $scope->seesAll() ? null : 'b.proposal_id IN (SELECT vp.id FROM client_proposal_list vp WHERE ' . $scope->proposalSql('vp') . ')';
    }

    public function dateField(): ?string
    {
        return 'proposal.created_at';
    }

    protected function define(): void
    {
        $this->rel('proposal', 'client_proposal_list p ON p.id = b.proposal_id');
        $this->rel('school', 'customer_list c ON c.id = p.customer_id', 'proposal');
        $this->lineFields(null, 'b', 'cpi_quantity', true);
        $this->field('min_price_at_entry', 'b.min_price_at_entry', 'money');
        $this->proposalFields('proposal', 'p');
        $this->schoolFields('school', 'c');

        $this->markDefault('proposal.proposal_number', 'proposal.proposal_status', 'school.school_name');
    }
}
