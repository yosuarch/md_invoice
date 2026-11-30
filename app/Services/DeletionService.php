<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ActivityModel;
use App\Models\AttachmentModel;
use App\Models\ContactPersonModel;
use App\Models\CustomerAddressModel;
use App\Models\CustomerContactModel;
use App\Models\CustomerModel;
use App\Models\DeletionRequestModel;
use App\Models\InvoiceItemModel;
use App\Models\InvoiceModel;
use App\Models\ProductModel;
use App\Models\ProductVariantModel;
use App\Models\ProposalItemModel;
use App\Models\ProposalModel;
use App\Models\PurchaseOrderItemModel;
use App\Models\PurchaseOrderModel;
use App\Models\VendorModel;
use CodeIgniter\Database\BaseConnection;
use RuntimeException;

/**
 * Deletion with approval (four-eyes): a user with records.delete_request (app_admin) asks to soft-delete a record,
 * a different user with records.delete_approve (management; app_admin as fallback) approves or rejects.
 *
 * Only master data that no document uses and drafts that never got a number can be deleted (TYPES); issued /
 * numbered documents and financial records are voided, cancelled or reversed instead, never deleted.
 * An approved deletion soft-deletes the record and its child rows (ids kept for an exact restore). Every step is
 * audited (deletion_request rows and the model soft deletes); approvers and the requester are notified in the app.
 */
final class DeletionService
{
    /**
     * Deletable record types: model, child rows deleted with it (model => foreign key, or [foreign key, extra where]),
     * page of the record. Open activities / tasks and the attachments go with a proposal or contract (completed
     * activities stay as history); a restore brings back exactly the rows deleted with it.
     *
     * @var array<string, array{model: class-string, children: array<class-string, string|array{0: string, 1: array<string, mixed>}>, url: string}>
     */
    public const TYPES = [
        'customer'       => ['model' => CustomerModel::class, 'children' => [CustomerContactModel::class => 'customer_id', CustomerAddressModel::class => 'customer_id'], 'url' => 'customers/{id}'],
        'contact'        => ['model' => ContactPersonModel::class, 'children' => [], 'url' => 'contacts/{id}'],
        'product'        => ['model' => ProductModel::class, 'children' => [ProductVariantModel::class => 'product_id'], 'url' => 'products/{id}'],
        'vendor'         => ['model' => VendorModel::class, 'children' => [], 'url' => 'vendors/{id}'],
        'proposal'       => ['model' => ProposalModel::class, 'children' => [ProposalItemModel::class => 'proposal_id', ActivityModel::class => ['proposal_id', ['done_at' => null]], AttachmentModel::class => ['entity_id', ['entity_type' => 'proposal']]], 'url' => 'proposals/{id}'],
        'invoice'        => ['model' => InvoiceModel::class, 'children' => [InvoiceItemModel::class => 'invoice_id'], 'url' => 'invoices/{id}'],
        'purchase_order' => ['model' => PurchaseOrderModel::class, 'children' => [PurchaseOrderItemModel::class => 'purchase_order_id'], 'url' => 'purchase-orders/{id}'],
        'contract'       => ['model' => \App\Models\ContractModel::class, 'children' => [ActivityModel::class => ['contract_id', ['done_at' => null]], AttachmentModel::class => ['entity_id', ['entity_type' => 'contract']]], 'url' => 'contracts/{id}'],
    ];

    /** Master data types: deletable when no document references them (BaseModel::isInUse()). */
    private const MASTER = ['customer', 'contact', 'product', 'vendor'];

    public function __construct(private readonly DeletionRequestModel $requests = new DeletionRequestModel())
    {
    }

    /**
     * Why a record cannot be deleted (language key), or null when it can. Pure: the facts are loaded by facts().
     *
     * @param string               $type  TYPES key.
     * @param array<string, mixed> $facts in_use (master data); status, revision_no, linked (proposal); status (invoice, PO).
     *
     * @return string|null Language key.
     */
    public static function blockReason(string $type, array $facts): ?string
    {
        if (! isset(self::TYPES[$type])) {
            return 'Deletions.unknownType';
        }

        if (in_array($type, self::MASTER, true)) {
            return ! empty($facts['in_use']) ? 'Deletions.blockInUse' : null;
        }

        return match ($type) {
            'proposal' => ($facts['status'] ?? '') !== 'DRAFT' || (int) ($facts['revision_no'] ?? 0) > 0
                ? 'Deletions.blockProposalSent'
                : (! empty($facts['linked']) ? 'Deletions.blockProposalLinked' : null),
            'invoice', 'purchase_order' => ($facts['status'] ?? '') !== 'DRAFT' ? 'Deletions.blockNotDraft' : null,
            'contract' => ($facts['status'] ?? '') !== 'DRAFT' ? 'Deletions.blockNotDraft' : (! empty($facts['linked']) ? 'Deletions.blockContractLinked' : null),
            default => null,
        };
    }

    /**
     * Why a proposal cannot be discarded directly, or null (pure). Direct discard (no four-eyes) is only for a draft
     * that never got a QUO number (placeholder number, never sent, nothing linked), by its creator or a user who sees
     * every record; numbered drafts still go through a deletion request.
     *
     * @param array<string, mixed> $proposal Proposal row (cpl_id, created_by).
     * @param array<string, mixed> $facts    facts('proposal', ...).
     * @param int                  $userId   Current user.
     * @param bool                 $viewAll  User has records.view_all.
     *
     * @return string|null Language key.
     */
    public static function discardBlock(array $proposal, array $facts, int $userId, bool $viewAll): ?string
    {
        if (! ProposalModel::isPlaceholder((string) ($proposal['cpl_id'] ?? ''))) {
            return 'Deletions.discardNumbered';
        }

        if (($reason = self::blockReason('proposal', $facts)) !== null) {
            return $reason;
        }

        return $viewAll || (int) ($proposal['created_by'] ?? 0) === $userId ? null : 'Deletions.discardNotOwn';
    }

    /**
     * Discard a never-sent draft proposal at once (soft delete with its items, open activities and attachments).
     * Recorded as an approved deletion request of the user, so it is in the trash and app_admin can restore it.
     *
     * @param int  $proposalId Proposal id.
     * @param int  $userId     Current user.
     * @param bool $viewAll    User has records.view_all.
     *
     * @return void
     *
     * @throws RuntimeException When the draft cannot be discarded.
     */
    public function discard(int $proposalId, int $userId, bool $viewAll): void
    {
        Transaction::run(function (BaseConnection $db) use ($proposalId, $userId, $viewAll): void {
            $db->query('SELECT id FROM client_proposal_list WHERE id = ? FOR UPDATE', [$proposalId]);
            $row = $this->record('proposal', $proposalId);

            if (($block = self::discardBlock($row, $this->facts('proposal', $row), $userId, $viewAll)) !== null) {
                throw new RuntimeException(lang($block));
            }

            if ($this->requests->pendingFor('proposal', $proposalId) !== null) {
                throw new RuntimeException(lang('Deletions.alreadyPending'));
            }

            $children = $this->softDelete('proposal', $proposalId);

            $id = $this->requests->insert([
                'entity_type' => 'proposal', 'entity_id' => $proposalId, 'label' => mb_substr(self::label('proposal', $row), 0, 200),
                'reason' => lang('Deletions.discardReason'), 'status' => 'APPROVED', 'requested_by' => $userId,
                'decided_by' => $userId, 'decided_at' => date('Y-m-d H:i:s'), 'deleted_children' => json_encode($children),
            ]);

            if ($id === false) {
                throw new ValidationFailed($this->requests->errors());
            }
        });
    }

    /**
     * Whether a user may decide a request: it is pending and they did not ask for it (four-eyes).
     *
     * @param array<string, mixed> $request deletion_request row.
     * @param int                  $userId  Deciding user.
     *
     * @return bool
     */
    public static function canDecide(array $request, int $userId): bool
    {
        return $request['status'] === 'PENDING' && (int) $request['requested_by'] !== $userId;
    }

    /**
     * Page of a record.
     *
     * @param string $type TYPES key.
     * @param int    $id   Record id.
     *
     * @return string Path.
     */
    public static function url(string $type, int $id): string
    {
        return str_replace('{id}', (string) $id, self::TYPES[$type]['url'] ?? '');
    }

    /**
     * Ask to delete a record.
     *
     * @param string $type   TYPES key.
     * @param int    $id     Record id.
     * @param string $reason Why (required).
     * @param int    $userId Requesting user.
     *
     * @return int Request id.
     *
     * @throws ValidationFailed|RuntimeException
     */
    public function request(string $type, int $id, string $reason, int $userId): int
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw new ValidationFailed(['reason' => lang('Messages.enterReason')]);
        }

        $row   = $this->record($type, $id);
        $label = self::label($type, $row);

        $requestId = Transaction::run(function (BaseConnection $db) use ($type, $id, $row, $label, $reason, $userId): int {
            $db->query('SELECT id FROM deletion_request WHERE entity_type = ? AND entity_id = ? FOR UPDATE', [$type, $id]);

            if ($this->requests->pendingFor($type, $id) !== null) {
                throw new RuntimeException(lang('Deletions.alreadyPending'));
            }

            $this->assertDeletable($type, $row);

            $requestId = $this->requests->insert([
                'entity_type' => $type, 'entity_id' => $id, 'label' => mb_substr($label, 0, 200), 'reason' => mb_substr($reason, 0, 2000),
                'status' => 'PENDING', 'requested_by' => $userId,
            ]);

            if ($requestId === false) {
                throw new ValidationFailed($this->requests->errors());
            }

            return (int) $requestId;
        });

        (new NotificationService())->notifyPermission('records.delete_approve', 'deletionRequested', [$label, code_label('deletionType', $type), $reason], 'deletions', $userId);

        return $requestId;
    }

    /**
     * Approve (soft delete) or reject a pending request.
     *
     * @param int    $requestId Request id.
     * @param bool   $approve   Approve or reject.
     * @param string $note      Note (required when rejecting).
     * @param int    $userId    Deciding user (not the requester).
     *
     * @return void
     *
     * @throws ValidationFailed|RuntimeException
     */
    public function decide(int $requestId, bool $approve, string $note, int $userId): void
    {
        $note = trim($note);

        if (! $approve && $note === '') {
            throw new ValidationFailed(['note' => lang('Messages.enterReason')]);
        }

        $request = Transaction::run(function (BaseConnection $db) use ($requestId, $approve, $note, $userId): array {
            $request = $this->lock($db, $requestId);

            if ($request['status'] !== 'PENDING') {
                throw new RuntimeException(lang('Deletions.notPending'));
            }

            if (! self::canDecide($request, $userId)) {
                throw new RuntimeException(lang('Deletions.ownRequest'));
            }

            $update = ['status' => $approve ? 'APPROVED' : 'REJECTED', 'decided_by' => $userId, 'decided_at' => date('Y-m-d H:i:s'), 'decision_note' => $note === '' ? null : mb_substr($note, 0, 2000)];

            if ($approve) {
                $type = $request['entity_type'];
                $id   = (int) $request['entity_id'];
                $row  = $this->record($type, $id);
                $this->assertDeletable($type, $row);
                $update['deleted_children'] = json_encode($this->softDelete($type, $id));
            }

            $this->requests->update($requestId, $update);

            return $request;
        });

        (new NotificationService())->notifyUser((int) $request['requested_by'], $approve ? 'deletionApproved' : 'deletionRejected', [$request['label'], $note], 'deletions');
    }

    /**
     * Withdraw a pending request (requester only).
     *
     * @param int $requestId Request id.
     * @param int $userId    Current user.
     *
     * @return void
     */
    public function cancel(int $requestId, int $userId): void
    {
        Transaction::run(function (BaseConnection $db) use ($requestId, $userId): void {
            $request = $this->lock($db, $requestId);

            if ($request['status'] !== 'PENDING' || (int) $request['requested_by'] !== $userId) {
                throw new RuntimeException(lang('Deletions.cannotCancel'));
            }

            $this->requests->update($requestId, ['status' => 'CANCELLED', 'decided_by' => $userId, 'decided_at' => date('Y-m-d H:i:s')]);
        });
    }

    /**
     * Restore a deleted record (and the child rows deleted with it).
     *
     * @param int $requestId Approved request.
     * @param int $userId    Current user.
     *
     * @return void
     */
    public function restore(int $requestId, int $userId): void
    {
        Transaction::run(function (BaseConnection $db) use ($requestId, $userId): void {
            $request = $this->lock($db, $requestId);

            if ($request['status'] !== 'APPROVED' || $request['restored_at'] !== null) {
                throw new RuntimeException(lang('Deletions.cannotRestore'));
            }

            $type  = $request['entity_type'];
            $id    = (int) $request['entity_id'];
            $model = new (self::TYPES[$type]['model'])();

            if ($type === 'invoice') {
                $invoice = $model->withDeleted()->find($id);
                $other   = $invoice['proposal_id'] === null ? 0 : $db->table('invoice i')->join('invoice_status s', 's.id = i.status_id')
                    ->where('i.proposal_id', $invoice['proposal_id'])->where('i.deleted_at', null)->where('s.code !=', 'VOID')->countAllResults();

                if ($other > 0) {
                    throw new RuntimeException(lang('Deletions.restoreConflictInvoice'));
                }
            }

            $this->undelete($model, $id);

            foreach (json_decode((string) $request['deleted_children'], true) ?: [] as $class => $ids) {
                if (isset(self::TYPES[$type]['children'][$class])) {
                    foreach ($ids as $childId) {
                        $this->undelete(new $class(), (int) $childId);
                    }
                }
            }

            $this->requests->update($requestId, ['restored_at' => date('Y-m-d H:i:s'), 'restored_by' => $userId]);
        });
    }

    /**
     * Load the facts used by blockReason().
     *
     * @param string               $type TYPES key.
     * @param array<string, mixed> $row  Record.
     *
     * @return array<string, mixed>
     */
    public function facts(string $type, array $row): array
    {
        $db = db_connect();
        $id = (int) $row['id'];

        if (in_array($type, self::MASTER, true)) {
            return ['in_use' => (new (self::TYPES[$type]['model'])())->isInUse($id)];
        }

        return match ($type) {
            'proposal' => [
                'status'      => (string) $db->table('client_proposal_status')->where('id', $row['status_id'])->get()->getRow()?->code,
                'revision_no' => (int) $row['revision_no'],
                'linked'      => $db->table('invoice')->where(['proposal_id' => $id, 'deleted_at' => null])->countAllResults() > 0
                    || $db->table('agreement')->where(['proposal_id' => $id, 'deleted_at' => null])->countAllResults() > 0
                    || $db->table('purchase_order')->where(['proposal_id' => $id, 'deleted_at' => null])->countAllResults() > 0,
            ],
            'invoice'        => ['status' => (string) $db->table('invoice_status')->where('id', $row['status_id'])->get()->getRow()?->code],
            'purchase_order' => ['status' => (string) $row['status']],
            // Linked: an order uses it (proposal, or the PO a supply contract was made from), or a stage was invoiced.
            'contract'       => ['status' => (string) $row['status'], 'linked' => $db->table('client_proposal_list')->where(['contract_id' => $id, 'deleted_at' => null])->countAllResults() > 0
                || $db->table('purchase_order')->where(['contract_id' => $id, 'deleted_at' => null])->countAllResults() > 0
                || $db->table('invoice i')->join('contract_stage cs', 'cs.id = i.contract_stage_id')->where(['cs.contract_id' => $id, 'i.deleted_at' => null])->countAllResults() > 0],
            default          => [],
        };
    }

    /**
     * Whether a record can be requested for deletion now (for showing the button).
     *
     * @param string               $type TYPES key.
     * @param array<string, mixed> $row  Record.
     *
     * @return bool
     */
    public function isDeletable(string $type, array $row): bool
    {
        return self::blockReason($type, $this->facts($type, $row)) === null;
    }

    /**
     * Readable label of a record (stored with the request).
     *
     * @param string               $type TYPES key.
     * @param array<string, mixed> $row  Record.
     *
     * @return string
     */
    public static function label(string $type, array $row): string
    {
        return match ($type) {
            'customer'       => up((string) $row['cl_organization_name']),
            'contact'        => ContactPersonModel::displayName($row),
            'product'        => $row['pl_sku'] . ' ' . up((string) $row['pl_title']),
            'vendor'         => up((string) $row['vd_name']),
            'proposal'       => ProposalModel::displayNumber($row) . ' ' . up((string) $row['cpl_proposal_title']),
            'invoice'        => InvoiceModel::displayNumber($row),
            'purchase_order' => PurchaseOrderModel::displayNumber($row),
            'contract'       => \App\Models\ContractModel::displayNumber($row) . ' ' . up((string) $row['title']),
            default          => $type . ' #' . $row['id'],
        };
    }

    /**
     * Throw when the record cannot be deleted.
     *
     * @param string               $type TYPES key.
     * @param array<string, mixed> $row  Record.
     *
     * @return void
     */
    private function assertDeletable(string $type, array $row): void
    {
        $reason = self::blockReason($type, $this->facts($type, $row));

        if ($reason !== null) {
            throw new RuntimeException(lang($reason));
        }
    }

    /**
     * The (not deleted) record or an error.
     *
     * @param string $type TYPES key.
     * @param int    $id   Record id.
     *
     * @return array<string, mixed>
     */
    private function record(string $type, int $id): array
    {
        if (! isset(self::TYPES[$type])) {
            throw new RuntimeException(lang('Deletions.unknownType'));
        }

        return (new (self::TYPES[$type]['model'])())->find($id) ?? throw new RuntimeException(lang('Deletions.recordGone'));
    }

    /**
     * Soft-delete a record and its child rows (audited model deletes).
     *
     * @param string $type TYPES key.
     * @param int    $id   Record id.
     *
     * @return array<class-string, list<int>> Deleted child ids per model.
     */
    private function softDelete(string $type, int $id): array
    {
        $children = [];

        foreach (self::TYPES[$type]['children'] as $class => $spec) {
            [$foreignKey, $extra] = is_array($spec) ? $spec : [$spec, []];
            $model                = new $class();

            foreach ($model->where($foreignKey, $id)->where($extra)->findColumn('id') ?? [] as $childId) {
                $model->delete((int) $childId);
                $children[$class][] = (int) $childId;
            }
        }

        (new (self::TYPES[$type]['model'])())->delete($id);

        return $children;
    }

    /**
     * Clear deleted_at of a row and write the audit row (models have no audited "restore").
     *
     * @param \App\Models\BaseModel $model Model of the table.
     * @param int                   $id    Row id.
     *
     * @return void
     */
    private function undelete(\App\Models\BaseModel $model, int $id): void
    {
        $table = $model->getTable();
        $db    = db_connect();
        $row   = $db->table($table)->where('id', $id)->get()->getRowArray();

        if ($row === null || $row['deleted_at'] === null) {
            return;
        }

        $db->table($table)->where('id', $id)->update(['deleted_at' => null]);
        AuditLogger::log($table, $id, 'UPDATE', ['deleted_at' => $row['deleted_at']], ['deleted_at' => null]);
    }

    /**
     * Lock a request row.
     *
     * @param BaseConnection $db        Connection in the running transaction.
     * @param int            $requestId Request id.
     *
     * @return array<string, mixed>
     */
    private function lock(BaseConnection $db, int $requestId): array
    {
        return $db->query('SELECT * FROM deletion_request WHERE id = ? FOR UPDATE', [$requestId])->getRowArray()
            ?? throw new RuntimeException(lang('Deletions.notFound'));
    }
}
