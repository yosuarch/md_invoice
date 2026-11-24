<?php

declare(strict_types=1);

namespace App\Models;

/**
 * agreement_addendum: Adendum SPK, an agreed change of an SPK before invoicing (append-only; written by
 * App\Services\AgreementService::recordAddendum() when a changed proposal is approved again).
 */
class AgreementAddendumModel extends BaseModel
{
    protected $table           = 'agreement_addendum';
    protected $useSoftDeletes  = false;
    protected $updatedField    = '';
    protected array $lowercase = ['client_signatory_name', 'client_signatory_position', 'store_signatory_name', 'store_signatory_position'];
    protected $allowedFields   = [
        'agreement_id', 'addendum_no', 'addendum_number', 'addendum_date', 'reason', 'from_revision', 'to_revision',
        'old_grand_total', 'new_grand_total', 'budget_reference', 'client_signatory_name', 'client_signatory_position',
        'client_signatory_nip', 'store_signatory_name', 'store_signatory_position', 'created_by',
    ];
    protected array $nullable = ['reason', 'from_revision', 'budget_reference', 'client_signatory_position', 'client_signatory_nip', 'store_signatory_position', 'created_by'];

    /**
     * Addenda of an agreement, oldest first.
     *
     * @param int $agreementId Agreement id.
     *
     * @return list<array<string, mixed>>
     */
    public function forAgreement(int $agreementId): array
    {
        return $this->where('agreement_id', $agreementId)->orderBy('addendum_no')->findAll();
    }
}
