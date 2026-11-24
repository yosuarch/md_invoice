<?php

declare(strict_types=1);

namespace App\Models;

/**
 * proposal_price_approval: append-only log of below-minimum price requests and management decisions
 * (REQUESTED / APPROVED / REJECTED, with the flagged lines as JSON). It is itself a log: no audit_log rows.
 */
class ProposalPriceApprovalModel extends BaseModel
{
    protected $table          = 'proposal_price_approval';
    protected $allowedFields  = ['proposal_id', 'action', 'lines', 'note', 'created_by'];
    protected $useSoftDeletes = false;
    protected $updatedField   = '';
    protected bool $audited   = false;
    protected array $nullable = ['lines', 'note', 'created_by'];

    /**
     * Log of a proposal, newest first, with user names; lines decoded.
     *
     * @param int $proposalId Proposal id.
     *
     * @return list<array<string, mixed>>
     */
    public function forProposal(int $proposalId): array
    {
        $rows = $this->select('proposal_price_approval.*, users.username, users.full_name')
            ->join('users', 'users.id = proposal_price_approval.created_by', 'left')
            ->where('proposal_id', $proposalId)
            ->orderBy('proposal_price_approval.id', 'DESC')
            ->findAll();

        foreach ($rows as &$row) {
            $row['lines'] = json_decode((string) $row['lines'], true) ?: [];
        }

        return $rows;
    }
}
