<?php

namespace App\Controllers;

use App\Models\DeliveryNoteModel;
use App\Models\InvoiceModel;
use App\Models\PaymentModel;
use App\Models\ProposalModel;
use Throwable;

/**
 * Staff dashboard (landing page after login): open proposals, unpaid and past-due invoices,
 * cash received this month, and the unpaid invoices that are due first.
 */
class Dashboard extends BaseController
{
    /**
     * Show summary cards and invoices due soon (each part only with the matching permission).
     *
     * @return string Rendered view.
     */
    public function index(): string
    {
        try {
            $invoices = new InvoiceModel();
            $data     = [
                'stats'      => $this->getStats($invoices),
                'dueSoon'    => user_can('invoices.view') ? $invoices->dueSoon(8, $this->scopeSql()) : null,
                'pipeline'   => $this->getPipeline(),
                'followUps'  => (new \App\Models\ActivityModel())->withDetails()
                    ->where('crm_activity.assigned_to', $this->userId())->where('crm_activity.done_at', null)
                    ->where('crm_activity.due_on <=', date('Y-m-d', strtotime('+7 days')))
                    ->orderBy("crm_activity.priority = 'HIGH'", 'DESC', false)->orderBy('crm_activity.due_on')->findAll(8),
            ];
        } catch (Throwable $e) {
            log_message('error', 'Dashboard failed: {message}', ['message' => $e->getMessage()]);

            $data = [
                'stats'      => [],
                'dueSoon'    => null,
                'pipeline'   => [],
                'followUps'  => null,
                'error'      => lang('Messages.dashboardFailed'),
            ];
        }

        return view('dashboard/index', array_merge($data, self::pipelineFlow($data['stats'], $data['pipeline'])));
    }

    /**
     * Steps of the animated order pipeline (card key => card key shown as a warning on that step), in order.
     *
     * @var array<string, string|null>
     */
    public const FLOW = [
        'open_proposals'  => 'expiring',
        'to_approve'      => 'price_approvals',
        'to_invoice'      => null,
        'unpaid'          => 'past_due',
        'to_ship'         => null,
        'deliveries_open' => null,
    ];

    /**
     * Split the dashboard cards into the animated order pipeline and the remaining pipeline cards.
     * Pure: the cards are already filtered by permission and scoped. The flow needs at least two steps.
     *
     * @param list<array<string, mixed>> $stats    Stat cards (with `key`).
     * @param list<array<string, mixed>> $pipeline Pipeline cards (with `key`).
     *
     * @return array{flow: list<array<string, mixed>>, pipeline: list<array<string, mixed>>} Steps (card + `warn` card or null, `busy`) and the cards left for the grid.
     */
    public static function pipelineFlow(array $stats, array $pipeline): array
    {
        $byKey = array_column(array_merge($stats, $pipeline), null, 'key');
        $flow  = [];
        $used  = [];

        foreach (self::FLOW as $key => $warnKey) {
            if (! isset($byKey[$key])) {
                continue;
            }

            $warn   = $warnKey !== null && isset($byKey[$warnKey]) ? $byKey[$warnKey] : null;
            $flow[] = $byKey[$key] + ['warn' => $warn, 'busy' => (int) $byKey[$key]['value'] > 0];
            $used[] = $key;

            if ($warn !== null) {
                $used[] = $warnKey;
            }
        }

        if (count($flow) < 2) {
            return ['flow' => [], 'pipeline' => $pipeline];
        }

        return ['flow' => $flow, 'pipeline' => array_values(array_filter($pipeline, static fn (array $c): bool => ! in_array($c['key'] ?? '', $used, true)))];
    }

    /**
     * Order pipeline (work queues across modules): proposals to invoice, invoices with goods to ship,
     * deliveries on the way, refunds due. Only the queues the user may open.
     *
     * @return list<array{label: string, value: int, icon: string, color: string, note: string, url: string}>
     */
    private function getPipeline(): array
    {
        $cards = [];

        if (user_can('prices.override')) {
            $cards[] = ['key' => 'price_approvals', 'label' => lang('Proposals.dashPriceApprovals'), 'value' => $this->scope()->proposals((new ProposalModel())->search(['status' => 'price_pending']))->countAllResults(), 'icon' => 'shield-exclamation', 'color' => 'danger', 'note' => lang('Proposals.dashPriceApprovalsNote'), 'url' => site_url('proposals?status=price_pending')];
        }

        // Sent proposals waiting for management's approval.
        if (user_can('proposals.approve')) {
            $cards[] = ['key' => 'to_approve', 'label' => lang('Proposals.dashToApprove'), 'value' => $this->scope()->proposals((new ProposalModel())->search(['status' => 'to_approve']))->countAllResults(), 'icon' => 'check2-square', 'color' => 'success', 'note' => lang('Proposals.dashToApproveNote'), 'url' => site_url('proposals?status=to_approve')];
        }

        // Sent proposals about to expire (the owner also gets a reminder task from proposals:check).
        if (user_can('proposals.manage')) {
            $cards[] = ['key' => 'expiring', 'label' => lang('Proposals.dashExpiring'), 'value' => $this->scope()->proposals((new ProposalModel())->search(['status' => 'expiring']))->countAllResults(), 'icon' => 'hourglass-split', 'color' => 'warning', 'note' => lang('Proposals.dashExpiringNote', [config(\Config\Documents::class)->proposalExpiryNoticeDays]), 'url' => site_url('proposals?status=expiring')];
        }

        if (user_can('contracts.manage') || user_can('contracts.approve')) {
            $config  = config('Contracts');
            $service = new \App\Services\ContractService();
            $service->checkLazily();
            $soon    = date('Y-m-d', strtotime('+' . $config->expiringDays . ' days'));
            $watch   = 0;

            // Active contracts ending soon or nearly used up, and approved ones still waiting for the signed scan.
            foreach ($this->scope()->contracts((new \App\Models\ContractModel())->whereIn('contract.status', ['ACTIVE', 'APPROVED']))->findAll() as $c) {
                $watch += $c['status'] === 'APPROVED' || $c['end_date'] <= $soon || $service->usage((int) $c['id'])['percent'] >= $config->warnPercent ? 1 : 0;
            }

            $cards[] = ['key' => 'contracts_attention', 'label' => lang('Dashboard.contractsAttention'), 'value' => $watch, 'icon' => 'file-earmark-ruled', 'color' => 'warning', 'note' => lang('Dashboard.contractsAttentionNote'), 'url' => site_url('contracts?status=attention')];
        }

        if (user_can('tasks.assign')) {
            $cards[] = ['key' => 'team_overdue', 'label' => lang('Tasks.dashTeamOverdue'), 'value' => (new \App\Models\ActivityModel())->where('done_at', null)->where('due_on <', date('Y-m-d'))
                ->where('assigned_to !=', $this->userId())->countAllResults(), 'icon' => 'alarm', 'color' => 'danger', 'note' => lang('Tasks.dashTeamOverdueNote'), 'url' => site_url('tasks?who=all&view=overdue')];
        }

        if (user_can('records.delete_approve')) {
            $cards[] = ['key' => 'deletions', 'label' => lang('Deletions.dashCard'), 'value' => (new \App\Models\DeletionRequestModel())->where('status', 'PENDING')->where('requested_by !=', $this->userId())->countAllResults(), 'icon' => 'trash3', 'color' => 'danger', 'note' => lang('Deletions.dashCardNote'), 'url' => site_url('deletions')];
        }

        if (user_can('proposals.view')) {
            $cards[] = ['key' => 'to_invoice', 'label' => lang('Dashboard.toInvoice'), 'value' => $this->scope()->proposals((new ProposalModel())->search(['status' => 'to_invoice']))->countAllResults(), 'icon' => 'check2-circle', 'color' => 'primary', 'note' => lang('Dashboard.toInvoiceNote'), 'url' => site_url('proposals?status=to_invoice')];
        }

        if (user_can('invoices.view')) {
            $cards[] = ['key' => 'to_ship', 'label' => lang('Dashboard.toShip'), 'value' => $this->scope()->invoices((new InvoiceModel())->search(['status' => 'to_ship']))->countAllResults(), 'icon' => 'box-seam', 'color' => 'info', 'note' => lang('Dashboard.toShipNote'), 'url' => site_url('invoices?status=to_ship')];
        }

        if (user_can('deliveries.view')) {
            $cards[] = ['key' => 'deliveries_open', 'label' => lang('Dashboard.deliveriesOpen'), 'value' => $this->scope()->invoices((new DeliveryNoteModel())->search(['status' => 'open']))->countAllResults(), 'icon' => 'truck', 'color' => 'primary', 'note' => lang('Dashboard.deliveriesOpenNote'), 'url' => site_url('deliveries?status=open')];
        }

        if (user_can('invoices.view')) {
            $cards[] = ['key' => 'refunds_due', 'label' => lang('Dashboard.refundsDue'), 'value' => $this->scope()->invoices((new InvoiceModel())->search(['status' => 'refund_due']))->countAllResults(), 'icon' => 'arrow-counterclockwise', 'color' => 'warning', 'note' => lang('Dashboard.refundsDueNote'), 'url' => site_url('invoices?status=refund_due')];
        }

        return $cards;
    }

    /**
     * Invoice scope condition for raw queries, or null when the user sees everything.
     *
     * @return string|null
     */
    private function scopeSql(): ?string
    {
        return $this->scope()->seesAll() ? null : $this->scope()->invoiceSql();
    }

    /**
     * Build the stat cards the user may see.
     *
     * @param InvoiceModel $invoices Invoice model.
     *
     * @return list<array{label: string, value: int|string, icon: string, color: string, note?: string, url?: string}>
     */
    private function getStats(InvoiceModel $invoices): array
    {
        $stats = [];

        if (user_can('proposals.view')) {
            $stats[] = [
                'key'   => 'open_proposals',
                'label' => lang('Dashboard.openProposals'),
                'value' => $this->scope()->proposals((new ProposalModel())->search(['status' => 'open']))->countAllResults(),
                'icon'  => 'file-earmark-text',
                'color' => 'primary',
                'url'   => site_url('proposals?status=open'),
            ];
        }

        if (user_can('invoices.view')) {
            $unpaid  = $invoices->unpaidSummary(false, $this->scopeSql());
            $pastDue = $invoices->unpaidSummary(true, $this->scopeSql());

            $stats[] = [
                'key'   => 'unpaid',
                'label' => lang('Dashboard.unpaidInvoices'),
                'value' => $unpaid['count'],
                'note'  => lang('Dashboard.amountOpen', [format_idr($unpaid['balance'], 0)]),
                'icon'  => 'receipt',
                'color' => 'warning',
                'url'   => site_url('invoices?status=unpaid'),
            ];
            $stats[] = [
                'key'   => 'past_due',
                'label' => lang('Dashboard.pastDueInvoices'),
                'value' => $pastDue['count'],
                'note'  => lang('Dashboard.amountOpen', [format_idr($pastDue['balance'], 0)]),
                'icon'  => 'exclamation-octagon',
                'color' => 'danger',
                'url'   => site_url('invoices?status=past_due'),
            ];
        }

        if (user_can('payments.view')) {
            $month   = date('Y-m');
            $stats[] = [
                'key'   => 'received_month',
                'label' => lang('Dashboard.receivedThisMonth'),
                'value' => format_idr((new PaymentModel())->receivedInMonth($month), 0),
                'note'  => lang('Dashboard.receivedNote'),
                'icon'  => 'cash-coin',
                'color' => 'success',
                'url'   => site_url('payments?month=' . $month),
            ];
        }

        return $stats;
    }
}
