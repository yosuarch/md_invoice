<?php

declare(strict_types=1);

use App\Models\ActivityModel;
use App\Models\AttachmentModel;
use App\Models\ProposalModel;
use App\Services\DeletionService;
use App\Services\NotificationService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Deletion with approval: which records can be deleted, four-eyes, and who may ask / approve.
 *
 * @internal
 */
final class DeletionLogicTest extends CIUnitTestCase
{
    public function testMasterDataOnlyWhenNotInUse(): void
    {
        foreach (['customer', 'contact', 'product', 'vendor'] as $type) {
            $this->assertNull(DeletionService::blockReason($type, ['in_use' => false]), $type);
            $this->assertSame('Deletions.blockInUse', DeletionService::blockReason($type, ['in_use' => true]), $type);
        }
    }

    public function testProposalOnlyAnUnsentUnlinkedDraft(): void
    {
        $this->assertNull(DeletionService::blockReason('proposal', ['status' => 'DRAFT', 'revision_no' => 0, 'linked' => false]));
        $this->assertSame('Deletions.blockProposalSent', DeletionService::blockReason('proposal', ['status' => 'DRAFT', 'revision_no' => 1, 'linked' => false]));
        $this->assertSame('Deletions.blockProposalSent', DeletionService::blockReason('proposal', ['status' => 'CANCEL_BY_CLIENT', 'revision_no' => 0, 'linked' => false]));
        $this->assertSame('Deletions.blockProposalLinked', DeletionService::blockReason('proposal', ['status' => 'DRAFT', 'revision_no' => 0, 'linked' => true]));
    }

    public function testInvoicesAndPurchaseOrdersOnlyAsDraft(): void
    {
        $this->assertNull(DeletionService::blockReason('invoice', ['status' => 'DRAFT']));
        $this->assertSame('Deletions.blockNotDraft', DeletionService::blockReason('invoice', ['status' => 'ISSUED']));
        $this->assertNull(DeletionService::blockReason('purchase_order', ['status' => 'DRAFT']));
        $this->assertSame('Deletions.blockNotDraft', DeletionService::blockReason('purchase_order', ['status' => 'SENT']));
    }

    public function testFinancialRecordsAreNotDeletableTypes(): void
    {
        foreach (['payment', 'refund', 'credit_note', 'delivery_note', 'agreement', 'audit_log'] as $type) {
            $this->assertSame('Deletions.unknownType', DeletionService::blockReason($type, []), $type);
        }
    }

    public function testFourEyes(): void
    {
        $request = ['status' => 'PENDING', 'requested_by' => 5];

        $this->assertFalse(DeletionService::canDecide($request, 5));
        $this->assertTrue(DeletionService::canDecide($request, 6));
        $this->assertFalse(DeletionService::canDecide(['status' => 'APPROVED'] + $request, 6));
    }

    public function testWhoMayAskAndApprove(): void
    {
        $matrix  = config('AuthGroups')->matrix;
        $request = NotificationService::groupsWith('records.delete_request', $matrix);
        $approve = NotificationService::groupsWith('records.delete_approve', $matrix);
        sort($approve);

        $this->assertSame(['app_admin'], $request);
        $this->assertSame(['app_admin', 'management'], $approve);
    }

    public function testManagementRunsTheWholePipeline(): void
    {
        $granted = config('AuthGroups')->matrix['management'];

        foreach (['proposals.manage', 'proposals.approve', 'invoices.manage', 'invoices.void', 'payments.record', 'payments.reverse',
            'credit_notes.manage', 'deliveries.manage', 'products.manage', 'vendors.manage', 'purchases.manage', 'purchases.receive', 'prices.override'] as $perm) {
            $this->assertTrue(NotificationService::grants($granted, $perm), $perm);
        }

        foreach (['settings.manage', 'settings.system', 'users.manage', 'backups.manage', 'audit.view'] as $perm) {
            $this->assertFalse(NotificationService::grants($granted, $perm), $perm);
        }
    }

    public function testContractOnlyAnUnlinkedDraft(): void
    {
        $this->assertNull(DeletionService::blockReason('contract', ['status' => 'DRAFT', 'linked' => false]));
        $this->assertSame('Deletions.blockContractLinked', DeletionService::blockReason('contract', ['status' => 'DRAFT', 'linked' => true]));
        $this->assertSame('Deletions.blockNotDraft', DeletionService::blockReason('contract', ['status' => 'APPROVED', 'linked' => false]));
    }

    public function testDiscardOnlyUnnumberedDraftsOfTheCreator(): void
    {
        $facts    = ['status' => 'DRAFT', 'revision_no' => 0, 'linked' => false];
        $draft    = ['cpl_id' => ProposalModel::DRAFT_PREFIX . 'abc123', 'created_by' => 5];
        $numbered = ['cpl_id' => 'QUO/2026/11/0007', 'created_by' => 5];

        $this->assertNull(DeletionService::discardBlock($draft, $facts, 5, false));
        $this->assertNull(DeletionService::discardBlock($draft, $facts, 9, true), 'records.view_all may discard any draft');
        $this->assertSame('Deletions.discardNotOwn', DeletionService::discardBlock($draft, $facts, 9, false));
        $this->assertSame('Deletions.discardNumbered', DeletionService::discardBlock($numbered, $facts, 5, true));
        $this->assertSame('Deletions.blockProposalSent', DeletionService::discardBlock($draft, ['revision_no' => 1] + $facts, 5, false));
        $this->assertSame('Deletions.blockProposalLinked', DeletionService::discardBlock($draft, ['linked' => true] + $facts, 5, false));
    }

    public function testChildrenGoWithProposalAndContract(): void
    {
        $proposal = DeletionService::TYPES['proposal']['children'];
        $contract = DeletionService::TYPES['contract']['children'];

        $this->assertSame(['proposal_id', ['done_at' => null]], $proposal[ActivityModel::class], 'only open activities');
        $this->assertSame(['entity_id', ['entity_type' => 'proposal']], $proposal[AttachmentModel::class]);
        $this->assertSame(['contract_id', ['done_at' => null]], $contract[ActivityModel::class]);
        $this->assertSame(['entity_id', ['entity_type' => 'contract']], $contract[AttachmentModel::class]);
    }

    public function testUrl(): void
    {
        $this->assertSame('purchase-orders/7', DeletionService::url('purchase_order', 7));
    }
}
