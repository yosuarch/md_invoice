<?php

declare(strict_types=1);

namespace App\Models;

/**
 * contract_addendum: append-only record of an agreed contract change (ceiling, end date). Written by
 * App\Services\ContractService::addendum(); never updated or deleted (protection triggers).
 */
class ContractAddendumModel extends BaseModel
{
    protected $table          = 'contract_addendum';
    protected $useSoftDeletes = false;
    protected $updatedField   = '';
    protected array $lowercase = [];
    protected $allowedFields  = [
        'contract_id', 'addendum_no', 'addendum_number', 'addendum_date', 'reason', 'old_ceiling', 'new_ceiling',
        'old_end_date', 'new_end_date', 'prices', 'budget_reference', 'created_by',
    ];
    protected array $nullable = ['prices', 'budget_reference', 'created_by'];

    protected $validationRules = [
        'contract_id'   => 'required|is_natural_no_zero',
        'addendum_no'   => 'required|is_natural_no_zero',
        'addendum_date' => 'required|valid_date[Y-m-d]',
        'reason'        => 'required|max_length[2000]',
        'new_ceiling'   => 'required|decimal',
        'new_end_date'  => 'required|valid_date[Y-m-d]',
    ];

    /**
     * Addenda of a contract, oldest first.
     *
     * @param int $contractId Contract id.
     *
     * @return list<array<string, mixed>>
     */
    public function forContract(int $contractId): array
    {
        return $this->where('contract_id', $contractId)->orderBy('addendum_no')->findAll();
    }
}
