<?php

declare(strict_types=1);

namespace App\Models;

/**
 * contract_stage: payment stages (termin) of a PROJECT contract: DOWN_PAYMENT, PROGRESS (after a progress BAST),
 * RETENTION (after the final BAST and the maintenance period). Rules in App\Services\ContractStageService.
 */
class ContractStageModel extends BaseModel
{
    public const KINDS = ['DOWN_PAYMENT', 'PROGRESS', 'RETENTION'];

    protected $table          = 'contract_stage';
    protected $useSoftDeletes = false;
    protected array $lowercase = ['title', 'bast_received_by'];
    protected $allowedFields  = [
        'contract_id', 'stage_no', 'kind', 'title', 'percent', 'planned_date', 'guarantee_reference',
        'bast_number', 'bast_date', 'bast_received_by', 'work_progress', 'bast_note',
    ];
    protected array $nullable = ['planned_date', 'guarantee_reference', 'bast_number', 'bast_date', 'bast_received_by', 'work_progress', 'bast_note'];

    protected $validationRules = [
        'contract_id'  => 'required|is_natural_no_zero',
        'stage_no'     => 'required|is_natural_no_zero',
        'kind'         => 'required|in_list[DOWN_PAYMENT,PROGRESS,RETENTION]',
        'title'        => 'required|max_length[128]',
        'percent'      => 'required|decimal|greater_than[0]|less_than_equal_to[100]',
        'planned_date' => 'permit_empty|valid_date[Y-m-d]',
        'guarantee_reference' => 'permit_empty|max_length[128]',
        'bast_date'    => 'permit_empty|valid_date[Y-m-d]',
        'bast_received_by' => 'permit_empty|max_length[128]',
        'work_progress' => 'permit_empty|decimal|greater_than_equal_to[0]|less_than_equal_to[100]',
    ];

    /**
     * Stages of a contract with their (non-void) invoice, in order.
     *
     * @param int $contractId Contract id.
     *
     * @return list<array<string, mixed>> Rows + invoice_id, invoice_number, invoice_status, invoice_total.
     */
    public function forContract(int $contractId): array
    {
        return $this->select("contract_stage.*, i.id AS invoice_id, i.invoice_number, s.code AS invoice_status, i.grand_total AS invoice_total")
            ->join('invoice i', "i.contract_stage_id = contract_stage.id AND i.deleted_at IS NULL AND i.status_id <> (SELECT id FROM invoice_status WHERE code = 'VOID')", 'left')
            ->join('invoice_status s', 's.id = i.status_id', 'left')
            ->where('contract_stage.contract_id', $contractId)
            ->orderBy('contract_stage.stage_no')
            ->findAll();
    }
}
