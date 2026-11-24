<?php
/**
 * Purchasing of an order (internal): purchase orders for the proposal and the margin (costs.view).
 *
 * @var array<string, mixed>            $proposal
 * @var list<array<string, mixed>>|null $orders   POs of the proposal (purchases.view), null = hidden.
 * @var array<string, mixed>|null       $margin   App\Services\Margin::compute() (costs.view), null = hidden.
 */
if ($orders === null && $margin === null) {
    return;
}

$pid      = (int) $proposal['id'];
$approved = $proposal['status_code'] === \App\Services\ProposalWorkflow::STORE_APPROVE;
?>
<div class="card shadow-sm mb-3" id="purchasing">
    <div class="card-header bg-white fw-semibold d-flex flex-wrap gap-2 justify-content-between align-items-center">
        <span><i class="bi bi-cart-check me-1"></i><?= lang('Purchases.cardTitle') ?> <span class="badge bg-secondary-subtle text-secondary-emphasis border fw-normal"><?= lang('Purchases.internal') ?></span></span>
        <?php if ($approved && user_can('purchases.manage')) : ?>
            <a href="<?= site_url("proposals/{$pid}/purchase") ?>" class="btn btn-sm btn-primary"><i class="bi bi-cart-plus me-1"></i><?= lang('Purchases.orderFromVendors') ?></a>
        <?php endif ?>
    </div>
    <?php if ($margin !== null && $margin['lines'] !== []) : ?>
        <div class="card-body pb-2">
            <div class="row g-2 text-center small">
                <div class="col-4"><div class="text-body-secondary"><?= lang('Purchases.saleExclTax') ?></div><div class="fw-semibold"><?= esc(format_idr($margin['sale_total'])) ?></div></div>
                <div class="col-4"><div class="text-body-secondary"><?= lang('Purchases.cost') ?><?= $margin['estimated'] ? ' *' : '' ?></div><div class="fw-semibold"><?= esc(format_idr($margin['cost_total'])) ?></div></div>
                <div class="col-4"><div class="text-body-secondary"><?= lang('Purchases.margin') ?></div>
                    <div class="fw-semibold<?= $margin['loss'] ? ' text-danger' : ' text-success' ?>"><?= esc(format_idr($margin['margin'])) ?><?= $margin['percent'] !== null ? ' (' . esc(str_replace('.', ',', $margin['percent'])) . '%)' : '' ?></div></div>
            </div>
            <?php if ($margin['loss']) : ?><div class="alert alert-danger small py-2 mt-2 mb-0"><i class="bi bi-exclamation-triangle me-1"></i><?= lang('Purchases.lossWarning') ?></div><?php endif ?>
            <?php if ($margin['estimated']) : ?><div class="small text-body-secondary mt-2">* <?= lang('Purchases.estimatedNote') ?></div><?php endif ?>
            <?php if ($margin['unknown'] > 0) : ?><div class="small text-warning-emphasis mt-1"><?= esc(lang('Purchases.unknownCost', [$margin['unknown']])) ?></div><?php endif ?>
        </div>
    <?php endif ?>
    <?php if ($orders !== null) : ?>
        <?= view('purchase_orders/_table', ['orders' => $orders]) ?>
    <?php endif ?>
</div>
