<?php

declare(strict_types=1);

namespace App\Exports\Datasets;

use App\Exports\Dataset;
use App\Services\AccessScope;

/**
 * Surat Perintah Kerja (SPK): one row per agreement.
 */
class Agreements extends Dataset
{
    public function key(): string
    {
        return 'agreements';
    }

    public function icon(): string
    {
        return 'file-earmark-check';
    }

    public function anyOf(): array
    {
        return ['proposals.view'];
    }

    protected function table(): string
    {
        return 'agreement';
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
        return 'agreement_date';
    }

    protected function define(): void
    {
        $this->rel('proposal', 'client_proposal_list p ON p.id = b.proposal_id');
        $this->rel('school', 'customer_list c ON c.id = p.customer_id', 'proposal');
        $this->field('agreement_number', 'b.agreement_number', 'text', null, ['filter' => true, 'default' => true]);
        $this->field('agreement_date', 'b.agreement_date', 'date', null, ['filter' => true, 'default' => true]);
        $this->field('completion_date', 'b.completion_date', 'date', null, ['filter' => true]);
        $this->field('revision_no', 'b.revision_no', 'int');
        $this->field('customer_reference', 'b.customer_reference', 'text', null, ['default' => true]);
        $this->field('customer_reference_date', 'b.customer_reference_date', 'date');
        $this->field('client_signatory', 'b.client_signatory_name', 'name');
        $this->field('client_signatory_position', 'b.client_signatory_position', 'name');
        $this->field('client_signatory_nip', 'b.client_signatory_nip', 'text');
        $this->field('store_signatory', 'b.store_signatory_name', 'name');
        $this->field('addendum_count', '(SELECT COUNT(*) FROM agreement_addendum ad WHERE ad.agreement_id = b.id)', 'int');
        $this->proposalFields('proposal', 'p');
        $this->schoolFields('school', 'c', true);
        $this->markDefault('proposal.proposal_number', 'proposal.grand_total');
    }
}
