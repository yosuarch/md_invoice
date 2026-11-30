<?php
/**
 * Contract page: party, details, value use, orders (proposals / purchase orders), agreed prices, payment schedule,
 * addenda, activities, files (the signed scan activates an approved contract) and actions.
 *
 * @var array<string, mixed>       $contract  ContractModel::withDetails() row.
 * @var array<string, mixed>       $usage     ContractService::usage().
 * @var array<string, mixed>|null  $wh        Estimated treasurer withholding on the value (customer contracts with a value).
 * @var list<array<string, mixed>> $callOffs  Proposals of the contract (withDetails; customer contracts).
 * @var list<array<string, mixed>> $purchaseOrders Purchase orders of the contract (vendor contracts).
 * @var list<array<string, mixed>> $addenda
 * @var bool                       $state     Paid with state money.
 * @var list<array{0: int, 1: int}> $close    Call-offs close together (splitting notice).
 * @var array<string, mixed>|null  $activityPanel
 * @var list<array<string, mixed>> $files
 * @var array<string, string>      $missing   What is missing to activate (language keys).
 * @var list<array<string, mixed>> $prices    Agreed prices (ContractPriceModel::forContract()).
 * @var list<array<string, mixed>> $stages    Payment stages (PROJECT).
 * @var array<int, string|null>    $stageBlocks Stage id => why it cannot be invoiced.
 * @var array<string, mixed>|null  $project   Approved project proposal (PROJECT).
 * @var array<string, mixed>       $stagePlan ContractStageService::planAmounts(): amount per stage, percent total.
 */

use App\Models\ContractModel;

$id      = (int) $contract['id'];
$number  = ContractModel::displayNumber($contract);
$status  = ContractModel::displayStatus($contract);
$approve = user_can('contracts.approve');
$manage  = user_can('contracts.manage');
$actions = '<a href="' . site_url("contracts/{$id}/pdf") . '" target="_blank" hx-boost="false" class="btn btn-outline-primary"><i class="bi bi-file-earmark-pdf me-1"></i>PDF</a>';

if ($manage && in_array($contract['status'], ['DRAFT', 'APPROVED', 'ACTIVE', 'EXPIRED'], true)) {
    $actions .= ' <a href="' . site_url("contracts/{$id}/edit") . '" class="btn btn-outline-primary"><i class="bi bi-pencil me-1"></i>' . esc(lang('App.edit')) . '</a>';
}

if ($status === 'ACTIVE' && $contract['party_type'] === 'CUSTOMER' && user_can('proposals.manage')) {
    $actions .= ' <a href="' . site_url('proposals/new?contract=' . $id) . '" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>' . esc(lang('Contracts.newProposal')) . '</a>';
}

if ($status === 'ACTIVE' && $contract['party_type'] === 'VENDOR' && user_can('purchases.manage')) {
    $actions .= ' <a href="' . site_url('purchase-orders/new?vendor=' . (int) $contract['vendor_id']) . '" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>' . esc(lang('Contracts.newPurchaseOrder')) . '</a>';
}

if ($approve && $contract['status'] === 'DRAFT') {
    $actions .= ' <form method="post" action="' . site_url("contracts/{$id}/approve") . '" class="d-inline" data-confirm="' . esc(lang('Contracts.approveConfirm'), 'attr') . '">' . csrf_field()
        . '<button type="submit" class="btn btn-success"' . ($missing !== [] ? ' disabled' : '') . ' ' . tip('contractApprove') . '><i class="bi bi-check2-circle me-1"></i>' . esc(lang('Contracts.approve')) . '</button></form>';
}

if ($approve && $contract['status'] === 'APPROVED') {
    $actions .= ' <button type="button" class="btn btn-outline-success" data-bs-toggle="modal" data-bs-target="#activate-modal" ' . tip('contractActivateNoScan') . '><i class="bi bi-lightning me-1"></i>' . esc(lang('Contracts.activateWithoutScan')) . '</button>';
}

$actions .= ' ' . view('components/deletion_request', ['type' => 'contract', 'record' => $contract]);
$row = static fn (string $label, string $value): string => '<dt class="col-5 text-body-secondary fw-normal">' . esc($label) . '</dt><dd class="col-7">' . $value . '</dd>';
?>
<?= $this->extend('layouts/app_layout') ?>

<?= $this->section('title') ?><?= esc($number) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?= view('components/page_header', [
    'title'      => $number,
    'subtitle'   => up($contract['title']) . ' · ' . up((string) $contract['party_label']),
    'help'       => 'contracts',
    'breadcrumb' => [[lang('Contracts.title'), site_url('contracts')], [$number, '']],
    'actions'    => $actions,
]) ?>

<?php if ($missing !== []) : ?>
    <div class="alert alert-warning small"><strong><?= lang('Contracts.missingTitle') ?></strong>
        <ul class="mb-0"><?php foreach ($missing as $key) : ?><li><?= esc(lang($key)) ?></li><?php endforeach ?></ul></div>
<?php endif ?>
<?php if ($contract['status'] === 'APPROVED') : ?>
    <div class="alert alert-info small"><i class="bi bi-pen me-1"></i><?= lang('Contracts.approvedInfo') ?></div>
<?php endif ?>
<?php if ($status === 'EXPIRED') : ?><div class="alert alert-warning small"><?= lang('Contracts.expiredInfo') ?></div><?php endif ?>
<?php if (in_array($contract['status'], ['COMPLETED', 'TERMINATED'], true)) : ?>
    <div class="alert alert-dark small"><?= esc(lang($contract['status'] === 'COMPLETED' ? 'Contracts.completedInfo' : 'Contracts.terminatedInfo', [format_date($contract['closed_at'], true)])) ?><?= $contract['close_reason'] ? ': ' . esc($contract['close_reason']) : '' ?></div>
<?php endif ?>
<?php if ($close !== []) : ?>
    <div class="alert alert-warning small"><i class="bi bi-exclamation-triangle me-1"></i><?= esc(lang('Contracts.splitNotice', [config('Contracts')->splitNoticeDays])) ?></div>
<?php endif ?>

<div class="row g-3">
    <div class="col-12 col-xl-4">
        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold d-flex justify-content-between"><span><?= lang('App.details') ?></span><?= contract_status_badge($status) ?></div>
            <div class="card-body">
                <dl class="row mb-0 small">
                    <?php $partyValue = match ($contract['party_type']) {
                        'VENDOR' => '<a href="' . site_url('vendors/' . (int) $contract['vendor_id']) . '">' . esc(up((string) $contract['party_label'])) . '</a>',
                        'OTHER'  => esc(up((string) $contract['party_name'])) . (! empty($contract['party_address']) ? '<div class="text-body-secondary">' . esc(up($contract['party_address'])) . '</div>' : '') . (! empty($contract['party_tax_id']) ? '<div class="text-body-secondary">NPWP ' . esc($contract['party_tax_id']) . '</div>' : ''),
                        default  => customer_link($contract['customer_id'], $contract['customer_name']),
                    } ?>
                    <?= $row(code_label('contractParty', $contract['party_type']), $partyValue) ?>
                    <?= $row(lang('Contracts.scope'), esc($contract['scope_name'] ?? '-')) ?>
                    <?= $row(lang('Contracts.validity'), esc(format_date($contract['start_date']) . ' – ' . format_date($contract['end_date']))) ?>
                    <?php if ($contract['party_type'] === 'CUSTOMER') : ?>
                        <?= $row(lang('Contracts.funding'), esc($contract['funding_source_name'] ?? '-') . ($state ? ' <span class="badge bg-warning-subtle text-warning-emphasis border" tabindex="0" ' . tip('stateMoney') . '>' . esc(lang('Contracts.stateBadge')) . '</span>' : '')) ?>
                        <?= $row(lang('Contracts.budgetReference'), esc($contract['budget_reference'] ?? '-')) ?>
                        <?= $row(lang('Contracts.procurementReference'), esc(($contract['procurement_reference'] ?? '') ?: '-') . (! empty($contract['procurement_date']) ? ' · ' . esc(format_date($contract['procurement_date'])) : '')) ?>
                    <?php endif ?>
                    <?php if ($contract['exclusive']) : ?><?= $row(lang('Contracts.exclusive'), '<span class="badge bg-info-subtle text-info-emphasis border">' . esc(lang('App.yes')) . '</span>') ?><?php endif ?>
                    <?= $row(lang('Contracts.partySignatory'), esc(up((string) $contract['client_signatory_name']) ?: '-') . (! empty($contract['client_signatory_position']) ? '<div class="text-body-secondary">' . esc(up($contract['client_signatory_position'])) . '</div>' : '')) ?>
                    <?= $row(lang('Contracts.storeSignatory'), esc(up((string) $contract['store_signatory_name']) ?: '-')) ?>
                    <?= $row(lang('Proposals.salesRep'), esc(up((string) ($contract['rep_name'] ?? '')) ?: '-')) ?>
                    <?php if (! empty($contract['notes'])) : ?><?= $row(lang('Contracts.notes'), nl2br(esc($contract['notes']))) ?><?php endif ?>
                </dl>
            </div>
        </div>
        <?php if ($approve && in_array($contract['status'], ['ACTIVE', 'EXPIRED'], true)) : ?>
            <div class="d-flex flex-wrap gap-2 mb-3">
                <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#addendum-modal" <?= tip('contractAddendum') ?>><i class="bi bi-pencil-square me-1"></i><?= lang('Contracts.addendum') ?></button>
                <button type="button" class="btn btn-outline-success" data-bs-toggle="modal" data-bs-target="#complete-modal"><i class="bi bi-flag me-1"></i><?= lang('Contracts.complete') ?></button>
                <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#terminate-modal"><i class="bi bi-x-circle me-1"></i><?= lang('Contracts.terminate') ?></button>
            </div>
        <?php endif ?>
        <?= view('components/entity_files', ['type' => 'contract', 'id' => $id, 'returnTo' => 'contracts/' . $id, 'title' => lang('Contracts.files'), 'empty' => lang('Contracts.noFiles'), 'uploadLabel' => lang('Contracts.uploadFile'), 'files' => $files]) ?>
    </div>
    <div class="col-12 col-xl-8">
        <?php $vendorParty = $contract['party_type'] === 'VENDOR' ?>
        <?php if ($usage['ceiling'] !== null && $contract['party_type'] !== 'OTHER') : ?>
        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold"><i class="bi bi-speedometer me-1"></i><span tabindex="0" <?= tip('contractValue') ?>><?= lang('Contracts.ceiling') ?></span></div>
            <div class="card-body">
                <?= view('contracts/_usage', ['usage' => $usage]) ?>
                <div class="row g-2 text-center small">
                    <?php $cells = $vendorParty
                        ? ['ceiling' => 'Contracts.ceiling', 'approved' => 'Contracts.ordered', 'negotiating' => 'Contracts.poDrafts', 'remaining' => 'Contracts.remaining', 'invoiced' => 'Contracts.received']
                        : ['ceiling' => 'Contracts.ceiling', 'approved' => 'Contracts.approved', 'negotiating' => 'Contracts.negotiating', 'remaining' => 'Contracts.remaining', 'invoiced' => 'Contracts.invoiced', 'paid' => 'Contracts.paid'] ?>
                    <?php foreach ($cells as $key => $label) : ?>
                        <div class="col-6 col-md-4 col-lg-2"><div class="border rounded p-2 h-100"><div class="text-body-secondary"><?= lang($label) ?></div><div class="fw-semibold<?= $key === 'remaining' && bccomp((string) $usage['remaining'], '0', 2) <= 0 ? ' text-danger' : '' ?>"><?= esc(format_idr($usage[$key], 0)) ?></div></div></div>
                    <?php endforeach ?>
                </div>
                <p class="small text-body-secondary mt-2 mb-0"><?= lang($vendorParty ? 'Contracts.ceilingHelpVendor' : 'Contracts.ceilingHelp') ?></p>
            </div>
        </div>
        <?php endif ?>

        <?= view('components/withholding_summary', ['wh' => $wh, 'note' => lang('Contracts.whEstimateNote')], ['saveData' => false]) ?>

        <?php if ($contract['party_type'] === 'CUSTOMER' && ($stages !== [] || $contract['status'] === 'DRAFT')) : ?>
            <?= view('contracts/_stages', ['contract' => $contract, 'stages' => $stages, 'stagePlan' => $stagePlan, 'stageBlocks' => $stageBlocks, 'project' => $project, 'state' => $state]) ?>
        <?php endif ?>
        <?php if ($contract['party_type'] !== 'OTHER' && ($prices !== [] || $contract['status'] === 'DRAFT')) : ?>
            <?= view('contracts/_prices', ['contract' => $contract, 'prices' => $prices]) ?>
        <?php endif ?>

        <?php if ($vendorParty) : ?>
        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold"><?= lang('Contracts.purchaseOrders') ?></div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 table-stack">
                    <thead class="table-light small"><tr><th><?= lang('Purchases.number') ?></th><th><?= lang('App.date') ?></th><th class="text-end"><?= lang('App.total') ?></th><th><?= lang('App.status') ?></th></tr></thead>
                    <tbody>
                        <?php foreach ($purchaseOrders as $po) : ?>
                            <tr>
                                <td><a href="<?= site_url('purchase-orders/' . $po['id']) ?>" class="fw-semibold font-monospace text-reset text-decoration-none"><?= esc(\App\Models\PurchaseOrderModel::displayNumber($po)) ?></a></td>
                                <td class="small text-nowrap"><?= esc(format_date($po['order_date'])) ?></td>
                                <td class="text-end text-nowrap"><?= esc(format_idr($po['grand_total'])) ?></td>
                                <td><?= po_status_badge($po['status']) ?></td>
                            </tr>
                        <?php endforeach ?>
                        <?php if ($purchaseOrders === []) : ?><tr><td colspan="4" class="text-center text-body-secondary small py-3"><?= lang('Contracts.noPurchaseOrders') ?></td></tr><?php endif ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif ?>

        <?php if ($contract['party_type'] === 'CUSTOMER') : ?>
        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold"><?= lang('Contracts.callOffs') ?></div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 table-stack">
                    <thead class="table-light small"><tr><th><?= lang('Proposals.proposal') ?></th><th><?= lang('App.date') ?></th><th class="text-end"><?= lang('App.total') ?></th><th><?= lang('App.status') ?></th></tr></thead>
                    <tbody>
                        <?php $closeIds = array_merge(...array_map(static fn (array $p): array => $p, $close ?: [[]])) ?>
                        <?php foreach ($callOffs as $p) : ?>
                            <tr>
                                <td><a href="<?= site_url('proposals/' . $p['id']) ?>" class="fw-semibold font-monospace text-reset text-decoration-none"><?= esc(\App\Models\ProposalModel::displayNumber($p)) ?></a>
                                    <div class="small"><?= esc(up($p['cpl_proposal_title'])) ?></div>
                                    <?php if (in_array((int) $p['id'], $closeIds, true)) : ?><span class="badge bg-warning-subtle text-warning-emphasis border"><?= lang('Contracts.closeBadge') ?></span><?php endif ?></td>
                                <td class="small text-nowrap"><?= esc(format_date($p['created_at'])) ?></td>
                                <td class="text-end text-nowrap"><?= esc(format_idr($p['grand_total'])) ?></td>
                                <td><?= proposal_status_badge($p['status_code']) ?></td>
                            </tr>
                        <?php endforeach ?>
                        <?php if ($callOffs === []) : ?><tr><td colspan="4" class="text-center text-body-secondary small py-3"><?= lang('Contracts.noCallOffs') ?></td></tr><?php endif ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif ?>

        <?php if ($addenda !== []) : ?>
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold"><?= lang('Contracts.addenda') ?></div>
                <div class="list-group list-group-flush small">
                    <?php foreach ($addenda as $a) : ?>
                        <div class="list-group-item d-flex justify-content-between gap-2">
                            <div><span class="fw-semibold font-monospace"><?= esc($a['addendum_number']) ?></span> · <?= esc(format_date($a['addendum_date'])) ?>
                                <?php if (bccomp((string) $a['old_ceiling'], (string) $a['new_ceiling'], 2) !== 0) : ?><div><?= esc(lang('Contracts.addendumValue', [format_idr($a['old_ceiling'], 0), format_idr($a['new_ceiling'], 0)])) ?></div><?php endif ?>
                                <?php if ($a['old_end_date'] !== $a['new_end_date']) : ?><div><?= esc(lang('Contracts.addendumEnd', [format_date($a['old_end_date']), format_date($a['new_end_date'])])) ?></div><?php endif ?>
                                <?php $changed = json_decode((string) ($a['prices'] ?? ''), true) ?: [] ?>
                                <?php if ($changed !== []) : ?><div><?= esc(lang('Contracts.priceChangesCount', [count($changed)])) ?></div><?php endif ?>
                                <div class="text-body-secondary"><?= nl2br(esc($a['reason'])) ?><?= $a['budget_reference'] ? ' · ' . esc($a['budget_reference']) : '' ?></div></div>
                            <a href="<?= site_url("contracts/{$id}/addendum/{$a['addendum_no']}/pdf") ?>" target="_blank" hx-boost="false" class="btn btn-sm btn-outline-primary align-self-start"><i class="bi bi-file-earmark-pdf"></i></a>
                        </div>
                    <?php endforeach ?>
                </div>
            </div>
        <?php endif ?>

        <?php if ($activityPanel !== null) : ?><?= view('components/activity_panel', ['panel' => $activityPanel]) ?><?php endif ?>
    </div>
</div>

<?php if ($approve && $contract['status'] === 'APPROVED') : ?>
<?= view('components/reason_modal', ['id' => 'activate-modal', 'action' => site_url("contracts/{$id}/activate"), 'title' => lang('Contracts.activateWithoutScan'), 'help' => lang('Contracts.activateWithoutScanHelp'), 'button' => lang('Contracts.activate')]) ?>
<?php endif ?>
<?php if ($approve && in_array($contract['status'], ['ACTIVE', 'EXPIRED'], true)) : ?>
<div class="modal fade" id="addendum-modal" tabindex="-1" aria-labelledby="addendum-title" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-fullscreen-sm-down">
        <form method="post" action="<?= site_url("contracts/{$id}/addendum") ?>" class="modal-content" data-price-addendum>
            <?= csrf_field() ?>
            <div class="modal-header"><h2 class="modal-title fs-5" id="addendum-title"><?= lang('Contracts.addendum') ?></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= esc(lang('App.close'), 'attr') ?>"></button></div>
            <div class="modal-body row g-2">
                <p class="small text-body-secondary col-12 mb-1"><?= lang('Contracts.addendumHelp') ?></p>
                <div class="col-12 col-md-6"><label class="form-label small" for="new_ceiling"><?= lang('Contracts.newCeiling') ?></label>
                    <input type="number" class="form-control" id="new_ceiling" name="new_ceiling" min="0" step="0.01" value="<?= $contract['budget_ceiling'] !== null ? esc(decimal_input($contract['budget_ceiling']), 'attr') : '' ?>">
                    <div class="form-text"><?= lang('Contracts.valueHelp') ?></div></div>
                <div class="col-12 col-md-6"><label class="form-label small" for="new_end_date"><?= lang('Contracts.newEndDate') ?></label>
                    <input type="date" class="form-control" id="new_end_date" name="new_end_date" value="<?= esc($contract['end_date'], 'attr') ?>"></div>
                <?php if ($contract['party_type'] !== 'OTHER') : ?>
                <div class="col-12 mt-2">
                    <div class="small fw-semibold mb-1"><?= lang('Contracts.prices') ?></div>
                    <table class="table table-sm align-middle mb-1">
                        <thead class="small"><tr><th><?= lang('App.description') ?></th><th class="text-end"><?= lang('Contracts.agreedPrice') ?></th><th class="text-end" style="width: 11rem"><?= lang('Contracts.newPrice') ?></th></tr></thead>
                        <tbody data-price-rows>
                            <?php foreach ($prices as $i => $p) : ?>
                                <tr>
                                    <td class="small"><?= esc(\App\Models\ContractPriceModel::title($p)) ?>
                                        <input type="hidden" name="prices[<?= $i ?>][product_id]" value="<?= (int) $p['product_id'] ?>">
                                        <input type="hidden" name="prices[<?= $i ?>][variant_id]" value="<?= (int) $p['variant_id'] ?: '' ?>"></td>
                                    <td class="text-end text-nowrap small"><?= esc(format_price($p['unit_price'])) ?></td>
                                    <td><input type="number" class="form-control form-control-sm text-end" name="prices[<?= $i ?>][unit_price]" min="0" step="any" value="<?= esc(decimal_input($p['unit_price']), 'attr') ?>" aria-label="<?= esc(lang('Contracts.newPrice'), 'attr') ?>"></td>
                                </tr>
                            <?php endforeach ?>
                        </tbody>
                    </table>
                    <p class="small text-body-secondary mb-1"><?= lang('Contracts.priceAddendumHelp') ?></p>
                    <label class="visually-hidden" for="addendum-product"><?= lang('Contracts.addProduct') ?></label>
                    <input type="text" class="form-control form-control-sm" id="addendum-product" autocomplete="off" placeholder="<?= esc(lang('Contracts.addProduct') . ': ' . lang('Contracts.productHint'), 'attr') ?>" data-addendum-search data-next-index="<?= count($prices) ?>" data-products-url="<?= site_url('api/products') ?>">
                </div>
                <?php endif ?>
                <div class="col-12"><label class="form-label small" for="add_budget"><?= lang('Contracts.revisedBudget') ?></label>
                    <input type="text" class="form-control" id="add_budget" name="budget_reference" maxlength="64"></div>
                <div class="col-12"><label class="form-label small" for="add_reason"><?= lang('App.reason') ?> <span class="text-danger">*</span></label>
                    <textarea class="form-control" id="add_reason" name="reason" rows="3" maxlength="2000" required></textarea></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?= lang('App.cancel') ?></button><button type="submit" class="btn btn-primary"><?= lang('App.save') ?></button></div>
        </form>
    </div>
</div>
<div class="modal fade" id="complete-modal" tabindex="-1" aria-labelledby="complete-title" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post" action="<?= site_url("contracts/{$id}/complete") ?>" class="modal-content">
            <?= csrf_field() ?>
            <div class="modal-header"><h2 class="modal-title fs-5" id="complete-title"><?= lang('Contracts.complete') ?></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= esc(lang('App.close'), 'attr') ?>"></button></div>
            <div class="modal-body"><p class="small"><?= lang('Contracts.completeHelp') ?></p>
                <label class="form-label small" for="complete-note"><?= lang('Contracts.notes') ?></label>
                <textarea class="form-control" id="complete-note" name="reason" rows="2" maxlength="2000"></textarea></div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?= lang('App.cancel') ?></button><button type="submit" class="btn btn-success"><?= lang('Contracts.complete') ?></button></div>
        </form>
    </div>
</div>
<?= view('components/reason_modal', ['id' => 'terminate-modal', 'action' => site_url("contracts/{$id}/terminate"), 'title' => lang('Contracts.terminate'), 'help' => lang('Contracts.terminateHelp'), 'button' => lang('Contracts.terminate')]) ?>
<?php endif ?>

<?= $this->endSection() ?>

<?= $this->section('pageScripts') ?>
<script src="<?= asset_url('assets/js/contract-show.js') ?>"></script>
<?= $this->endSection() ?>
