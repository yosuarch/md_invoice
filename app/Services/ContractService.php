<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ContractAddendumModel;
use App\Models\ContractModel;
use App\Models\ContractPriceModel;
use App\Models\CustomerModel;
use App\Models\FundingSourceModel;
use CodeIgniter\Database\BaseConnection;
use Config\Contracts;
use RuntimeException;

/**
 * Contracts (Kontrak): an agreement of the store with anyone:
 * - CUSTOMER: orders = proposals (approved + in negotiation reserve the value); optional payment schedule (stages);
 * - VENDOR: orders = purchase orders (sent, not cancelled); agreed prices = agreed purchase prices;
 * - OTHER: a free-text party; no linked orders.
 * Value / ceiling and agreed prices are optional. Rules (compliance.md §6): with state money (customer contracts:
 * BOS / APBD / APBN, or a public school without funding source) no exclusivity, the customer's procurement reference
 * before approval, start and end within one fiscal year.
 * Lifecycle: DRAFT (editable) → APPROVED (contracts.approve: KTR number, PDF to sign) → ACTIVE (when the signed scan is
 * uploaded, or by management with a reason) → EXPIRED (end date passed; contracts:check) / COMPLETED / TERMINATED.
 * Value, end date and agreed prices of an active / expired contract change only by a numbered addendum (append-only);
 * an addendum that extends an expired contract makes it active again.
 */
final class ContractService
{
    /** Header fields accepted from the form. */
    public const FIELDS = [
        'party_type', 'customer_id', 'vendor_id', 'party_name', 'party_address', 'party_tax_id', 'party_representative',
        'title', 'scope_id', 'budget_ceiling', 'funding_source_id', 'budget_reference',
        'procurement_reference', 'procurement_date', 'start_date', 'end_date', 'exclusive', 'sales_rep_id',
        'client_signatory_name', 'client_signatory_position', 'client_signatory_nip', 'store_signatory_name',
        'store_signatory_position', 'contract_date', 'terms', 'notes',
    ];

    /** Fields that may still change on an ACTIVE contract (the rest only through an addendum). */
    public const ACTIVE_FIELDS = ['notes', 'sales_rep_id', 'client_signatory_name', 'client_signatory_position', 'client_signatory_nip', 'store_signatory_name', 'store_signatory_position'];

    public function __construct(private readonly ContractModel $contracts = new ContractModel())
    {
    }

    /**
     * Whether a contract is paid with state money.
     *
     * @param string|null  $fundingCode  Funding source code (null = none).
     * @param string|null  $schoolStatus Customer school status (PUBLIC / PRIVATE / null).
     * @param list<string> $stateCodes   Config\Contracts::$stateFunding.
     *
     * @return bool
     */
    public static function isStateFunded(?string $fundingCode, ?string $schoolStatus, array $stateCodes): bool
    {
        return $fundingCode !== null && $fundingCode !== '' ? in_array($fundingCode, $stateCodes, true) : $schoolStatus === 'PUBLIC';
    }

    /**
     * Header errors the model rules cannot express (pure).
     *
     * @param array<string, mixed> $data  Header values (start_date, end_date, exclusive).
     * @param bool                 $state State money.
     *
     * @return array<string, string> field => language key
     */
    public static function headerErrors(array $data, bool $state): array
    {
        $errors = [];
        $start  = (string) ($data['start_date'] ?? '');
        $end    = (string) ($data['end_date'] ?? '');

        if ($start !== '' && $end !== '' && $end < $start) {
            $errors['end_date'] = 'Contracts.endBeforeStart';
        } elseif ($state && $start !== '' && $end !== '' && substr($start, 0, 4) !== substr($end, 0, 4)) {
            $errors['end_date'] = 'Contracts.stateFiscalYear';
        }

        if ($state && (int) ($data['exclusive'] ?? 0) === 1) {
            $errors['exclusive'] = 'Contracts.stateNoExclusive';
        }

        return $errors;
    }

    /**
     * What is missing to activate a contract (pure).
     *
     * @param array<string, mixed> $contract Contract row.
     * @param bool                 $state    State money.
     * @param string               $today    Y-m-d.
     *
     * @return array<string, string> field => language key
     */
    public static function activationErrors(array $contract, bool $state, string $today): array
    {
        $errors = [];

        if ($state && trim((string) ($contract['procurement_reference'] ?? '')) === '') {
            $errors['procurement_reference'] = 'Contracts.needProcurementReference';
        }

        if (trim((string) ($contract['client_signatory_name'] ?? '')) === '') {
            $errors['client_signatory_name'] = 'Contracts.needClientSignatory';
        }

        if (trim((string) ($contract['store_signatory_name'] ?? '')) === '') {
            $errors['store_signatory_name'] = 'Contracts.needStoreSignatory';
        }

        if ((string) $contract['end_date'] < $today) {
            $errors['end_date'] = 'Contracts.endInPast';
        }

        return $errors;
    }

    /**
     * Whether an order of $amount fits under the ceiling next to what is already reserved (pure).
     *
     * @param string $ceiling  Budget ceiling.
     * @param string $reserved Approved + in negotiation (without this order).
     * @param string $amount   This order's total.
     *
     * @return bool
     */
    public static function fitsCeiling(string $ceiling, string $reserved, string $amount): bool
    {
        return bccomp(bcadd($reserved, $amount, 2), $ceiling, 2) <= 0;
    }

    /**
     * Call-off orders closer together than $days (possible splitting of one need), pure.
     *
     * @param list<array{id: int|string, date: string}> $orders Call-offs with their creation date (Y-m-d ...).
     * @param int                                      $days   Window.
     *
     * @return list<array{0: int, 1: int}> Pairs of order ids.
     */
    public static function closeOrders(array $orders, int $days): array
    {
        usort($orders, static fn (array $a, array $b): int => strcmp((string) $a['date'], (string) $b['date']));
        $pairs = [];

        for ($i = 1, $n = count($orders); $i < $n; $i++) {
            $gap = (strtotime(substr((string) $orders[$i]['date'], 0, 10)) - strtotime(substr((string) $orders[$i - 1]['date'], 0, 10))) / 86400;

            if ($gap < $days) {
                $pairs[] = [(int) $orders[$i - 1]['id'], (int) $orders[$i]['id']];
            }
        }

        return $pairs;
    }

    /**
     * Whether a stored contract is paid with state money.
     *
     * @param array<string, mixed> $contract Contract row (funding_source_id, customer_id).
     *
     * @return bool
     */
    public function stateFunded(array $contract): bool
    {
        if (($contract['party_type'] ?? 'CUSTOMER') !== 'CUSTOMER' || empty($contract['customer_id'])) {
            return false;
        }

        $code   = ! empty($contract['funding_source_id']) ? ((new FundingSourceModel())->find((int) $contract['funding_source_id'])['code'] ?? null) : null;
        $status = (new CustomerModel())->find((int) $contract['customer_id'])['school_status'] ?? null;

        return self::isStateFunded($code, $status, config(Contracts::class)->stateFunding);
    }

    /**
     * Create a DRAFT contract (placeholder number).
     *
     * @param array<string, mixed> $data   FIELDS.
     * @param int                  $userId Creating user.
     *
     * @return int Contract id.
     *
     * @throws ValidationFailed
     */
    public function create(array $data, int $userId): int
    {
        $data = $this->clean($data);
        $this->assertHeader($data);

        $id = $this->contracts->insert($data + [
            'contract_number' => ContractModel::DRAFT_PREFIX . bin2hex(random_bytes(6)),
            'status'          => 'DRAFT',
            'created_by'      => $userId,
        ]);

        if ($id === false) {
            throw new ValidationFailed($this->contracts->errors());
        }

        return (int) $id;
    }

    /**
     * Update a contract: everything while DRAFT; only notes, sales rep and signatories while ACTIVE.
     *
     * @param int                  $id   Contract id.
     * @param array<string, mixed> $data FIELDS.
     *
     * @return void
     *
     * @throws ValidationFailed|RuntimeException
     */
    public function update(int $id, array $data): void
    {
        Transaction::run(function (BaseConnection $db) use ($id, $data): void {
            $contract = $this->lock($db, $id);

            if ($contract['status'] === 'DRAFT') {
                $data = $this->clean($data);
                $this->assertHeader($data);
            } elseif ($contract['status'] === 'APPROVED') {
                $data = array_intersect_key($this->clean($data + $contract), array_flip(['notes', 'sales_rep_id']));
            } elseif (in_array($contract['status'], ['ACTIVE', 'EXPIRED'], true)) {
                $data = array_intersect_key($this->clean($data + $contract), array_flip(self::ACTIVE_FIELDS));
            } else {
                throw new RuntimeException(lang('Contracts.closedNoEdit'));
            }

            if (! $this->contracts->update($id, $data + ['id' => $id])) {
                throw new ValidationFailed($this->contracts->errors());
            }
        });
    }

    /**
     * What is missing before a draft can be approved (language keys): header, signatories, state money, payment plan.
     *
     * @param array<string, mixed> $contract Contract row.
     *
     * @return array<string, string>
     */
    public function missing(array $contract): array
    {
        $state  = $this->stateFunded($contract);
        $errors = self::headerErrors($contract, $state) + self::activationErrors($contract, $state, date('Y-m-d'));
        $plan   = (new \App\Models\ContractStageModel())->where('contract_id', (int) $contract['id'])->orderBy('stage_no')->findAll();

        if ($plan !== []) {
            foreach (ContractStageService::planErrors(array_map(static fn (array $s): array => ['kind' => $s['kind'], 'percent' => (string) $s['percent']], $plan), true) as $i => $key) {
                $errors['stages' . $i] = $key;
            }
        }

        return $errors;
    }

    /**
     * Approve a DRAFT contract (contracts.approve): checks, KTR number, contract date. The PDF can then be signed;
     * uploading the signed scan activates the contract (onSignedScan()).
     *
     * @param int $id     Contract id.
     * @param int $userId Current user.
     *
     * @return string Contract number.
     *
     * @throws ValidationFailed|RuntimeException
     */
    public function approve(int $id, int $userId): string
    {
        return Transaction::run(function (BaseConnection $db) use ($id, $userId): string {
            $contract = $this->lock($db, $id);

            if ($contract['status'] !== 'DRAFT') {
                throw new RuntimeException(lang('Contracts.onlyDraft'));
            }

            $errors = $this->missing($contract);

            if ($errors !== []) {
                throw new ValidationFailed(array_map(static fn (string $key): string => lang($key), $errors));
            }

            $number = (new DocumentSequence())->next('KTR');
            $this->contracts->update($id, [
                'id' => $id, 'contract_number' => $number, 'status' => 'APPROVED', 'contract_date' => $contract['contract_date'] ?: date('Y-m-d'),
                'activated_by' => $userId,
            ]);
            $this->signTask($contract, $number);

            return $number;
        });
    }

    /**
     * Task for the contract's owner (sales rep's account, else the creator) after approval: print, have it signed
     * and upload the signed scan (the upload activates the contract). Due in 7 days; completed with the contract
     * or by hand.
     *
     * @param array<string, mixed> $contract Contract row (before approval).
     * @param string               $number   New contract number.
     *
     * @return void
     */
    private function signTask(array $contract, string $number): void
    {
        $owner = 0;

        if (! empty($contract['sales_rep_id'])) {
            $owner = (int) ((new \App\Models\SalesRepModel())->find((int) $contract['sales_rep_id'])['user_id'] ?? 0);
        }

        $owner = $owner ?: (int) ($contract['created_by'] ?? 0);

        if ($owner === 0) {
            return;
        }

        (new \App\Models\ActivityModel())->insert([
            'customer_id'   => $contract['party_type'] === 'CUSTOMER' ? $contract['customer_id'] : null,
            'contract_id'   => $contract['id'],
            'activity_type' => 'TASK',
            'priority'      => 'HIGH',
            'subject'       => mb_substr(lang('Contracts.signTask', [$number, up((string) $contract['title'])], 'id'), 0, 200),
            'due_on'        => date('Y-m-d', strtotime('+7 days')),
            'assigned_to'   => $owner,
            'created_by'    => $owner,
        ]);
    }

    /**
     * Activate an APPROVED contract: automatically when the signed scan is uploaded, or by management without a scan
     * (reason required, kept in the notes).
     *
     * @param int         $id     Contract id.
     * @param int         $userId Current user.
     * @param string|null $reason Reason when there is no signed scan (null = called for an uploaded scan).
     *
     * @return void
     *
     * @throws ValidationFailed|RuntimeException
     */
    public function activate(int $id, int $userId, ?string $reason = null): void
    {
        if ($reason !== null && trim($reason) === '') {
            throw new ValidationFailed(['reason' => lang('Messages.enterReason')]);
        }

        Transaction::run(function (BaseConnection $db) use ($id, $userId, $reason): void {
            $contract = $this->lock($db, $id);

            if ($contract['status'] !== 'APPROVED') {
                throw new RuntimeException(lang('Contracts.activateOnlyApproved'));
            }

            $update = ['status' => 'ACTIVE', 'activated_at' => date('Y-m-d H:i:s')];

            if ($reason !== null) {
                $update['notes'] = trim(($contract['notes'] ? $contract['notes'] . "\n" : '') . lang('Contracts.activatedWithoutScanNote', [trim($reason)], 'id'));
            }

            $this->contracts->update($id, $update);

            // The "have it signed" task of the approval is done now.
            $task = (new \App\Models\ActivityModel())->where(['contract_id' => $id, 'activity_type' => 'TASK', 'done_at' => null])
                ->where('subject', mb_substr(lang('Contracts.signTask', [$contract['contract_number'], up((string) $contract['title'])], 'id'), 0, 200))->first();

            if ($task !== null) {
                (new \App\Models\ActivityModel())->update((int) $task['id'], [
                    'id' => (int) $task['id'], 'done_at' => date('Y-m-d H:i:s'),
                    'outcome' => lang($reason === null ? 'Contracts.signTaskDone' : 'Contracts.signTaskDoneNoScan', [], 'id'),
                ]);
            }

            if (! empty($contract['created_by']) && (int) $contract['created_by'] !== $userId) {
                (new NotificationService())->notifyUser((int) $contract['created_by'], 'contractActivated', [$contract['contract_number'], up((string) $contract['title'])], 'contracts/' . $id);
            }
        });
    }

    /**
     * Called after a file was attached to a contract: an APPROVED contract becomes ACTIVE (the signed scan).
     *
     * @param int $id     Contract id.
     * @param int $userId Uploading user.
     *
     * @return bool Whether the contract was activated.
     */
    public function onSignedScan(int $id, int $userId): bool
    {
        $contract = $this->contracts->find($id);

        if ($contract === null || $contract['status'] !== 'APPROVED') {
            return false;
        }

        $this->activate($id, $userId);

        return true;
    }

    /**
     * Record an addendum of an ACTIVE / EXPIRED contract: new value, end date and / or agreed prices (append-only row).
     * Extending an expired contract to a date not yet passed makes it active again.
     *
     * @param int    $id              Contract id.
     * @param string $newCeiling      New ceiling ('' = unchanged).
     * @param string $newEnd          New end date ('' = unchanged).
     * @param string $reason          Why (required).
     * @param string $budgetReference Revised budget document (required when the ceiling rises with state money).
     * @param int    $userId          Current user.
     * @param list<array<string, mixed>> $prices Agreed price changes: product_id, variant_id, unit_price ('' = remove).
     *
     * @return int Addendum number (1, 2, ...).
     *
     * @throws ValidationFailed|RuntimeException
     */
    public function addendum(int $id, string $newCeiling, string $newEnd, string $reason, string $budgetReference, int $userId, array $prices = []): int
    {
        $reason          = trim($reason);
        $budgetReference = trim($budgetReference);

        if ($reason === '') {
            throw new ValidationFailed(['reason' => lang('Messages.enterReason')]);
        }

        return Transaction::run(function (BaseConnection $db) use ($id, $newCeiling, $newEnd, $reason, $budgetReference, $userId, $prices): int {
            $contract = $this->lock($db, $id);

            if (! in_array($contract['status'], ['ACTIVE', 'EXPIRED'], true)) {
                throw new RuntimeException(lang('Contracts.addendumOnlyActive'));
            }

            $oldCeiling = $contract['budget_ceiling'] === null ? '' : (string) $contract['budget_ceiling'];
            $ceiling    = trim(str_replace(',', '.', $newCeiling));
            $end        = trim($newEnd) === '' ? (string) $contract['end_date'] : trim($newEnd);
            $errors     = [];

            if ($ceiling !== '' && (! is_numeric($ceiling) || bccomp($ceiling, '0', 2) <= 0)) {
                $errors['new_ceiling'] = lang('Contracts.ceilingInvalid');
            } elseif ($ceiling !== '' && bccomp($ceiling, $this->usage($id)['reserved'], 2) < 0) {
                $errors['new_ceiling'] = lang('Contracts.ceilingBelowReserved', [format_idr($this->usage($id)['reserved'])]);
            }

            $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $end);

            if ($parsed === false || $parsed->format('Y-m-d') !== $end) {
                $errors['new_end_date'] = lang('Contracts.dateInvalid');
            } elseif (($headerError = self::headerErrors(['start_date' => $contract['start_date'], 'end_date' => $end], $this->stateFunded($contract))['end_date'] ?? null) !== null) {
                $errors['new_end_date'] = lang($headerError);
            }

            $ceilingChanged = ($ceiling === '') !== ($oldCeiling === '') || ($ceiling !== '' && $oldCeiling !== '' && bccomp($ceiling, $oldCeiling, 2) !== 0);
            $raised         = $ceiling !== '' && ($oldCeiling === '' || bccomp($ceiling, $oldCeiling, 2) > 0);

            if ($errors === [] && $raised && $budgetReference === '' && $this->stateFunded($contract)) {
                $errors['budget_reference'] = lang('Contracts.raiseNeedsBudget');
            }

            if ($errors !== []) {
                throw new ValidationFailed($errors);
            }

            $log = $this->applyPriceChanges($id, $prices);

            if (! $ceilingChanged && $end === $contract['end_date'] && $log === []) {
                throw new ValidationFailed(['new_ceiling' => lang('Contracts.addendumNoChange')]);
            }

            $no = $this->writeAddendum($db, $contract, $ceiling, $end, $reason, $budgetReference !== '' ? $budgetReference : null, $userId, $log !== [] ? $log : null);

            if ($contract['status'] === 'EXPIRED' && $end >= date('Y-m-d')) {
                $this->contracts->update($id, ['status' => 'ACTIVE', 'reminded_expiry_on' => null]);
            }

            return $no;
        });
    }

    /**
     * Close an ACTIVE contract: COMPLETED (work done) or TERMINATED (reason required). No new call-offs afterwards.
     *
     * @param int    $id       Contract id.
     * @param bool   $complete Completed (true) or terminated (false).
     * @param string $reason   Reason / note (required to terminate).
     * @param int    $userId   Current user.
     *
     * @return void
     */
    public function close(int $id, bool $complete, string $reason, int $userId): void
    {
        $reason = trim($reason);

        if (! $complete && $reason === '') {
            throw new ValidationFailed(['reason' => lang('Messages.enterReason')]);
        }

        Transaction::run(function (BaseConnection $db) use ($id, $complete, $reason, $userId): void {
            $contract = $this->lock($db, $id);

            if (! in_array($contract['status'], ['ACTIVE', 'EXPIRED'], true)) {
                throw new RuntimeException(lang('Contracts.closeOnlyActive'));
            }

            $this->contracts->update($id, [
                'status' => $complete ? 'COMPLETED' : 'TERMINATED', 'closed_at' => date('Y-m-d H:i:s'), 'closed_by' => $userId,
                'close_reason' => $reason !== '' ? mb_substr($reason, 0, 2000) : null,
            ]);
        });
    }

    /**
     * Draft contract from an approved proposal: customer, title, value = proposal total, funding, budget reference,
     * sales rep, validity (delivery date or +90 days; within the fiscal year with state money), SPK signatories and,
     * optionally, the lines' net prices as agreed prices. The proposal becomes its first order.
     *
     * @param int  $proposalId Proposal id (STORE_APPROVE, not linked to a contract).
     * @param bool $withPrices Copy the line prices as agreed prices.
     * @param int  $userId     Current user.
     *
     * @return int Contract id.
     *
     * @throws RuntimeException
     */
    public function fromProposal(int $proposalId, bool $withPrices, int $userId): int
    {
        $proposal = (new \App\Models\ProposalModel())->withDetails()->find($proposalId) ?? throw new RuntimeException(lang('Messages.notFoundProposal'));

        if ($proposal['status_code'] !== ProposalWorkflow::STORE_APPROVE) {
            throw new RuntimeException(lang('Contracts.fromProposalNotApproved'));
        }

        if (! empty($proposal['contract_id'])) {
            throw new RuntimeException(lang('Contracts.alreadyLinked'));
        }

        $today = date('Y-m-d');
        $end   = ! empty($proposal['delivery_date']) && $proposal['delivery_date'] >= $today ? $proposal['delivery_date'] : date('Y-m-d', strtotime('+90 days'));
        $data  = [
            'party_type' => 'CUSTOMER', 'customer_id' => (int) $proposal['customer_id'], 'title' => $proposal['cpl_proposal_title'],
            'budget_ceiling' => (string) $proposal['grand_total'], 'funding_source_id' => $proposal['funding_source_id'],
            'budget_reference' => $proposal['budget_reference'], 'sales_rep_id' => $proposal['sales_rep_id'],
            'start_date' => $today, 'end_date' => $end,
        ] + $this->defaults((int) $proposal['customer_id']);

        if ($this->stateFunded($data) && substr($end, 0, 4) !== substr($today, 0, 4)) {
            $data['end_date'] = substr($today, 0, 4) . '-12-31';
        }

        $lines = $withPrices ? (new \App\Models\ProposalItemModel())->where('proposal_id', $proposalId)->orderBy('id')->findAll() : [];

        return Transaction::run(function () use ($data, $lines, $proposalId, $userId): int {
            $id = $this->create($data, $userId);

            foreach ($lines as $line) {
                $this->upsertPrice($id, ['product_id' => $line['product_id'], 'variant_id' => $line['variant_id'] ?? null, 'unit_price' => self::netUnitPrice($line, 'cpi_quantity')]);
            }

            (new \App\Models\ProposalModel())->update($proposalId, ['contract_id' => $id]);

            return $id;
        });
    }

    /**
     * Draft supply contract from a sent purchase order: vendor, title, PO purchase prices as agreed prices (optional),
     * validity one year, no value limit. The PO becomes its first order.
     *
     * @param int  $poId       Purchase order id (sent, not cancelled, not linked).
     * @param bool $withPrices Copy the PO prices as agreed purchase prices.
     * @param int  $userId     Current user.
     *
     * @return int Contract id.
     *
     * @throws RuntimeException
     */
    public function fromPurchaseOrder(int $poId, bool $withPrices, int $userId): int
    {
        $po = (new \App\Models\PurchaseOrderModel())->find($poId) ?? throw new RuntimeException(lang('Purchases.notFound'));

        if (! in_array($po['status'], ['SENT', 'PARTIALLY_RECEIVED', 'RECEIVED'], true)) {
            throw new RuntimeException(lang('Contracts.fromPoNotSent'));
        }

        if (! empty($po['contract_id'])) {
            throw new RuntimeException(lang('Contracts.alreadyLinked'));
        }

        $vendor = (new \App\Models\VendorModel())->find((int) $po['vendor_id']);
        $data   = [
            'party_type' => 'VENDOR', 'vendor_id' => (int) $po['vendor_id'],
            'title' => lang('Contracts.supplyTitle', [(string) ($vendor['vd_name'] ?? '')], 'id'),
            'start_date' => date('Y-m-d'), 'end_date' => date('Y-m-d', strtotime('+1 year -1 day')),
        ] + $this->defaults(0, 'VENDOR');
        $lines = $withPrices ? (new \App\Models\PurchaseOrderItemModel())->where('purchase_order_id', $poId)->orderBy('id')->findAll() : [];

        return Transaction::run(function () use ($data, $lines, $poId, $userId): int {
            $id = $this->create($data, $userId);

            foreach ($lines as $line) {
                $this->upsertPrice($id, ['product_id' => $line['product_id'], 'variant_id' => $line['variant_id'] ?? null, 'unit_price' => self::netUnitPrice($line, 'quantity')]);
            }

            (new \App\Models\PurchaseOrderModel())->update($poId, ['id' => $poId, 'contract_id' => $id]);

            return $id;
        });
    }

    /**
     * Net unit price of a line (excl. tax, after its discount), pure.
     *
     * @param array<string, mixed> $line     Item line.
     * @param string               $qtyField Quantity column.
     *
     * @return string
     */
    public static function netUnitPrice(array $line, string $qtyField): string
    {
        $qty = (string) $line[$qtyField];

        return bccomp($qty, '0', 3) > 0
            ? bcdiv(bcsub(bcmul($qty, (string) $line['unit_price'], 6), (string) ($line['discount_amount'] ?? '0'), 6), $qty, 6)
            : (string) $line['unit_price'];
    }

    /**
     * Reminders due for a contract (pure): expiry soon, value 80 % / 100 % used; each once (markers).
     *
     * @param array<string, mixed> $contract Contract row (status, end_date, reminded_* markers).
     * @param float                $percent  Value used (0 when there is no value).
     * @param string               $today    Y-m-d.
     * @param int                  $days     Days before the end to remind.
     * @param int                  $warn     Warning percent.
     *
     * @return list<string> Reminder kinds: expiry, warn, full.
     */
    public static function remindersDue(array $contract, float $percent, string $today, int $days, int $warn): array
    {
        if ($contract['status'] !== 'ACTIVE' || $contract['end_date'] < $today) {
            return [];
        }

        $due = [];

        if (empty($contract['reminded_expiry_on']) && $contract['end_date'] <= date('Y-m-d', strtotime($today . ' +' . $days . ' days'))) {
            $due[] = 'expiry';
        }

        if ($percent >= 100 && empty($contract['reminded_100_on'])) {
            $due[] = 'full';
        } elseif ($percent >= $warn && empty($contract['reminded_80_on'])) {
            $due[] = 'warn';
        }

        return $due;
    }

    /**
     * Daily check (php spark contracts:check, also run lazily): ACTIVE past the end date → EXPIRED; ACTIVE customer
     * contracts with a value fully invoiced and paid → COMPLETED; reminder tasks + notifications for the owner
     * (sales rep's user, else the creator) 30 days before the end and at 80 % / 100 % of the value, each once.
     *
     * @param string|null $today Y-m-d (default today).
     *
     * @return array{expired: int, completed: int, reminders: int}
     */
    public function check(?string $today = null): array
    {
        $today  = $today ?? date('Y-m-d');
        $config = config(\Config\Contracts::class);
        $out    = ['expired' => 0, 'completed' => 0, 'reminders' => 0];

        foreach ($this->contracts->where('status', 'ACTIVE')->findAll() as $c) {
            $id = (int) $c['id'];

            if ($c['end_date'] < $today) {
                $this->contracts->update($id, ['status' => 'EXPIRED']);
                $this->remind($c, 'expired', $today);
                $out['expired']++;

                continue;
            }

            $usage = $this->usage($id);

            if ($c['party_type'] === 'CUSTOMER' && $usage['ceiling'] !== null && bccomp((string) $usage['ceiling'], '0', 2) > 0
                && bccomp($usage['invoiced'], (string) $usage['ceiling'], 2) >= 0 && bccomp($usage['paid'], $usage['invoiced'], 2) >= 0) {
                $this->contracts->update($id, ['status' => 'COMPLETED', 'closed_at' => date('Y-m-d H:i:s'), 'close_reason' => lang('Contracts.autoCompleted', [], 'id')]);
                $out['completed']++;

                continue;
            }

            foreach (self::remindersDue($c, (float) $usage['percent'], $today, $config->expiringDays, $config->warnPercent) as $kind) {
                $this->remind($c, $kind, $today);
                $this->contracts->update($id, [match ($kind) { 'expiry' => 'reminded_expiry_on', 'warn' => 'reminded_80_on', default => 'reminded_100_on' } => $today]);
                $out['reminders']++;
            }
        }

        return $out;
    }

    /**
     * Run check() at most once per hour (contracts list, dashboard); errors are logged, never shown.
     *
     * @return void
     */
    public function checkLazily(): void
    {
        try {
            $cache = \App\Filters\VerifyThrottle::cache(); // file cache when the app cache is the dummy handler

            if ($cache->get('contracts_checked') !== null) {
                return;
            }

            $cache->save('contracts_checked', 1, 3600);
            $this->check();
        } catch (\Throwable $e) {
            log_message('error', 'Contract check: ' . $e->getMessage());
        }
    }

    /**
     * Reminder task (HIGH, due today / at the end date) and notification for the contract owner.
     *
     * @param array<string, mixed> $contract Contract row.
     * @param string               $kind     expiry | warn | full | expired.
     * @param string               $today    Y-m-d.
     *
     * @return void
     */
    private function remind(array $contract, string $kind, string $today): void
    {
        $owner = null;

        if (! empty($contract['sales_rep_id'])) {
            $owner = (new \App\Models\SalesRepModel())->find((int) $contract['sales_rep_id'])['user_id'] ?? null;
        }

        $owner = (int) ($owner ?: $contract['created_by'] ?? 0);

        if ($owner === 0) {
            return;
        }

        $number = (string) $contract['contract_number'];
        $title  = up((string) $contract['title']);
        $model  = new \App\Models\ActivityModel();
        $model->insert([
            'customer_id'   => $contract['party_type'] === 'CUSTOMER' ? $contract['customer_id'] : null,
            'contract_id'   => $contract['id'],
            'activity_type' => 'TASK',
            'priority'      => 'HIGH',
            'subject'       => mb_substr(lang('Contracts.remind_' . $kind, [$number, $title], 'id'), 0, 200),
            'due_on'        => $kind === 'expiry' ? max($today, date('Y-m-d', strtotime($contract['end_date'] . ' -7 days'))) : $today,
            'assigned_to'   => $owner,
            'created_by'    => $owner,
        ]);
        (new NotificationService())->notifyUser($owner, 'contract' . ucfirst($kind), [$number, $title], 'contracts/' . $contract['id']);
    }

    /**
     * Ceiling use of a contract: approved and negotiating call-offs, invoiced, paid, remaining.
     *
     * @param int      $id      Contract id.
     * @param int|null $exclude Proposal left out of approved / negotiating (the one being checked).
     *
     * @return array{ceiling: string, approved: string, negotiating: string, reserved: string, invoiced: string, paid: string, remaining: string, percent: float, bar_approved: float, bar_negotiating: float}
     */
    public function usage(int $id, ?int $exclude = null): array
    {
        $db       = db_connect();
        $contract = $db->table('contract')->select('budget_ceiling, party_type')->where('id', $id)->get()->getRowArray();
        $ceiling  = $contract['budget_ceiling'] === null ? null : (string) $contract['budget_ceiling'];

        if (($contract['party_type'] ?? '') === 'VENDOR') {
            return $this->vendorUsage($id, $ceiling, $exclude);
        }

        $sum      = static function (array $codes) use ($db, $id, $exclude): string {
            $q = $db->table('client_proposal_list p')->select('COALESCE(SUM(p.grand_total), 0) AS t')
                ->join('client_proposal_status s', 's.id = p.status_id')
                ->where('p.contract_id', $id)->where('p.deleted_at', null)->whereIn('s.code', $codes);

            if ($exclude !== null) {
                $q->where('p.id !=', $exclude);
            }

            return (string) ($q->get()->getRow()->t ?? '0');
        };
        $approved    = $sum([ProposalWorkflow::STORE_APPROVE]);
        $negotiating = $sum([ProposalWorkflow::PROPOSE, ProposalWorkflow::UNDER_REVIEW]);
        $inv         = $db->query(
            'SELECT COALESCE(SUM(i.grand_total - i.credit_total), 0) AS invoiced, COALESCE(SUM(i.amount_paid + i.withheld_total - i.refunded_total), 0) AS paid'
            . ' FROM invoice i JOIN invoice_status s ON s.id = i.status_id JOIN client_proposal_list p ON p.id = i.proposal_id'
            . " WHERE p.contract_id = ? AND i.deleted_at IS NULL AND s.code NOT IN ('DRAFT', 'VOID')",
            [$id],
        )->getRowArray();
        $reserved = bcadd($approved, $negotiating, 2);

        return self::withBars([
            'ceiling'     => $ceiling,
            'approved'    => bcadd($approved, '0', 2),
            'negotiating' => bcadd($negotiating, '0', 2),
            'reserved'    => $reserved,
            'invoiced'    => bcadd((string) ($inv['invoiced'] ?? '0'), '0', 2),
            'paid'        => bcadd((string) ($inv['paid'] ?? '0'), '0', 2),
            'remaining'   => $ceiling === null ? null : bcsub($ceiling, $reserved, 2),
            'percent'     => $ceiling !== null && bccomp($ceiling, '0', 2) > 0 ? round((float) bcdiv(bcmul($reserved, '100', 4), $ceiling, 4), 1) : 0.0,
        ]);
    }

    /**
     * Value use of a vendor contract: sent (not cancelled) purchase orders; drafts are "in negotiation".
     *
     * @param int         $id      Contract id.
     * @param string|null $ceiling Value / ceiling.
     * @param int|null    $exclude Purchase order left out (the one being checked).
     *
     * @return array<string, mixed> Same keys as usage(); invoiced = received goods value, paid = 0 (no vendor bills yet).
     */
    private function vendorUsage(int $id, ?string $ceiling, ?int $exclude): array
    {
        $sum = static function (array $statuses) use ($id, $exclude): string {
            $q = db_connect()->table('purchase_order')->select('COALESCE(SUM(grand_total), 0) AS t')
                ->where('contract_id', $id)->where('deleted_at', null)->whereIn('status', $statuses);

            if ($exclude !== null) {
                $q->where('id !=', $exclude);
            }

            return bcadd((string) ($q->get()->getRow()->t ?? '0'), '0', 2);
        };
        $ordered  = $sum(['SENT', 'PARTIALLY_RECEIVED', 'RECEIVED']);
        $drafts   = $sum(['DRAFT']);
        $received = $sum(['RECEIVED']);

        return self::withBars([
            'ceiling' => $ceiling, 'approved' => $ordered, 'negotiating' => $drafts, 'reserved' => $ordered,
            'invoiced' => $received, 'paid' => '0.00',
            'remaining' => $ceiling === null ? null : bcsub($ceiling, $ordered, 2),
            'percent' => $ceiling !== null && bccomp($ceiling, '0', 2) > 0 ? round((float) bcdiv(bcmul($ordered, '100', 4), $ceiling, 4), 1) : 0.0,
        ]);
    }

    /**
     * Add the widths of the value bar (pure): bar_approved / bar_negotiating = share of the value in percent
     * (1 decimal, together at most 100).
     *
     * @param array<string, mixed> $usage usage() values.
     *
     * @return array<string, mixed>
     */
    public static function withBars(array $usage): array
    {
        $ceiling = $usage['ceiling'];
        $share   = static fn (string $v): float => $ceiling !== null && bccomp((string) $ceiling, '0', 2) > 0
            ? min(100.0, round((float) bcdiv(bcmul($v, '100', 6), (string) $ceiling, 6), 1))
            : 0.0;

        $usage['bar_approved']    = $share((string) $usage['approved']);
        $usage['bar_negotiating'] = min($share((string) $usage['negotiating']), 100.0 - $usage['bar_approved']);

        return $usage;
    }

    /**
     * Check that a proposal may be a call-off order of a contract (create / update): same customer, contract ACTIVE
     * and not past its end date.
     *
     * @param int      $contractId Contract id.
     * @param int      $customerId Proposal customer.
     * @param int|null $proposalId The proposal itself when it already exists (left out of the one-order check).
     *
     * @return string|null Error message, or null when allowed.
     */
    public function callOffError(int $contractId, int $customerId, ?int $proposalId = null): ?string
    {
        $contract = $this->contracts->find($contractId);

        if ($contract === null || $contract['party_type'] !== 'CUSTOMER' || (int) $contract['customer_id'] !== $customerId) {
            return lang('Contracts.callOffOtherCustomer');
        }

        $status = ContractModel::displayStatus($contract);

        if ($status !== 'ACTIVE') {
            return lang('Contracts.callOffNotActive', [code_label('contractStatus', $status)]);
        }

        // A project contract has one project order (its value is split into the payment stages).
        $others = db_connect()->table('client_proposal_list p')->join('client_proposal_status s', 's.id = p.status_id')
            ->where('p.contract_id', $contractId)->where('p.deleted_at', null)->whereNotIn('s.code', [ProposalWorkflow::CANCEL_BY_CLIENT, ProposalWorkflow::CANCEL_BY_STORE]);

        if ($proposalId !== null) {
            $others->where('p.id !=', $proposalId);
        }

        if (self::hasSchedule($contractId) && $others->countAllResults() > 0) {
            return lang('Contracts.projectOneOrder');
        }

        return null;
    }

    /**
     * Ceiling check when a call-off is sent or approved: the contract must still take orders and the orders together
     * (approved + in negotiation, without this one) plus this order must fit the ceiling.
     *
     * @param int    $contractId Contract id.
     * @param int    $proposalId Proposal id.
     * @param int    $customerId Proposal customer.
     * @param string $amount     Proposal grand total.
     *
     * @return void
     *
     * @throws RuntimeException
     */
    public function assertCallOff(int $contractId, int $proposalId, int $customerId, string $amount): void
    {
        $error = $this->callOffError($contractId, $customerId, $proposalId);

        if ($error !== null) {
            throw new RuntimeException($error);
        }

        $usage = $this->usage($contractId, $proposalId);

        if ($usage['ceiling'] !== null && ! self::fitsCeiling($usage['ceiling'], $usage['reserved'], $amount)) {
            throw new RuntimeException(lang('Contracts.overCeiling', [format_idr($amount), format_idr(bcsub($usage['ceiling'], $usage['reserved'], 2))]));
        }
    }

    /**
     * Whether a contract has a payment schedule (stages): then it takes one order, invoiced per stage.
     *
     * @param int $contractId Contract id.
     *
     * @return bool
     */
    public static function hasSchedule(int $contractId): bool
    {
        return db_connect()->table('contract_stage')->where('contract_id', $contractId)->countAllResults() > 0;
    }

    /**
     * Check that a purchase order may belong to a vendor contract: same vendor, contract ACTIVE and not expired.
     *
     * @param int $contractId Contract id.
     * @param int $vendorId   PO vendor.
     *
     * @return string|null Error message, or null when allowed.
     */
    public function poError(int $contractId, int $vendorId): ?string
    {
        $contract = $this->contracts->find($contractId);

        if ($contract === null || $contract['party_type'] !== 'VENDOR' || (int) $contract['vendor_id'] !== $vendorId) {
            return lang('Contracts.poOtherVendor');
        }

        $status = ContractModel::displayStatus($contract);

        return $status === 'ACTIVE' ? null : lang('Contracts.callOffNotActive', [code_label('contractStatus', $status)]);
    }

    /**
     * Value check when a purchase order of a vendor contract is sent.
     *
     * @param int    $contractId Contract id.
     * @param int    $poId       Purchase order id.
     * @param int    $vendorId   PO vendor.
     * @param string $amount     PO grand total.
     *
     * @return void
     *
     * @throws RuntimeException
     */
    public function assertPo(int $contractId, int $poId, int $vendorId, string $amount): void
    {
        $error = $this->poError($contractId, $vendorId);

        if ($error !== null) {
            throw new RuntimeException($error);
        }

        $usage = $this->usage($contractId, $poId);

        if ($usage['ceiling'] !== null && ! self::fitsCeiling($usage['ceiling'], $usage['reserved'], $amount)) {
            throw new RuntimeException(lang('Contracts.overCeiling', [format_idr($amount), format_idr(bcsub($usage['ceiling'], $usage['reserved'], 2))]));
        }
    }

    /**
     * The one active contract of a party with room left, or null (auto-link of new orders).
     *
     * @param string $party CUSTOMER | VENDOR.
     * @param int    $id    Customer / vendor id.
     *
     * @return array<string, mixed>|null
     */
    public function autoContract(string $party, int $id): ?array
    {
        $candidates = [];

        foreach ((new ContractModel())->where([$party === 'VENDOR' ? 'vendor_id' : 'customer_id' => $id, 'party_type' => $party, 'status' => 'ACTIVE'])
            ->where('end_date >=', date('Y-m-d'))->findAll() as $c) {
            $usage = $this->usage((int) $c['id']);

            if (($usage['remaining'] === null || bccomp((string) $usage['remaining'], '0', 2) > 0) && ! ($party === 'CUSTOMER' && self::hasSchedule((int) $c['id']) && bccomp($usage['reserved'], '0', 2) > 0)) {
                $candidates[] = $c;
            }
        }

        return count($candidates) === 1 ? $candidates[0] : null;
    }

    /**
     * Agreed price of a line: the variant's own price, else the product's ('' variant key 0), else null (pure).
     *
     * @param array<string, string> $map       ContractPriceModel::priceMap().
     * @param int                   $productId Product id.
     * @param int|null              $variantId Variant id.
     *
     * @return string|null
     */
    public static function agreedPrice(array $map, int $productId, ?int $variantId): ?string
    {
        return $map[$productId . ':' . (int) $variantId] ?? $map[$productId . ':0'] ?? null;
    }

    /**
     * Call-off lines above the agreed contract price (net unit price excl. tax after discount), pure.
     *
     * @param array<string, string>      $map   ContractPriceModel::priceMap().
     * @param list<array<string, mixed>> $lines Prepared lines (product_id, variant_id, quantity, unit_price, discount_amount, item_title).
     *
     * @return array<string, string> "items.N" => language key + params as [key, title, agreed].
     */
    public static function priceViolations(array $map, array $lines): array
    {
        $out = [];

        foreach ($lines as $i => $line) {
            $agreed = self::agreedPrice($map, (int) $line['product_id'], isset($line['variant_id']) ? (int) $line['variant_id'] : null);
            $qty    = (string) $line['quantity'];

            if ($agreed === null || bccomp($qty, '0', 3) <= 0) {
                continue;
            }

            $net = bcdiv(bcsub(bcmul($qty, (string) $line['unit_price'], 6), (string) ($line['discount_amount'] ?? '0'), 6), $qty, 6);

            if (bccomp($net, bcadd($agreed, '0.005', 6), 6) > 0) {
                $out['items.' . ($i + 1)] = $agreed;
            }
        }

        return $out;
    }

    /**
     * Check the lines of a call-off order against the agreed contract prices.
     *
     * @param int                        $contractId Contract id.
     * @param list<array<string, mixed>> $lines      Prepared lines.
     *
     * @return array<string, string> field => message
     */
    public function priceErrors(int $contractId, array $lines): array
    {
        $errors = [];

        foreach (self::priceViolations((new ContractPriceModel())->priceMap($contractId), $lines) as $field => $agreed) {
            $n               = (int) substr($field, 6);
            $errors[$field]  = lang('Messages.line', [$n, lang('Contracts.aboveAgreedPrice', [format_price($agreed)])]);
        }

        return $errors;
    }

    /**
     * Add or change an agreed price while the contract is a DRAFT.
     *
     * @param int                  $contractId Contract id.
     * @param array<string, mixed> $data       product_id, variant_id, unit_price, note.
     *
     * @return void
     *
     * @throws ValidationFailed|RuntimeException
     */
    public function savePrice(int $contractId, array $data): void
    {
        Transaction::run(function (BaseConnection $db) use ($contractId, $data): void {
            if ($this->lock($db, $contractId)['status'] !== 'DRAFT') {
                throw new RuntimeException(lang('Contracts.pricesByAddendum'));
            }

            $this->upsertPrice($contractId, $data);
        });
    }

    /**
     * Remove an agreed price while the contract is a DRAFT.
     *
     * @param int $contractId Contract id.
     * @param int $priceId    Price row id.
     *
     * @return void
     */
    public function deletePrice(int $contractId, int $priceId): void
    {
        Transaction::run(function (BaseConnection $db) use ($contractId, $priceId): void {
            if ($this->lock($db, $contractId)['status'] !== 'DRAFT') {
                throw new RuntimeException(lang('Contracts.pricesByAddendum'));
            }

            $model = new ContractPriceModel();
            $row   = $model->where('contract_id', $contractId)->find($priceId) ?? throw new RuntimeException(lang('Contracts.notFound'));
            $model->delete((int) $row['id']);
        });
    }

    /**
     * Apply agreed price changes (inside an addendum): '' price removes the product from the price list.
     *
     * @param int                        $id      Contract id.
     * @param list<array<string, mixed>> $changes Rows: product_id, variant_id, unit_price.
     *
     * @return list<array<string, mixed>> Changes made (title, old, new) for the addendum.
     */
    private function applyPriceChanges(int $id, array $changes): array
    {
        $model = new ContractPriceModel();
        $old   = $model->priceMap($id);
        $log   = [];

        foreach ($changes as $c) {
            $productId = (int) ($c['product_id'] ?? 0);
            $variantId = (int) ($c['variant_id'] ?? 0) ?: null;
            $key       = $productId . ':' . (int) $variantId;
            $price     = trim(str_replace(',', '.', (string) ($c['unit_price'] ?? '')));
            $before    = $old[$key] ?? null;

            if ($productId === 0 || ($price === '' && $before === null) || ($before !== null && $price !== '' && is_numeric($price) && bccomp($price, $before, 6) === 0)) {
                continue;
            }

            if ($price === '') {
                $row = $model->where(['contract_id' => $id, 'product_id' => $productId, 'variant_key' => (int) $variantId])->first();
                $model->delete((int) $row['id']);
            } else {
                $this->upsertPrice($id, ['product_id' => $productId, 'variant_id' => $variantId, 'unit_price' => $price]);
            }

            $log[] = ['product_id' => $productId, 'variant_id' => $variantId, 'title' => $this->lineTitle($productId, $variantId), 'old' => $before, 'new' => $price === '' ? null : bcadd($price, '0', 6)];
        }

        return $log;
    }

    /**
     * Default signatories and clauses for a new contract (like the SPK; the customer's headmaster for customers).
     *
     * @param int    $customerId Customer id (0 = none).
     * @param string $party      Party type.
     *
     * @return array<string, mixed>
     */
    public function defaults(int $customerId, string $party = 'CUSTOMER'): array
    {
        $spk = (new AgreementService())->defaults(['customer_id' => $party === 'CUSTOMER' ? $customerId : 0, 'contact_person_id' => null]);

        return [
            'party_type'                => $party,
            'start_date'                => date('Y-m-d'),
            'end_date'                  => date('Y-12-31'),
            'client_signatory_name'     => $spk['client_signatory_name'],
            'client_signatory_position' => $spk['client_signatory_position'],
            'client_signatory_nip'      => $spk['client_signatory_nip'],
            'store_signatory_name'      => $spk['store_signatory_name'],
            'store_signatory_position'  => $spk['store_signatory_position'],
            'terms'                     => lang('Contracts.defaultTerms', [], 'id'),
        ];
    }

    /**
     * Write an addendum row (next number) and apply the new ceiling / end date / budget reference.
     *
     * @param BaseConnection                  $db              Connection in the running transaction.
     * @param array<string, mixed>            $contract        Locked contract row.
     * @param string                          $ceiling         New ceiling.
     * @param string                          $end             New end date.
     * @param string                          $reason          Reason.
     * @param string|null                     $budgetReference Revised budget reference.
     * @param int                             $userId          Current user.
     * @param list<array<string, mixed>>|null $prices          Price changes (old → new) or null.
     *
     * @return int Addendum number.
     */
    private function writeAddendum(BaseConnection $db, array $contract, string $ceiling, string $end, string $reason, ?string $budgetReference, int $userId, ?array $prices): int
    {
        $id    = (int) $contract['id'];
        $model = new ContractAddendumModel();
        $no    = (int) ($db->query('SELECT COALESCE(MAX(addendum_no), 0) AS n FROM contract_addendum WHERE contract_id = ?', [$id])->getRow()->n ?? 0) + 1;
        $row   = $model->insert([
            'contract_id' => $id, 'addendum_no' => $no, 'addendum_number' => $contract['contract_number'] . '/ADD-' . $no,
            'addendum_date' => date('Y-m-d'), 'reason' => mb_substr($reason, 0, 2000),
            'old_ceiling' => $contract['budget_ceiling'] ?? '0', 'new_ceiling' => $ceiling === '' ? '0' : bcadd($ceiling, '0', 2),
            'old_end_date' => $contract['end_date'], 'new_end_date' => $end,
            'prices' => $prices !== null ? json_encode($prices, JSON_UNESCAPED_UNICODE) : null,
            'budget_reference' => $budgetReference !== null ? mb_substr($budgetReference, 0, 64) : null, 'created_by' => $userId,
        ]);

        if ($row === false) {
            throw new ValidationFailed($model->errors());
        }

        $update = ['id' => $id, 'budget_ceiling' => $ceiling === '' ? null : bcadd($ceiling, '0', 2), 'end_date' => $end];

        if ($budgetReference !== null) {
            $update['budget_reference'] = mb_substr($budgetReference, 0, 64);
        }

        $this->contracts->update($id, $update);

        return $no;
    }

    /**
     * Insert or update one agreed price (variant must belong to the product).
     *
     * @param int                  $contractId Contract id.
     * @param array<string, mixed> $data       product_id, variant_id, unit_price, note.
     *
     * @return void
     *
     * @throws ValidationFailed
     */
    private function upsertPrice(int $contractId, array $data): void
    {
        $model     = new ContractPriceModel();
        $productId = (int) ($data['product_id'] ?? 0);
        $variantId = (int) ($data['variant_id'] ?? 0) ?: null;

        if ($variantId !== null && db_connect()->table('product_variant')->where(['id' => $variantId, 'product_id' => $productId])->countAllResults() === 0) {
            throw new ValidationFailed(['variant_id' => lang('Purchases.variantNotOfProduct')]);
        }

        $row  = ['contract_id' => $contractId, 'product_id' => $productId, 'variant_id' => $variantId, 'variant_key' => (int) $variantId,
            'unit_price' => trim(str_replace(',', '.', (string) ($data['unit_price'] ?? ''))), 'note' => trim((string) ($data['note'] ?? '')) ?: null];
        $have = $model->where(['contract_id' => $contractId, 'product_id' => $productId, 'variant_key' => (int) $variantId])->first();
        $ok   = $have === null ? $model->insert($row) !== false : $model->update((int) $have['id'], $row);

        if (! $ok) {
            throw new ValidationFailed($model->errors());
        }
    }

    /**
     * "product - variant" title for logs.
     *
     * @param int      $productId Product id.
     * @param int|null $variantId Variant id.
     *
     * @return string
     */
    private function lineTitle(int $productId, ?int $variantId): string
    {
        $db    = db_connect();
        $title = (string) ($db->table('product_list')->select('pl_title')->where('id', $productId)->get()->getRow()?->pl_title ?? '');
        $name  = $variantId !== null ? (string) ($db->table('product_variant')->select('pv_name')->where('id', $variantId)->get()->getRow()?->pv_name ?? '') : '';

        return $title . ($name !== '' ? ' - ' . $name : '');
    }

    /**
     * Normalise form input.
     *
     * @param array<string, mixed> $data Raw values.
     *
     * @return array<string, mixed>
     */
    private function clean(array $data): array
    {
        $data = array_intersect_key($data, array_flip(self::FIELDS));

        foreach ($data as $key => $value) {
            $data[$key] = is_string($value) ? trim($value) : $value;
        }

        $data['exclusive']  = (int) ($data['exclusive'] ?? 0) === 1 ? 1 : 0;
        $data['party_type'] = in_array($data['party_type'] ?? '', ContractModel::PARTIES, true) ? $data['party_type'] : 'CUSTOMER';

        // Only the fields of the chosen party are kept; state-money fields only for customers.
        foreach (['customer_id' => 'CUSTOMER', 'vendor_id' => 'VENDOR'] as $field => $party) {
            if ($data['party_type'] !== $party) {
                $data[$field] = null;
            }
        }

        if ($data['party_type'] !== 'OTHER') {
            $data['party_name'] = $data['party_address'] = $data['party_tax_id'] = $data['party_representative'] = null;
        }

        if ($data['party_type'] !== 'CUSTOMER') {
            $data['funding_source_id'] = $data['procurement_reference'] = $data['procurement_date'] = null;
        }

        if (isset($data['budget_ceiling'])) {
            $data['budget_ceiling'] = trim(str_replace(',', '.', (string) $data['budget_ceiling'])) ?: null;
        }

        return $data;
    }

    /**
     * Model rules + header rules (state money: no exclusivity, one fiscal year).
     *
     * @param array<string, mixed> $data Clean header.
     *
     * @return void
     *
     * @throws ValidationFailed
     */
    private function assertHeader(array $data): void
    {
        $errors = $this->contracts->validate($data + ['contract_number' => 'x', 'status' => 'DRAFT']) ? [] : $this->contracts->errors();
        $state  = $this->stateFunded($data);

        foreach (self::headerErrors($data, $state) as $field => $key) {
            $errors[$field] ??= lang($key);
        }

        $partyField = match ($data['party_type']) {
            'VENDOR' => 'vendor_id',
            'OTHER'  => 'party_name',
            default  => 'customer_id',
        };

        if (empty($data[$partyField])) {
            $errors[$partyField] ??= lang('Contracts.partyRequired');
        }

        if ($errors !== []) {
            throw new ValidationFailed($errors);
        }
    }

    /**
     * Lock a contract row.
     *
     * @param BaseConnection $db Connection in the running transaction.
     * @param int            $id Contract id.
     *
     * @return array<string, mixed>
     */
    private function lock(BaseConnection $db, int $id): array
    {
        return $db->query('SELECT * FROM contract WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$id])->getRowArray()
            ?? throw new RuntimeException(lang('Contracts.notFound'));
    }
}
