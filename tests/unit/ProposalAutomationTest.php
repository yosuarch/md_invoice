<?php

declare(strict_types=1);

use App\Models\ProposalModel;
use App\Services\ProposalService;
use App\Services\ProposalWorkflow as P;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Proposal automations: draft placeholder numbers and the expiry reminder rule.
 *
 * @internal
 */
final class ProposalAutomationTest extends CIUnitTestCase
{
    public function testPlaceholderNumberIsShownAsDraft(): void
    {
        $draft = ['id' => 12, 'cpl_id' => ProposalModel::DRAFT_PREFIX . '0a1b2c3d4e5f6a7b'];

        $this->assertTrue(ProposalModel::isPlaceholder($draft['cpl_id']));
        $this->assertFalse(ProposalModel::isPlaceholder('QUO/2026/11/0001'));
        $this->assertSame('Draft #12', ProposalModel::displayNumber($draft, 'en'));
        $this->assertSame('Draf #12', ProposalModel::displayNumber($draft, 'id'));
        $this->assertSame('QUO/2026/11/0001', ProposalModel::displayNumber(['id' => 12, 'cpl_id' => 'QUO/2026/11/0001']));
    }

    public function testExpiryReminderWindow(): void
    {
        $sent = ['status_code' => P::PROPOSE, 'valid_until' => '2026-12-02', 'reminded_expiry_on' => null];

        $this->assertTrue(ProposalService::expiryReminderDue($sent, '2026-11-29', 3), 'expires within 3 days');
        $this->assertTrue(ProposalService::expiryReminderDue(['valid_until' => '2026-11-29'] + $sent, '2026-11-29', 3), 'expires today');
        $this->assertFalse(ProposalService::expiryReminderDue(['valid_until' => '2026-12-03'] + $sent, '2026-11-29', 3), 'not yet');
        $this->assertFalse(ProposalService::expiryReminderDue(['valid_until' => '2026-11-28'] + $sent, '2026-11-29', 3), 'already expired');
        $this->assertFalse(ProposalService::expiryReminderDue(['valid_until' => null] + $sent, '2026-11-29', 3), 'no validity');
        $this->assertFalse(ProposalService::expiryReminderDue(['reminded_expiry_on' => '2026-11-28'] + $sent, '2026-11-29', 3), 'once');
        $this->assertFalse(ProposalService::expiryReminderDue($sent, '2026-11-29', 0), 'switched off');
    }

    public function testExpiryReminderOnlyForProposalsWaitingForTheSchool(): void
    {
        $sent = ['valid_until' => '2026-11-30', 'reminded_expiry_on' => null];

        $this->assertTrue(ProposalService::expiryReminderDue(['status_code' => P::UNDER_REVIEW] + $sent, '2026-11-29', 3));

        foreach ([P::DRAFT, P::STORE_APPROVE, P::CANCEL_BY_CLIENT, P::CANCEL_BY_STORE] as $status) {
            $this->assertFalse(ProposalService::expiryReminderDue(['status_code' => $status] + $sent, '2026-11-29', 3), $status);
        }
    }
}
