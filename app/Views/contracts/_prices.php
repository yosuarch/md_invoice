<?php
/**
 * Agreed prices (rate card) of a contract: list; add / remove while DRAFT (contracts.manage);
 * change by addendum while ACTIVE / EXPIRED (contracts.approve; the price rows are in the addendum modal of show.php).
 *
 * @var array<string, mixed>       $contract
 * @var list<array<string, mixed>> $prices   ContractPriceModel::forContract().
 */

use App\Models\ContractPriceModel;

$cid    = (int) $contract['id'];
$draft  = $contract['status'] === 'DRAFT' && user_can('contracts.manage');
$active = in_array($contract['status'], ['ACTIVE', 'EXPIRED'], true) && user_can('contracts.approve');
?>
<div class="card shadow-sm mb-3" id="prices" data-products-url="<?= site_url('api/products') ?>">
    <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
        <span><i class="bi bi-tags me-1"></i><?= lang('Contracts.prices') ?></span>
        <?php if ($active) : ?><button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#addendum-modal"><i class="bi bi-pencil-square me-1"></i><?= lang('Contracts.changePrices') ?></button><?php endif ?>
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0 table-stack">
            <thead class="table-light small"><tr><th><?= lang('App.description') ?></th><th><?= lang('App.unit') ?></th><th class="text-end"><?= lang('Contracts.agreedPrice') ?></th><?php if ($draft) : ?><th></th><?php endif ?></tr></thead>
            <tbody>
                <?php foreach ($prices as $p) : ?>
                    <tr>
                        <td><?= esc(ContractPriceModel::title($p)) ?><div class="small text-body-secondary font-monospace"><?= esc($p['sku']) ?></div><?= $p['note'] ? '<div class="small">' . esc($p['note']) . '</div>' : '' ?></td>
                        <td class="small"><?= esc($p['unit_code']) ?></td>
                        <td class="text-end text-nowrap"><?= esc(format_price($p['unit_price'])) ?></td>
                        <?php if ($draft) : ?>
                            <td class="text-end"><?= view('components/delete_button', ['action' => site_url("contracts/{$cid}/prices/{$p['id']}/delete"), 'label' => lang('App.remove'), 'icon' => 'x-lg', 'class' => 'btn btn-link btn-sm text-danger p-0', 'confirm' => lang('Contracts.priceDeleteConfirm')]) ?></td>
                        <?php endif ?>
                    </tr>
                <?php endforeach ?>
                <?php if ($prices === []) : ?><tr><td colspan="4" class="text-center text-body-secondary small py-3"><?= lang('Contracts.noPrices') ?></td></tr><?php endif ?>
            </tbody>
        </table>
    </div>
    <div class="card-body small text-body-secondary border-top"><?= lang('Contracts.pricesHelp') ?></div>
    <?php if ($draft) : ?>
        <form method="post" action="<?= site_url("contracts/{$cid}/prices") ?>" class="card-body border-top row g-2 align-items-end small" data-price-form>
            <?= csrf_field() ?>
            <input type="hidden" name="product_id" data-product-id>
            <input type="hidden" name="variant_id" data-variant-id>
            <div class="col-12 col-md-5"><label class="form-label small mb-1" for="price-product"><?= lang('Contracts.product') ?></label>
                <input type="text" class="form-control form-control-sm" id="price-product" autocomplete="off" placeholder="<?= esc(lang('Contracts.productHint'), 'attr') ?>" data-product-search required></div>
            <div class="col-6 col-md-3"><label class="form-label small mb-1" for="price-value"><?= lang('Contracts.agreedPrice') ?></label>
                <input type="number" class="form-control form-control-sm text-end" id="price-value" name="unit_price" min="0" step="any" required></div>
            <div class="col-6 col-md-2"><label class="form-label small mb-1" for="price-note"><?= lang('Contracts.notes') ?></label>
                <input type="text" class="form-control form-control-sm" id="price-note" name="note" maxlength="255"></div>
            <div class="col-12 col-md-2"><button type="submit" class="btn btn-sm btn-primary w-100"><i class="bi bi-plus-lg me-1"></i><?= lang('App.add') ?></button></div>
        </form>
    <?php endif ?>
</div>

