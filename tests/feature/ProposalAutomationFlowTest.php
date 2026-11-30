<?php

declare(strict_types=1);

use App\Models\ActivityModel;
use App\Models\DeletionRequestModel;
use App\Models\NotificationModel;
use App\Models\ProductModel;
use App\Models\ProposalItemModel;
use App\Models\ProposalModel;
use App\Services\ActivityService;
use App\Services\DeletionService;
use App\Services\DocumentSequence;
use App\Services\ProposalService;
use App\Services\ProposalWorkflow as W;
use Tests\Support\AppTestCase;

/**
 * Proposal automations: QUO number on first send (discarded drafts leave no gap), direct discard with its open
 * activities and restore, follow-up + approver notification on send, expiry reminders, copy lines at today's prices.
 *
 * @internal
 */
final class ProposalAutomationFlowTest extends AppTestCase
{
    private int $admin;
    private int $product;
    private int $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin    = $this->createUser('app_admin');
        $this->product  = $this->createProduct();
        $this->customer = $this->createCustomer();
    }

    /**
     * @return int New draft proposal id.
     */
    private function draft(int $userId, array $header = []): int
    {
        return (new ProposalService())->create($header + ['customer_id' => $this->customer, 'cpl_proposal_title' => 'Automation test'],
            [['product_id' => $this->product, 'quantity' => '2', 'unit_price' => '1000']], $userId);
    }

    public function testNumberOnFirstSendAndDiscardedDraftsLeaveNoGap(): void
    {
        $service = new ProposalService();
        $first   = $this->draft($this->admin);
        $second  = $this->draft($this->admin);

        $this->assertTrue(ProposalModel::isPlaceholder((new ProposalModel())->find($first)['cpl_id']), 'drafts have no QUO number');

        (new DeletionService())->discard($first, $this->admin, false);
        $this->assertNull((new ProposalModel())->find($first), 'discarded = soft deleted');

        $expected = (new DocumentSequence())->preview('QUO');
        $service->changeStatus($second, W::PROPOSE, '', $this->canAll, $this->admin);
        $this->assertSame($expected, (new ProposalModel())->find($second)['cpl_id'], 'the next number, no gap');

        // Sending again (negotiation) keeps the number.
        $service->changeStatus($second, W::UNDER_REVIEW, 'Lower price please', $this->canAll, $this->admin);
        $service->changeStatus($second, W::PROPOSE, '', $this->canAll, $this->admin);
        $this->assertSame($expected, (new ProposalModel())->find($second)['cpl_id']);

        $this->expectException(RuntimeException::class);
        (new DeletionService())->discard($second, $this->admin, true); // numbered and sent
    }

    public function testDiscardTakesOpenActivitiesAndRestoreBringsThemBack(): void
    {
        $sales    = $this->createUser('sales');
        $id       = $this->draft($sales);
        $activity = (new ActivityService(canAssign: false))->save(null, ['proposal_id' => $id, 'subject' => 'Call the school', 'due_on' => date('Y-m-d', strtotime('+2 days'))], $sales);

        $this->assertNotNull(DeletionService::discardBlock((new ProposalModel())->find($id), (new DeletionService())->facts('proposal', (new ProposalModel())->find($id)), $this->admin, false), 'not the creator');

        (new DeletionService())->discard($id, $sales, false);
        $this->assertNull((new ActivityModel())->find($activity), 'open follow-up deleted with the draft');
        $this->assertSame([], (new ProposalItemModel())->where('proposal_id', $id)->findAll());

        $request = (new DeletionRequestModel())->where(['entity_type' => 'proposal', 'entity_id' => $id])->first();
        $this->assertSame('APPROVED', $request['status'], 'listed in the trash');

        (new DeletionService())->restore((int) $request['id'], $this->admin);
        $this->assertNotNull((new ProposalModel())->find($id));
        $this->assertNotNull((new ActivityModel())->find($activity));
        $this->assertCount(1, (new ProposalItemModel())->where('proposal_id', $id)->findAll());
    }

    public function testSendCreatesOneFollowUpAndNotifiesApprovers(): void
    {
        $manager = $this->createUser('management');
        $service = new ProposalService();
        $id      = $this->draft($this->admin);

        $service->changeStatus($id, W::PROPOSE, '', $this->canAll, $this->admin);

        $open = (new ActivityModel())->where(['proposal_id' => $id, 'done_at' => null])->findAll();
        $this->assertCount(1, $open);
        $this->assertSame($this->admin, (int) $open[0]['assigned_to'], 'no rep account: the sender follows up');
        $this->assertSame(date('Y-m-d', strtotime('+' . config('Documents')->proposalFollowUpDays . ' days')), $open[0]['due_on']);

        $this->assertNotNull((new NotificationModel())->where(['user_id' => $manager, 'type' => 'proposalToApprove'])->first());
        $this->assertNull((new NotificationModel())->where(['user_id' => $this->admin, 'type' => 'proposalToApprove'])->first(), 'not the sender');

        // A revision sent while the follow-up is still open adds no second one.
        $service->changeStatus($id, W::UNDER_REVIEW, 'Other quantity', $this->canAll, $this->admin);
        $service->changeStatus($id, W::PROPOSE, '', $this->canAll, $this->admin);
        $this->assertSame(1, (new ActivityModel())->where(['proposal_id' => $id, 'done_at' => null])->countAllResults());
    }

    public function testExpiryReminderOnce(): void
    {
        $service = new ProposalService();
        $id      = $this->draft($this->admin, ['valid_until' => date('Y-m-d', strtotime('+2 days'))]);
        $service->changeStatus($id, W::PROPOSE, '', $this->canAll, $this->admin);

        $this->assertSame(1, $service->checkExpiring());
        $this->assertSame(0, $service->checkExpiring(), 'once per validity date');
        $this->assertSame(date('Y-m-d'), (new ProposalModel())->find($id)['reminded_expiry_on']);
        $this->assertSame(1, (new ActivityModel())->where(['proposal_id' => $id, 'priority' => 'HIGH', 'activity_type' => 'TASK'])->countAllResults());
    }

    public function testCopyLinesUseTodaysPriceAndSkipInactiveProducts(): void
    {
        $inactive = $this->createProduct();
        (new ProductModel())->update($this->product, ['id' => $this->product, 'pl_price' => '1500']);
        (new ProductModel())->update($inactive, ['id' => $inactive, 'is_active' => 0]);

        $copy = (new ProposalService())->copyLines([
            ['product_id' => $this->product, 'quantity' => '4.000', 'item_title' => 'custom title', 'item_description' => 'blue'],
            ['product_id' => $inactive, 'quantity' => '1'],
        ], null, date('Y-m-d'));

        $this->assertSame(1, $copy['skipped']);
        $this->assertCount(1, $copy['lines']);
        $this->assertSame('1500.00', (string) $copy['lines'][0]['unit_price'], 'current list price, not the old one');
        $this->assertSame('4.000', $copy['lines'][0]['quantity']);
        $this->assertSame('custom title', $copy['lines'][0]['item_title']);
        $this->assertSame('blue', $copy['lines'][0]['item_description']);
    }
}
