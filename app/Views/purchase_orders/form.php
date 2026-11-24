<?php
/**
 * Draft purchase order form: header and lines (product, quantity, cost excl. tax, tax for PKP vendors).
 *
 * @var array<string, mixed>       $po      PO (empty on create).
 * @var list<array<string, mixed>> $items   Lines for the editor.
 * @var array<int, string>         $vendors Active vendors.
 * @var array<string, string>      $taxes   Tax codes valid today => rate.
 * @var list<array<string, mixed>> $contracts Vendor contracts (id, vendor_id, label, prices).
 */
$contractId = (string) (old('contract_id') ?? $po['contract_id'] ?? '');
$isEdit = ! empty($po['id']);
$title  = $isEdit ? lang('Purchases.editTitle', [\App\Models\PurchaseOrderModel::displayNumber($po)]) : lang('Purchases.new');
$action = $isEdit ? site_url('purchase-orders/' . $po['id']) : site_url('purchase-orders');
$shipTo = (string) (old('ship_to') ?? $po['ship_to'] ?? 'STORE');
$errors = session('errors') ?? [];
?>
<?= $this->extend('layouts/app_layout') ?>

<?= $this->section('title') ?><?= esc($title) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?= view('components/page_header', ['help' => 'purchasing', 
    'title'      => $title,
    'breadcrumb' => [[lang('Purchases.title'), site_url('purchase-orders')], [$isEdit ? \App\Models\PurchaseOrderModel::displayNumber($po) : lang('App.add'), '']],
]) ?>

<?php $lineErrors = array_filter($errors, static fn ($k): bool => str_starts_with((string) $k, 'items.'), ARRAY_FILTER_USE_KEY) ?>
<?php if ($lineErrors !== []) : ?>
    <div class="alert alert-danger"><ul class="mb-0"><?php foreach ($lineErrors as $e) : ?><li><?= esc($e) ?></li><?php endforeach ?></ul></div>
<?php endif ?>

<form action="<?= $action ?>" method="post" id="po-form" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="proposal_id" value="<?= esc((string) (old('proposal_id') ?? $po['proposal_id'] ?? '')) ?>">
    <div class="card shadow-sm mb-3">
        <div class="card-body row g-3">
            <div class="col-12 col-md-6">
                <label for="vendor_id" class="form-label"><?= lang('Purchases.vendor') ?> <span class="text-danger">*</span></label>
                <select class="form-select<?= invalid('vendor_id') ?>" id="vendor_id" name="vendor_id" required>
                    <option value=""><?= lang('App.select') ?></option>
                    <?php foreach ($vendors as $id => $name) : ?>
                        <option value="<?= $id ?>"<?= form_value('vendor_id', $po) === (string) $id ? ' selected' : '' ?>><?= esc($name) ?></option>
                    <?php endforeach ?>
                </select>
                <?= field_error('vendor_id') ?>
            </div>
            <div class="col-12 col-md-6"<?= $contracts === [] ? ' hidden' : '' ?>>
                <label for="contract_id" class="form-label"><?= lang('Contracts.partOfContract') ?></label>
                <select class="form-select<?= invalid('contract_id') ?>" id="contract_id" name="contract_id" data-auto="<?= $isEdit ? '0' : '1' ?>">
                    <option value=""><?= lang('Contracts.noContract') ?></option>
                    <?php foreach ($contracts as $c) : ?>
                        <option value="<?= $c['id'] ?>" data-vendor="<?= $c['vendor_id'] ?>"<?= $contractId === (string) $c['id'] ? ' selected' : '' ?>><?= esc($c['label']) ?></option>
                    <?php endforeach ?>
                </select>
                <?= field_error('contract_id') ?>
                <div class="form-text"><?= lang('Contracts.poContractHelp') ?></div>
            </div>
            <div class="col-12 col-md-3">
                <label for="expected_date" class="form-label"><?= lang('Purchases.expected') ?></label>
                <input type="date" class="form-control<?= invalid('expected_date') ?>" id="expected_date" name="expected_date" value="<?= esc(form_value('expected_date', $po)) ?>">
                <?= field_error('expected_date') ?>
            </div>
            <div class="col-12 col-md-3">
                <label for="vendor_reference" class="form-label"><?= lang('Purchases.vendorReference') ?></label>
                <input type="text" class="form-control" id="vendor_reference" name="vendor_reference" maxlength="64" value="<?= esc(form_value('vendor_reference', $po)) ?>">
            </div>
            <div class="col-12 col-md-6">
                <span class="form-label d-block"><?= lang('Purchases.shipTo') ?></span>
                <?php foreach (['STORE', 'CUSTOMER'] as $opt) : ?>
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="radio" name="ship_to" id="ship_<?= $opt ?>" value="<?= $opt ?>"<?= $shipTo === $opt ? ' checked' : '' ?>>
                        <label class="form-check-label" for="ship_<?= $opt ?>"><?= esc(code_label('shipTo', $opt)) ?></label>
                    </div>
                <?php endforeach ?>
                <textarea class="form-control mt-2" id="ship_address" name="ship_address" rows="2" maxlength="1000" placeholder="<?= esc(lang('Purchases.shipAddressHint'), 'attr') ?>" aria-label="<?= esc(lang('Purchases.shipAddressHint'), 'attr') ?>"><?= esc(form_value('ship_address', $po)) ?></textarea>
                <?= view('components/address_picker', ['target' => 'ship_address', 'options' => $addressOptions ?? []]) ?>
            </div>
            <div class="col-12 col-md-6">
                <label for="notes" class="form-label"><?= lang('Purchases.notes') ?></label>
                <textarea class="form-control" id="notes" name="notes" rows="2" maxlength="5000"><?= esc(form_value('notes', $po)) ?></textarea>
                <label for="vendor_tax_invoice_number" class="form-label mt-2"><?= lang('Purchases.vendorTaxInvoice') ?></label>
                <input type="text" class="form-control" id="vendor_tax_invoice_number" name="vendor_tax_invoice_number" maxlength="64" value="<?= esc(form_value('vendor_tax_invoice_number', $po)) ?>">
            </div>
        </div>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-header bg-white fw-semibold d-flex flex-wrap gap-2 justify-content-between align-items-center">
            <span><?= lang('Purchases.lines') ?></span>
            <div class="position-relative" style="min-width: 260px">
                <input type="search" class="form-control form-control-sm" id="po-product" placeholder="<?= esc(lang('Purchases.addProduct'), 'attr') ?>" aria-label="<?= esc(lang('Purchases.addProduct'), 'attr') ?>" autocomplete="off" data-url="<?= site_url('api/products') ?>">
            </div>
        </div>
        <div class="table-responsive">
            <table class="table align-middle mb-0 item-table" id="po-lines">
                <thead class="table-light small">
                    <tr><th><?= lang('App.description') ?></th><th style="width: 8rem" class="text-end"><?= lang('App.quantity') ?></th><th style="width: 10rem" class="text-end"><?= lang('Purchases.unitCost') ?></th><th style="width: 9rem"><?= lang('App.tax') ?></th><th style="width: 3rem"></th></tr>
                </thead>
                <tbody></tbody>
                <tbody data-empty-row><tr><td colspan="5" class="text-center text-body-secondary small py-3"><?= lang('Purchases.noLinesYet') ?></td></tr></tbody>
            </table>
        </div>
        <div class="card-footer bg-white small text-body-secondary"><?= lang('Purchases.costHelp') ?></div>
    </div>

    <div class="d-flex flex-wrap gap-2 mb-3 form-actions">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i><?= lang('App.save') ?></button>
        <a href="<?= $isEdit ? site_url('purchase-orders/' . $po['id']) : site_url('purchase-orders') ?>" class="btn btn-outline-secondary"><?= lang('App.cancel') ?></a>
    </div>
</form>

<template id="po-row-template">
    <tr data-row>
        <td data-label="<?= esc(lang('App.description'), 'attr') ?>">
            <input type="hidden" data-name="id"><input type="hidden" data-name="product_id"><input type="hidden" data-name="variant_id"><input type="hidden" data-name="proposal_item_id">
            <input type="text" class="form-control form-control-sm text-uppercase" data-name="item_title" maxlength="200" aria-label="<?= esc(lang('App.title'), 'attr') ?>">
            <textarea class="form-control form-control-sm mt-1" data-name="item_description" rows="1" maxlength="2000" placeholder="<?= esc(lang('Js.lineDescription'), 'attr') ?>" aria-label="<?= esc(lang('Js.lineDescription'), 'attr') ?>"></textarea>
            <div class="small text-body-secondary mt-1" data-meta></div>
        </td>
        <td data-label="<?= esc(lang('App.quantity'), 'attr') ?>"><input type="number" class="form-control form-control-sm text-end" data-name="quantity" min="0" step="any" aria-label="<?= esc(lang('App.quantity'), 'attr') ?>"></td>
        <td data-label="<?= esc(lang('Purchases.unitCost'), 'attr') ?>"><input type="number" class="form-control form-control-sm text-end" data-name="unit_price" min="0" step="any" aria-label="<?= esc(lang('Purchases.unitCost'), 'attr') ?>"></td>
        <td data-label="<?= esc(lang('App.tax'), 'attr') ?>">
            <select class="form-select form-select-sm" data-name="tax_code" aria-label="<?= esc(lang('App.tax'), 'attr') ?>">
                <option value=""><?= esc(lang('Js.noTaxShort')) ?></option>
                <?php foreach ($taxes as $code => $rate) : ?><option value="<?= esc($code, 'attr') ?>"><?= esc($code . ' ' . rtrim(rtrim($rate, '0'), '.') . '%') ?></option><?php endforeach ?>
            </select>
        </td>
        <td class="text-end"><button type="button" class="btn btn-link btn-sm text-danger p-1" data-remove-row aria-label="<?= esc(lang('App.remove'), 'attr') ?>"><i class="bi bi-x-lg"></i></button></td>
    </tr>
</template>
<script type="application/json" id="po-contracts"><?= json_encode(array_column($contracts, 'prices', 'id'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_FORCE_OBJECT) ?></script>
<script type="application/json" id="po-items"><?= json_encode($items, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>

<?= $this->endSection() ?>

<?= $this->section('pageScripts') ?>
<script>
(() => {
    const table = document.getElementById('po-lines');
    const template = document.getElementById('po-row-template');
    const search = document.getElementById('po-product');
    if (!table || !template || table.dataset.ready) {
        return;
    }
    table.dataset.ready = '1';
    const body = table.tBodies[0];
    const empty = table.querySelector('[data-empty-row]');
    let counter = 0;

    function addRow(data) {
        const tr = template.content.firstElementChild.cloneNode(true);
        const index = counter++;
        tr.querySelectorAll('[data-name]').forEach((input) => {
            input.name = `items[${index}][${input.dataset.name}]`;
            input.value = data[input.dataset.name] ?? '';
        });
        tr.querySelector('[data-meta]').textContent = [data.sku, data.unit_code].filter(Boolean).join(' · ');
        body.appendChild(tr);
        empty.hidden = true;
        return tr;
    }

    JSON.parse(document.getElementById('po-items').textContent || '[]').forEach(addRow);

    // Vendor contract: only the chosen vendor's contracts; a new PO takes the vendor's single contract automatically.
    const vendor = document.getElementById('vendor_id');
    const contract = document.getElementById('contract_id');
    const prices = JSON.parse(document.getElementById('po-contracts').textContent || '{}');
    function filterContracts(auto) {
        const options = [...contract.options].filter((o) => o.value !== '');
        options.forEach((o) => { o.hidden = o.dataset.vendor !== vendor.value; });
        const visible = options.filter((o) => !o.hidden);
        if (contract.selectedOptions[0]?.hidden) {
            contract.value = '';
        }
        if (auto && visible.length === 1 && contract.value === '') {
            contract.value = visible[0].value;
        }
        contract.closest('[class*="col-"]').hidden = visible.length === 0;
    }
    filterContracts(contract.dataset.auto === '1');
    vendor.addEventListener('change', () => filterContracts(true));
    function agreedPrice(p) {
        const map = prices[contract.value] || {};
        return map[`${p.id}:${p.variant_id || 0}`] ?? map[`${p.id}:0`] ?? '';
    }
    empty.hidden = body.rows.length > 0;

    table.addEventListener('click', (event) => {
        const button = event.target.closest('[data-remove-row]');
        if (button) {
            button.closest('tr').remove();
            empty.hidden = body.rows.length > 0;
        }
    });

    App.typeahead(search, {
        url: search.dataset.url,
        label: (p) => `${p.sku} · ${p.title.toUpperCase()}`,
        detail: (p) => p.unit_code,
        image: (p) => p.image_url,
        onSelect: (p) => {
            const tr = addRow({ product_id: p.id, variant_id: p.variant_id ?? '', item_title: p.title.toUpperCase(), item_description: p.description ?? '', sku: p.sku, unit_code: p.unit_code, quantity: '1', unit_price: agreedPrice(p) });
            tr.querySelector('[data-name="unit_price"]').focus();
            search.value = '';
        },
    });
})();
</script>
<?= $this->endSection() ?>
