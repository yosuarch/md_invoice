<?php
/**
 * Row template for the editable item table (assets/js/document-items.js). Inputs carry data-name="field";
 * rows are posted as items[n][field]. Unit and type are display-only (copied from the product); the tax rate
 * defaults from the product and can be changed per line (Dolibarr style); the price can be typed excl. or incl. tax
 * (price_base). The description (special request / custom text) is copied from the product and editable per line.
 *
 * Amounts, hints and warnings are filled from the server (api/calc/lines); tax_rate / dpp_num / dpp_den / tax_formula hold the
 * values the line was copied with (kept while orig_tax_code is still chosen).
 *
 * @var array<string, array{rate: string, num: int|null, den: int|null, label: string}>|null $taxes Tax codes valid today (App\Services\LineTax::choices()); empty = not PKP.
 */
$taxes ??= \App\Services\LineTax::choices();
?>
<template id="item-row-template">
    <tr data-item-row>
        <td class="text-body-secondary small item-line-no" data-line-no></td>
        <td class="item-main">
            <input type="hidden" data-name="id">
            <input type="hidden" data-name="product_id">
            <input type="hidden" data-name="variant_id">
            <input type="hidden" data-name="sku">
            <input type="hidden" data-name="unit_code">
            <input type="hidden" data-name="item_type">
            <input type="hidden" data-name="tax_rate">
            <input type="hidden" data-name="dpp_num">
            <input type="hidden" data-name="dpp_den">
            <input type="hidden" data-name="tax_formula">
            <input type="hidden" data-name="orig_tax_code">
            <input type="text" class="form-control form-control-sm text-uppercase" data-name="item_title" maxlength="200" required aria-label="<?= esc(lang('App.title'), 'attr') ?>">
            <textarea class="form-control form-control-sm item-description mt-1" data-name="item_description" rows="1" maxlength="2000"
                      placeholder="<?= esc(lang('Js.lineDescription'), 'attr') ?>" aria-label="<?= esc(lang('Js.lineDescription'), 'attr') ?>"></textarea>
            <div class="small text-body-secondary mt-1" data-meta></div>
        </td>
        <td data-label="<?= esc(lang('App.quantity'), 'attr') ?>"><input type="number" class="form-control form-control-sm text-end" data-name="quantity" min="0" step="any" required aria-label="<?= esc(lang('App.quantity'), 'attr') ?>"></td>
        <td class="small" data-unit data-label="<?= esc(lang('App.unit'), 'attr') ?>"></td>
        <td data-label="<?= esc(lang('App.unitPrice'), 'attr') ?>">
            <input type="number" class="form-control form-control-sm text-end" data-name="unit_price" min="0" step="any" required aria-label="<?= esc(lang('App.unitPrice'), 'attr') ?>">
            <select class="form-select form-select-sm mt-1 price-base" data-name="price_base" <?= tip('priceBase') ?> aria-label="<?= esc(lang('Js.priceBase'), 'attr') ?>"<?= $taxes === [] ? ' hidden' : '' ?>>
                <option value="EXCL"><?= esc(lang('Js.exclTax')) ?></option>
                <option value="INCL"><?= esc(lang('Js.inclTax')) ?></option>
            </select>
            <div class="small text-body-secondary text-end mt-1" data-price-hint></div>
            <div class="small text-danger text-end" data-min-warning hidden></div>
        </td>
        <td data-label="<?= esc(lang('App.discount'), 'attr') ?>"><input type="number" class="form-control form-control-sm text-end" data-name="discount_amount" min="0" step="any" aria-label="<?= esc(lang('App.discount'), 'attr') ?>"></td>
        <td data-label="<?= esc(lang('App.tax'), 'attr') ?>">
            <select class="form-select form-select-sm line-tax" data-name="tax_code" aria-label="<?= esc(lang('App.tax'), 'attr') ?>"<?= $taxes === [] ? ' disabled' : '' ?>>
                <option value=""><?= esc(lang('Js.noTaxShort')) ?></option>
                <?php foreach ($taxes as $code => $tax) : ?>
                    <option value="<?= esc($code, 'attr') ?>"><?= esc($tax['label']) ?></option>
                <?php endforeach ?>
            </select>
        </td>
        <td class="text-end text-nowrap" data-line-total data-label="<?= esc(lang('App.lineTotal'), 'attr') ?>"></td>
        <td class="text-end item-remove"><button type="button" class="btn btn-link btn-sm text-danger p-1" data-remove-row title="<?= esc(lang('App.remove'), 'attr') ?>" aria-label="<?= esc(lang('App.remove'), 'attr') ?>"><i class="bi bi-x-lg"></i></button></td>
    </tr>
</template>
