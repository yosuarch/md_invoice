<?php

declare(strict_types=1);

namespace App\Models;

/**
 * contract: an agreement of the store with a customer (orders = proposals), a vendor (orders = purchase orders) or
 * another party (no orders), with an optional value / ceiling, agreed prices and payment schedule (contract_stage).
 * Rules in App\Services\ContractService; drafts hold a DRAFT-<random> placeholder number, the KTR number is assigned
 * when management approves; uploading the signed scan activates it.
 */
class ContractModel extends BaseModel
{
    public const DRAFT_PREFIX = 'DRAFT-';

    public const STATUSES = ['DRAFT', 'APPROVED', 'ACTIVE', 'EXPIRED', 'COMPLETED', 'TERMINATED'];

    public const PARTIES = ['CUSTOMER', 'VENDOR', 'OTHER'];

    protected $table           = 'contract';
    protected array $lowercase = ['title', 'party_name', 'party_address', 'party_representative', 'client_signatory_name', 'client_signatory_position', 'store_signatory_name', 'store_signatory_position'];
    protected $allowedFields   = [
        'contract_number', 'party_type', 'customer_id', 'vendor_id', 'party_name', 'party_address', 'party_tax_id', 'party_representative',
        'title', 'scope_id', 'budget_ceiling', 'funding_source_id',
        'budget_reference', 'procurement_reference', 'procurement_date', 'start_date', 'end_date', 'exclusive', 'status',
        'sales_rep_id', 'client_signatory_name', 'client_signatory_position', 'client_signatory_nip', 'store_signatory_name',
        'store_signatory_position', 'contract_date', 'terms', 'notes', 'activated_at', 'activated_by', 'closed_at', 'closed_by',
        'close_reason', 'reminded_expiry_on', 'reminded_80_on', 'reminded_100_on', 'created_by',
    ];
    protected array $nullable = [
        'customer_id', 'vendor_id', 'party_name', 'party_address', 'party_tax_id', 'party_representative', 'budget_ceiling',
        'reminded_expiry_on', 'reminded_80_on', 'reminded_100_on', 'scope_id', 'funding_source_id', 'budget_reference', 'procurement_reference', 'procurement_date', 'sales_rep_id',
        'client_signatory_name', 'client_signatory_position', 'client_signatory_nip', 'store_signatory_name', 'store_signatory_position',
        'contract_date', 'terms', 'notes', 'activated_at', 'activated_by', 'closed_at', 'closed_by', 'close_reason', 'created_by',
    ];
    protected array $referencedBy = ['client_proposal_list' => 'contract_id'];

    protected $validationRules = [
        'contract_number'       => 'required|max_length[32]|is_unique[contract.contract_number,id,{id}]',
        'party_type'            => 'required|in_list[CUSTOMER,VENDOR,OTHER]',
        'customer_id'           => 'permit_empty|is_natural_no_zero|is_not_unique[customer_list.id]',
        'vendor_id'             => 'permit_empty|is_natural_no_zero|is_not_unique[vendor_list.id]',
        'party_name'            => 'permit_empty|max_length[150]',
        'party_address'         => 'permit_empty|max_length[1000]',
        'party_tax_id'          => 'permit_empty|max_length[32]',
        'party_representative'  => 'permit_empty|max_length[128]',
        'title'                 => 'required|max_length[200]',
        'scope_id'              => 'permit_empty|is_natural_no_zero|is_not_unique[contract_scope.id]',
        'budget_ceiling'        => 'permit_empty|decimal|greater_than[0]',
        'funding_source_id'     => 'permit_empty|is_natural_no_zero|is_not_unique[funding_source.id]',
        'budget_reference'      => 'permit_empty|max_length[64]',
        'procurement_reference' => 'permit_empty|max_length[128]',
        'procurement_date'      => 'permit_empty|valid_date[Y-m-d]',
        'start_date'            => 'required|valid_date[Y-m-d]',
        'end_date'              => 'required|valid_date[Y-m-d]',
        'exclusive'             => 'permit_empty|in_list[0,1]',
        'status'                => 'required|in_list[DRAFT,APPROVED,ACTIVE,EXPIRED,COMPLETED,TERMINATED]',
        'sales_rep_id'          => 'permit_empty|is_natural_no_zero|is_not_unique[sales_representative.id]',
        'client_signatory_name' => 'permit_empty|max_length[128]',
        'client_signatory_position' => 'permit_empty|max_length[64]',
        'client_signatory_nip'  => 'permit_empty|max_length[32]',
        'store_signatory_name'  => 'permit_empty|max_length[128]',
        'store_signatory_position' => 'permit_empty|max_length[64]',
        'contract_date'         => 'permit_empty|valid_date[Y-m-d]',
        'terms'                 => 'permit_empty|max_length[10000]',
        'notes'                 => 'permit_empty|max_length[5000]',
    ];

    /**
     * Query with customer, scope, funding source and sales rep.
     *
     * @return $this
     */
    public function withDetails(): self
    {
        return $this->select('contract.*, customer_list.cl_organization_name AS customer_name, customer_list.npsn, customer_list.school_status,'
                . ' vendor_list.vd_name AS vendor_name, COALESCE(customer_list.cl_organization_name, vendor_list.vd_name, contract.party_name) AS party_label,'
                . ' contract_scope.code AS scope_code, contract_scope.name AS scope_name, funding_source.code AS funding_source_code,'
                . ' funding_source.name AS funding_source_name, sales_representative.rep_name,'
                . ' (SELECT COUNT(*) FROM contract_stage cs WHERE cs.contract_id = contract.id) AS stage_count')
            ->join('customer_list', 'customer_list.id = contract.customer_id', 'left')
            ->join('vendor_list', 'vendor_list.id = contract.vendor_id', 'left')
            ->join('contract_scope', 'contract_scope.id = contract.scope_id', 'left')
            ->join('funding_source', 'funding_source.id = contract.funding_source_id', 'left')
            ->join('sales_representative', 'sales_representative.id = contract.sales_rep_id', 'left');
    }

    /**
     * List query with filters, newest first.
     *
     * @param array{q?: string, status?: string, party?: string, customer?: int|string} $filters status: a STATUSES code,
     *        'expired' (active, past the end date), 'expiring' (active, ends within the configured days),
     *        'attention' (approved, or active and ending soon) or ''.
     *
     * @return $this
     */
    public function search(array $filters): self
    {
        $this->withDetails()->orderBy('contract.id', 'DESC');
        $q     = trim((string) ($filters['q'] ?? ''));
        $today = date('Y-m-d');

        if ($q !== '') {
            $this->groupStart()->like('contract.contract_number', $q)->orLike('contract.title', $q)
                ->orLike('customer_list.cl_organization_name', $q)->orLike('customer_list.npsn', $q)
                ->orLike('vendor_list.vd_name', $q)->orLike('contract.party_name', $q)->groupEnd();
        }

        $status = (string) ($filters['status'] ?? '');

        if ($status === 'expired' || $status === 'EXPIRED') {
            $this->groupStart()->where('contract.status', 'EXPIRED')->orGroupStart()->where('contract.status', 'ACTIVE')->where('contract.end_date <', $today)->groupEnd()->groupEnd();
        } elseif ($status === 'expiring') {
            $this->where('contract.status', 'ACTIVE')->where('contract.end_date >=', $today)
                ->where('contract.end_date <=', date('Y-m-d', strtotime('+' . config('Contracts')->expiringDays . ' days')));
        } elseif ($status === 'attention') {
            // Dashboard: approved and waiting for the signed scan, or active and ending soon.
            $this->groupStart()->where('contract.status', 'APPROVED')->orGroupStart()->where('contract.status', 'ACTIVE')
                ->where('contract.end_date <=', date('Y-m-d', strtotime('+' . config('Contracts')->expiringDays . ' days')))->groupEnd()->groupEnd();
        } elseif ($status === 'ACTIVE') {
            $this->where('contract.status', 'ACTIVE')->where('contract.end_date >=', $today);
        } elseif (in_array($status, self::STATUSES, true)) {
            $this->where('contract.status', $status);
        }

        if (in_array($filters['party'] ?? '', self::PARTIES, true)) {
            $this->where('contract.party_type', $filters['party']);
        }

        if ((int) ($filters['customer'] ?? 0) > 0) {
            $this->where('contract.customer_id', (int) $filters['customer']);
        }

        return $this;
    }

    /**
     * Number to show: the KTR number, or "Draft #id".
     *
     * @param array<string, mixed> $contract Contract row.
     *
     * @return string
     */
    public static function displayNumber(array $contract): string
    {
        return str_starts_with((string) $contract['contract_number'], self::DRAFT_PREFIX) ? lang('Contracts.draftNumber', [$contract['id']]) : (string) $contract['contract_number'];
    }

    /**
     * Status for display: ACTIVE past its end date shows as EXPIRED.
     *
     * @param array<string, mixed> $contract Contract row.
     * @param string|null          $today    Y-m-d (default today).
     *
     * @return string DRAFT | APPROVED | ACTIVE | EXPIRED | COMPLETED | TERMINATED
     */
    public static function displayStatus(array $contract, ?string $today = null): string
    {
        // EXPIRED is stored by contracts:check; until it runs, an active contract past its end date shows expired too.
        return $contract['status'] === 'ACTIVE' && $contract['end_date'] < ($today ?? date('Y-m-d')) ? 'EXPIRED' : (string) $contract['status'];
    }

    /**
     * Active (not expired) contracts of a customer (or vendor) for selects: id => "KTR… · title".
     *
     * @param int    $customerId Customer id (or vendor id with $party VENDOR).
     * @param string $party      CUSTOMER | VENDOR.
     *
     * @return array<int, string>
     */
    public function activeOptions(int $customerId, string $party = 'CUSTOMER'): array
    {
        $out = [];
        $key = $party === 'VENDOR' ? 'vendor_id' : 'customer_id';

        foreach ($this->where([$key => $customerId, 'party_type' => $party, 'status' => 'ACTIVE'])->where('end_date >=', date('Y-m-d'))->orderBy('id', 'DESC')->findAll() as $c) {
            $out[(int) $c['id']] = $c['contract_number'] . ' · ' . up($c['title']);
        }

        return $out;
    }
}
