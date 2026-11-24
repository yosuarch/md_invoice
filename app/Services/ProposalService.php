<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ClientProposalStatusModel;
use App\Models\CustomerContactModel;
use App\Models\CustomerModel;
use App\Models\ProposalItemModel;
use App\Models\ProposalModel;
use App\Models\ProposalPriceApprovalModel;
use App\Models\ProposalStatusHistoryModel;
use CodeIgniter\Database\BaseConnection;
use RuntimeException;

/**
 * Proposal (quotation) operations. Every write runs in one transaction:
 * number from document_sequence (QUO), item lines copied from products, totals computed with
 * DocumentTotals, and each status change logged in proposal_status_history.
 */
final class ProposalService
{
    /** Price approval states (client_proposal_list.price_approval). */
    public const PRICE_NONE     = 'NONE';
    public const PRICE_PENDING  = 'PENDING';
    public const PRICE_APPROVED = 'APPROVED';
    public const PRICE_REJECTED = 'REJECTED';

    /**
     * Header fields accepted from the form.
     *
     * @var list<string>
     */
    public const HEADER_FIELDS = [
        'customer_id', 'contact_person_id', 'cpl_proposal_title', 'funding_source_id', 'sales_rep_id', 'valid_until', 'cpl_note',
        'payment_term_id', 'shipment_id', 'delivery_date', 'budget_reference', 'contract_id',
    ];

    /**
     * Item fields accepted from the form (see DocumentLines).
     *
     * @var list<string>
     */
    public const ITEM_FIELDS = DocumentLines::ITEM_FIELDS;

    public function __construct(
        private readonly ProposalModel $proposals = new ProposalModel(),
        private readonly ProposalItemModel $items = new ProposalItemModel(),
        private readonly ProposalStatusHistoryModel $history = new ProposalStatusHistoryModel(),
        private readonly ClientProposalStatusModel $statuses = new ClientProposalStatusModel(),
    ) {
    }

    /**
     * Create a DRAFT proposal with its items.
     *
     * @param array<string, mixed>       $header Header fields (HEADER_FIELDS).
     * @param list<array<string, mixed>> $items  Posted item rows (ITEM_FIELDS).
     * @param int                        $userId Creating user.
     *
     * @return int New proposal id.
     *
     * @throws ValidationFailed
     */
    public function create(array $header, array $items, int $userId): int
    {
        $header = $this->cleanHeader($header);
        $lines  = $this->validateInput($header, $items, [], null);

        return Transaction::run(function () use ($header, $lines, $userId): int {
            $draftId = $this->statuses->idForCode(ProposalWorkflow::DRAFT);
            $now     = date('Y-m-d H:i:s');
            $totals  = DocumentTotals::calculate($lines);

            $id = $this->proposals->insert($header + [
                'cpl_id'            => (new DocumentSequence())->next('QUO'),
                'status_id'         => $draftId,
                'status_updated_by' => $userId,
                'status_updated_at' => $now,
                'created_by'        => $userId,
            ] + $this->headerTotals($totals));

            if ($id === false) {
                throw new ValidationFailed($this->proposals->errors());
            }

            DocumentLines::sync($this->items, 'proposal_id', 'cpi_quantity', (int) $id, $lines, $totals, []);
            $this->logStatus((int) $id, null, $draftId, $userId, 'Created');
            $this->applyPriceApproval((int) $id, $lines, $userId);
            (new CustomerService())->assignRep((int) $header['customer_id'], (int) ($header['sales_rep_id'] ?? 0) ?: null);

            return (int) $id;
        });
    }

    /**
     * Update header and items of a proposal that is still editable (DRAFT / UNDER_REVIEW).
     *
     * @param int                        $id     Proposal id.
     * @param array<string, mixed>       $header Header fields.
     * @param list<array<string, mixed>> $items  Posted item rows.
     * @param int|null                   $userId Current user (default: the logged-in user).
     *
     * @return void
     *
     * @throws ValidationFailed
     * @throws RuntimeException When the proposal is locked.
     */
    public function update(int $id, array $header, array $items, ?int $userId = null): void
    {
        $userId ??= (int) auth()->id();
        $header   = $this->cleanHeader($header);
        $existing = [];

        foreach ($this->items->where('proposal_id', $id)->findAll() as $row) {
            $existing[(int) $row['id']] = $row;
        }

        $lines = $this->validateInput($header, $items, $existing, $id);

        Transaction::run(function (BaseConnection $db) use ($id, $header, $lines, $existing, $userId): void {
            $code = $this->lockedStatusCode($db, $id);

            if (! ProposalWorkflow::isEditable($code)) {
                throw new RuntimeException(ProposalWorkflow::lockedMessage($code));
            }

            $totals = DocumentTotals::calculate($lines);

            if (! $this->proposals->update($id, $header + $this->headerTotals($totals) + ['id' => $id])) {
                throw new ValidationFailed($this->proposals->errors());
            }

            DocumentLines::sync($this->items, 'proposal_id', 'cpi_quantity', $id, $lines, $totals, $existing);
            $this->applyPriceApproval($id, $lines, $userId);
            (new CustomerService())->assignRep((int) $header['customer_id'], (int) ($header['sales_rep_id'] ?? 0) ?: null);
        });
    }

    /**
     * Move a proposal to another status (see ProposalWorkflow) and log it.
     *
     * @param int                   $id     Proposal id.
     * @param string                $to     Target status code.
     * @param string                $note   Reason / remark (required for some transitions).
     * @param callable(string):bool $can    Permission checker for the current user.
     * @param int                   $userId Current user id.
     *
     * @return string Label of the new status.
     *
     * @throws ValidationFailed When a required note is missing.
     * @throws RuntimeException When the transition is not allowed.
     */
    public function changeStatus(int $id, string $to, string $note, callable $can, int $userId): string
    {
        $note = trim($note);

        return Transaction::run(function (BaseConnection $db) use ($id, $to, $note, $can, $userId): string {
            $from       = $this->lockedStatusCode($db, $id);
            $transition = ProposalWorkflow::transition($from, $to);

            if ($transition === null) {
                throw new RuntimeException(lang('Messages.transitionInvalid', [mb_strtolower(ProposalWorkflow::label($from)), mb_strtolower(ProposalWorkflow::label($to))]));
            }

            if (! $can($transition['permission'])) {
                throw new RuntimeException(lang('Messages.notAllowedAction', [$transition['label']]));
            }

            if ($transition['note'] === 'required' && $note === '') {
                throw new ValidationFailed(['note' => lang('Messages.enterReason')]);
            }

            if (mb_strlen($note) > 2000) {
                throw new ValidationFailed(['note' => lang('Messages.noteTooLong')]);
            }

            if (! empty($transition['needsItems']) && $this->items->where('proposal_id', $id)->countAllResults() === 0) {
                throw new RuntimeException(lang('Messages.addItemBefore', [$transition['label']]));
            }

            if (in_array($to, [ProposalWorkflow::PROPOSE, ProposalWorkflow::STORE_APPROVE], true)) {
                $approval = (string) ($this->proposals->find($id)['price_approval'] ?? 'NONE');

                if ($approval === self::PRICE_PENDING || $approval === self::PRICE_REJECTED) {
                    throw new RuntimeException(lang($approval === self::PRICE_PENDING ? 'Messages.priceApprovalPending' : 'Messages.priceApprovalRejected'));
                }

                // Call-off of a contract: the orders together may not exceed the contract ceiling.
                $row = $this->proposals->find($id);

                if (! empty($row['contract_id'])) {
                    (new ContractService())->assertCallOff((int) $row['contract_id'], $id, (int) $row['customer_id'], (string) $row['grand_total']);
                }
            }

            if ($from === ProposalWorkflow::STORE_APPROVE && $this->proposals->hasInvoice($id)) {
                throw new RuntimeException(lang('Messages.approvalHasInvoice'));
            }

            $fromId = $this->statuses->idForCode($from);
            $toId   = $this->statuses->idForCode($to);

            $this->proposals->update($id, [
                'status_id'         => $toId,
                'status_updated_by' => $userId,
                'status_updated_at' => date('Y-m-d H:i:s'),
            ]);
            $this->logStatus($id, $fromId, $toId, $userId, $note);

            // Negotiation history: every version sent is a revision; the approved version too if it was changed after sending.
            if ($to === ProposalWorkflow::PROPOSE || $to === ProposalWorkflow::STORE_APPROVE) {
                (new ProposalRevisions())->record($id, $to, $note, $userId, $to === ProposalWorkflow::STORE_APPROVE);
            }

            // Approved again after a change while an SPK exists: the change becomes an Adendum SPK.
            if ($to === ProposalWorkflow::STORE_APPROVE) {
                $request = $this->history->where(['proposal_id' => $id, 'to_status_id' => $this->statuses->idForCode(ProposalWorkflow::UNDER_REVIEW)])->orderBy('id', 'DESC')->first();
                (new AgreementService())->recordAddendum($id, $request['note'] ?? null, $userId);
            }

            return ProposalWorkflow::label($to);
        });
    }

    /**
     * Price change after the SPK (Adendum SPK): an approved proposal with an SPK and no invoice goes back to
     * negotiation (proposals.manage, reason required). After the revised version is sent, agreed by the school and
     * approved by management, the change is recorded as an addendum (AgreementService::recordAddendum()).
     *
     * @param int                   $id     Proposal id.
     * @param string                $reason Why the price / content must change (e.g. vendor price rise).
     * @param callable(string):bool $can    Permission checker.
     * @param int                   $userId Current user.
     *
     * @return void
     *
     * @throws ValidationFailed When the reason is missing.
     * @throws RuntimeException When not possible.
     */
    public function requestAddendum(int $id, string $reason, callable $can, int $userId): void
    {
        $reason = trim($reason);

        if (! $can('proposals.manage')) {
            throw new RuntimeException(lang('Messages.notAllowedAction', [lang('Proposals.addendumRequest')]));
        }

        if ($reason === '') {
            throw new ValidationFailed(['note' => lang('Messages.enterReason')]);
        }

        if (mb_strlen($reason) > 2000) {
            throw new ValidationFailed(['note' => lang('Messages.noteTooLong')]);
        }

        Transaction::run(function (BaseConnection $db) use ($id, $reason, $userId): void {
            $from = $this->lockedStatusCode($db, $id);

            if ($from !== ProposalWorkflow::STORE_APPROVE || (new \App\Models\AgreementModel())->forProposal($id) === null) {
                throw new RuntimeException(lang('Proposals.addendumNeedsSpk'));
            }

            if ($this->proposals->hasInvoice($id)) {
                throw new RuntimeException(lang('Proposals.addendumHasInvoice'));
            }

            $fromId = $this->statuses->idForCode($from);
            $toId   = $this->statuses->idForCode(ProposalWorkflow::UNDER_REVIEW);
            $this->proposals->update($id, ['status_id' => $toId, 'status_updated_by' => $userId, 'status_updated_at' => date('Y-m-d H:i:s')]);
            $this->logStatus($id, $fromId, $toId, $userId, 'Adendum SPK: ' . $reason);
        });
    }

    /**
     * Management decision on the below-minimum prices of a proposal (prices.override).
     *
     * @param int                   $id      Proposal id.
     * @param bool                  $approve Approve (true) or reject (false).
     * @param string                $note    Reason (required when rejecting).
     * @param callable(string):bool $can     Permission checker for the current user.
     * @param int                   $userId  Current user id.
     *
     * @return void
     *
     * @throws ValidationFailed When a rejection has no reason.
     * @throws RuntimeException When not allowed or nothing is waiting for a decision.
     */
    public function decidePrices(int $id, bool $approve, string $note, callable $can, int $userId): void
    {
        $note = trim($note);

        if (! $can('prices.override')) {
            throw new RuntimeException(lang('Messages.notAllowedAction', [lang('Proposals.approvePrices')]));
        }

        if (! $approve && $note === '') {
            throw new ValidationFailed(['note' => lang('Messages.enterReason')]);
        }

        if (mb_strlen($note) > 2000) {
            throw new ValidationFailed(['note' => lang('Messages.noteTooLong')]);
        }

        Transaction::run(function (BaseConnection $db) use ($id, $approve, $note, $userId): void {
            $this->lockedStatusCode($db, $id);
            $proposal = $this->proposals->find($id);
            $allowed  = $approve ? [self::PRICE_PENDING, self::PRICE_REJECTED] : [self::PRICE_PENDING];

            if (! in_array($proposal['price_approval'], $allowed, true)) {
                throw new RuntimeException(lang('Messages.priceApprovalNothing'));
            }

            $this->proposals->update($id, [
                'price_approval'    => $approve ? self::PRICE_APPROVED : self::PRICE_REJECTED,
                'price_approved_by' => $approve ? $userId : null,
                'price_approved_at' => $approve ? date('Y-m-d H:i:s') : null,
            ]);
            $this->logPriceApproval($id, $approve ? 'APPROVED' : 'REJECTED', $this->flaggedLines($id), $note, $userId);

            if (! empty($proposal['created_by']) && (int) $proposal['created_by'] !== $userId) {
                (new NotificationService())->notifyUser(
                    (int) $proposal['created_by'],
                    $approve ? NotificationService::PRICE_APPROVED : NotificationService::PRICE_REJECTED,
                    [$proposal['cpl_id'], $note],
                    'proposals/' . $id,
                );
            }
        });
    }

    /**
     * After saving lines: set the price approval state from the lines below the minimum price.
     * No flagged line → NONE. A new or changed flagged line → APPROVED for users with prices.override
     * (logged), otherwise PENDING (logged + management notified). Unchanged flagged lines keep the state.
     *
     * @param int                        $id     Proposal id.
     * @param list<array<string, mixed>> $lines  Prepared lines (with min_price_at_entry / below_min_changed).
     * @param int                        $userId Current user.
     *
     * @return void
     */
    private function applyPriceApproval(int $id, array $lines, int $userId): void
    {
        $proposal = $this->proposals->find($id);
        $current  = (string) ($proposal['price_approval'] ?? self::PRICE_NONE);
        $flagged  = array_filter($lines, static fn (array $l): bool => ($l['min_price_at_entry'] ?? null) !== null);
        $changed  = array_filter($lines, static fn (array $l): bool => ! empty($l['below_min_changed'])) !== [];
        $override = auth()->user()?->can('prices.override') === true;

        $next = match (true) {
            $flagged === []                    => self::PRICE_NONE,
            $changed || $current === self::PRICE_NONE => $override ? self::PRICE_APPROVED : self::PRICE_PENDING,
            default                            => $current,
        };

        if ($next === $current && ! $changed) {
            return;
        }

        $this->proposals->update($id, [
            'price_approval'    => $next,
            'price_approved_by' => $next === self::PRICE_APPROVED ? $userId : null,
            'price_approved_at' => $next === self::PRICE_APPROVED ? date('Y-m-d H:i:s') : null,
        ]);

        if ($next === self::PRICE_NONE) {
            return;
        }

        $summary = $this->flaggedLines($id);

        if ($next === self::PRICE_APPROVED) {
            $this->logPriceApproval($id, 'APPROVED', $summary, null, $userId);

            return;
        }

        $this->logPriceApproval($id, 'REQUESTED', $summary, null, $userId);
        (new NotificationService())->notifyPermission(
            'prices.override',
            NotificationService::PRICE_APPROVAL_REQUESTED,
            [$proposal['cpl_id'], up((string) $proposal['cpl_proposal_title']), (string) count($flagged)],
            'proposals/' . $id,
            $userId,
        );
    }

    /**
     * Stored lines below their minimum price (for the approval log and the screen).
     *
     * @param int $id Proposal id.
     *
     * @return list<array{line_id: int, title: string, quantity: string, unit_price: string, unit_price_incl: string|null, price_base: string, min_price: string}>
     */
    public function flaggedLines(int $id): array
    {
        $out = [];

        foreach ($this->items->where('proposal_id', $id)->where('min_price_at_entry IS NOT NULL', null, false)->orderBy('id')->findAll() as $row) {
            $out[] = [
                'line_id'         => (int) $row['id'],
                'title'           => (string) $row['item_title'],
                'quantity'        => (string) $row['cpi_quantity'],
                'unit_price'      => (string) $row['unit_price'],
                'unit_price_incl' => $row['unit_price_incl'],
                'price_base'      => (string) $row['price_base'],
                'discount'        => (string) $row['discount_amount'],
                'min_price'       => (string) $row['min_price_at_entry'],
            ];
        }

        return $out;
    }

    /**
     * Append a row to proposal_price_approval.
     *
     * @param int                        $id     Proposal id.
     * @param string                     $action REQUESTED | APPROVED | REJECTED.
     * @param list<array<string, mixed>> $lines  Flagged lines.
     * @param string|null                $note   Note.
     * @param int                        $userId User.
     *
     * @return void
     */
    private function logPriceApproval(int $id, string $action, array $lines, ?string $note, int $userId): void
    {
        (new ProposalPriceApprovalModel())->insert([
            'proposal_id' => $id,
            'action'      => $action,
            'lines'       => json_encode($lines, JSON_UNESCAPED_UNICODE),
            'note'        => $note === '' ? null : $note,
            'created_by'  => $userId > 0 ? $userId : null,
        ]);
    }

    /**
     * Validate header and items together, so the form shows all errors at once.
     *
     * @param array<string, mixed>             $header   Clean header values.
     * @param list<array<string, mixed>>       $items    Posted item rows.
     * @param array<int, array<string, mixed>> $existing Current lines by id.
     * @param int|null                         $id       Proposal id when editing.
     *
     * @return list<array<string, mixed>> Prepared lines.
     *
     * @throws ValidationFailed
     */
    private function validateInput(array $header, array $items, array $existing, ?int $id): array
    {
        $errors = [];
        $lines  = [];

        try {
            $this->assertHeader($header, $id);
        } catch (ValidationFailed $e) {
            $errors = $e->errors;
        }

        try {
            $lines = DocumentLines::prepare($items, $existing, date('Y-m-d'), null, true);
        } catch (ValidationFailed $e) {
            $errors += $e->errors;
        }

        // Call-off of a contract: no line above the agreed contract price.
        if ($lines !== [] && (int) ($header['contract_id'] ?? 0) > 0 && ! isset($errors['contract_id'])) {
            $errors += (new ContractService())->priceErrors((int) $header['contract_id'], $lines);
        }

        if ($errors !== []) {
            throw new ValidationFailed($errors);
        }

        return $lines;
    }

    /**
     * Normalize header values; only HEADER_FIELDS are kept.
     *
     * @param array<string, mixed> $header Raw values.
     *
     * @return array<string, mixed>
     */
    private function cleanHeader(array $header): array
    {
        $clean = [];

        foreach (self::HEADER_FIELDS as $field) {
            $value         = $header[$field] ?? '';
            $clean[$field] = is_string($value) ? trim($value) : $value;
        }

        return $clean;
    }

    /**
     * Header checks the model rules cannot express.
     *
     * @param array<string, mixed> $header Header values.
     * @param int|null             $id     Proposal id when editing.
     *
     * @return void
     *
     * @throws ValidationFailed
     */
    private function assertHeader(array $header, ?int $id): void
    {
        // Model rules for the submitted header fields only (cleanValidationRules skips the others).
        $errors = $this->proposals->validate($header) ? [] : $this->proposals->errors();

        $customerId = (int) $header['customer_id'];
        $customer   = $customerId > 0 ? (new CustomerModel())->find($customerId) : null;

        if ($customerId > 0 && $customer !== null && ! $customer['is_active']) {
            $current = $id !== null ? $this->proposals->find($id) : null;

            if ($current === null || (int) $current['customer_id'] !== $customerId) {
                $errors['customer_id'] = lang('Messages.customerInactive');
            }
        }

        $contactId = (int) $header['contact_person_id'];

        if ($contactId > 0 && ! isset($errors['customer_id'])) {
            $contact = (new CustomerContactModel())->find($contactId);

            if ($contact === null || (int) $contact['customer_id'] !== $customerId) {
                $errors['contact_person_id'] = lang('Messages.contactNotOfCustomer');
            }
        }

        // Call-off of a contract: same customer, contract active (checked again with the ceiling when sent / approved).
        $contractId = (int) ($header['contract_id'] ?? 0);
        $current    = $id !== null ? $this->proposals->find($id) : null;

        if ($contractId > 0 && ! isset($errors['customer_id']) && (int) ($current['contract_id'] ?? 0) !== $contractId) {
            $error = (new ContractService())->callOffError($contractId, $customerId, $id);

            if ($error !== null) {
                $errors['contract_id'] = $error;
            }
        }

        if ($errors !== []) {
            throw new ValidationFailed($errors);
        }
    }

    /**
     * Header total columns from a DocumentTotals result.
     *
     * @param array{subtotal: string, discount_total: string, tax_total: string, grand_total: string} $totals
     *
     * @return array<string, string>
     */
    private function headerTotals(array $totals): array
    {
        return [
            'subtotal'       => $totals['subtotal'],
            'discount_total' => $totals['discount_total'],
            'tax_total'      => $totals['tax_total'],
            'grand_total'    => $totals['grand_total'],
        ];
    }

    /**
     * Lock the proposal row (SELECT ... FOR UPDATE) and return its current status code.
     *
     * @param BaseConnection $db Connection inside the running transaction.
     * @param int            $id Proposal id.
     *
     * @return string
     *
     * @throws RuntimeException When the proposal does not exist.
     */
    private function lockedStatusCode(BaseConnection $db, int $id): string
    {
        $row = $db->query(
            'SELECT s.code FROM client_proposal_list p JOIN client_proposal_status s ON s.id = p.status_id'
            . ' WHERE p.id = ? AND p.deleted_at IS NULL FOR UPDATE',
            [$id],
        )->getRowArray();

        if ($row === null) {
            throw new RuntimeException(lang('Messages.notFoundProposal'));
        }

        return $row['code'];
    }

    /**
     * Append a status history row.
     *
     * @param int         $proposalId Proposal id.
     * @param int|null    $fromId     Previous status id (null on creation).
     * @param int         $toId       New status id.
     * @param int         $userId     User who made the change.
     * @param string|null $note       Remark.
     *
     * @return void
     */
    private function logStatus(int $proposalId, ?int $fromId, int $toId, int $userId, ?string $note): void
    {
        $this->history->insert([
            'proposal_id'    => $proposalId,
            'from_status_id' => $fromId,
            'to_status_id'   => $toId,
            'changed_by'     => $userId,
            'note'           => $note ?? '',
        ]);
    }
}
