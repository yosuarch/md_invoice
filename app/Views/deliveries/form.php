<?php
/**
 * Delivery note form. Create: header + quantity per goods line. Edit (open notes): header only, lines are shown read-only.
 *
 * @var array<string, mixed>       $invoice   Invoice with details.
 * @var array<string, mixed>       $note      Stored note (with id) or defaults on create.
 * @var list<array<string, mixed>> $lines     Create: deliverable lines (remaining); edit: the note's lines.
 * @var list<array<string, mixed>> $shipments Shipment rows (id, code, name).
 * @var bool                       $canPurchase Create: vendor splits allowed (purchases.manage).
 * @var array<int, list<array<string, mixed>>> $sources Create: vendor sources per invoice line.
 * @var array<int, string>         $vendors   Create: active vendors.
 */

use App\Models\InvoiceModel;

$isEdit   = isset($note['id']);
$iid      = (int) $invoice['id'];
$number   = InvoiceModel::displayNumber($invoice);
$title    = $isEdit ? lang('Deliveries.editDeliveryNote', [$note['delivery_number']]) : lang('Deliveries.newDeliveryNote');
$action   = $isEdit ? site_url('deliveries/' . $note['id']) : site_url("invoices/{$iid}/deliveries");
$back     = $isEdit ? site_url('deliveries/' . $note['id']) : site_url("invoices/{$iid}");
$old      = old('lines', null, false);
$old      = is_array($old) ? $old : [];
$errors   = form_errors();
$lineErrs = array_filter($errors, static fn ($k) => str_starts_with((string) $k, 'lines'), ARRAY_FILTER_USE_KEY);
$current  = form_value('shipment_id', $note);
$canPurchase ??= false;
$sources     ??= [];
$vendors     ??= [];
?>
<?= $this->extend('layouts/app_layout') ?>

<?= $this->section('title') ?><?= esc($title) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?= view('components/page_header', ['help' => 'deliveries', 
    'title'      => $title,
    'subtitle'   => lang('Payments.invoiceCustomer', [$number, up($invoice['customer_name'])]),
    'breadcrumb' => $isEdit
        ? [[lang('Deliveries.deliveries'), site_url('deliveries')], [$note['delivery_number'], $back], [lang('App.edit'), '']]
        : [[lang('Invoices.invoices'), site_url('invoices')], [$number, $back], [lang('Deliveries.deliveryNote'), '']],
]) ?>

<form action="<?= $action ?>" method="post" novalidate id="delivery-form"<?= $isEdit ? '' : ' data-calc-url="' . site_url("api/calc/delivery/{$iid}") . '"' ?>>
    <?= csrf_field() ?>

    <div class="card shadow-sm mb-3">
        <div class="card-header bg-white fw-semibold"><?= lang('Deliveries.shipment') ?></div>
        <div class="card-body row g-3">
            <div class="col-12 col-md-4">
                <label for="shipment_id" class="form-label"><?= lang('Deliveries.shipmentMethod') ?> <span class="text-danger">*</span></label>
                <select class="form-select<?= invalid('shipment_id') ?>" id="shipment_id" name="shipment_id" required>
                    <option value=""><?= lang('App.select') ?></option>
                    <?php foreach ($shipments as $s) : ?>
                        <option value="<?= (int) $s['id'] ?>" data-code="<?= esc($s['code'], 'attr') ?>"<?= $current === (string) $s['id'] ? ' selected' : '' ?>><?= esc($s['name']) ?></option>
                    <?php endforeach ?>
                </select>
                <?= field_error('shipment_id') ?>
            </div>
            <div class="col-12 col-md-4">
                <label for="ship_date" class="form-label"><?= lang('Deliveries.plannedShipDate') ?> <span class="text-danger">*</span></label>
                <input type="date" class="form-control<?= invalid('ship_date') ?>" id="ship_date" name="ship_date" required value="<?= esc(form_value('ship_date', $note)) ?>">
                <?= field_error('ship_date') ?>
            </div>
            <div class="col-12 col-md-4" data-courier>
                <label for="courier_name" class="form-label"><?= lang('Deliveries.courier') ?> <span class="text-danger" data-courier-required>*</span></label>
                <input type="text" class="form-control text-uppercase<?= invalid('courier_name') ?>" id="courier_name" name="courier_name" maxlength="64" placeholder="<?= esc(lang('Deliveries.courierHint'), 'attr') ?>"
                       value="<?= esc(form_value('courier_name', $note)) ?>">
                <?= field_error('courier_name') ?>
            </div>
            <div class="col-12 col-md-8">
                <label for="shipping_address" class="form-label"><?= lang('Deliveries.shippingAddress') ?> <span class="text-danger">*</span></label>
                <textarea class="form-control text-uppercase<?= invalid('shipping_address') ?>" id="shipping_address" name="shipping_address" rows="2" maxlength="1000" required><?= esc(form_value('shipping_address', $note)) ?></textarea>
                <?= field_error('shipping_address') ?>
                <?= view('components/address_picker', ['target' => 'shipping_address', 'options' => $addressOptions ?? []]) ?>
            </div>
            <div class="col-12 col-md-4" data-courier>
                <label for="tracking_number" class="form-label"><?= lang('Deliveries.trackingNumber') ?></label>
                <input type="text" class="form-control<?= invalid('tracking_number') ?>" id="tracking_number" name="tracking_number" maxlength="64"
                       value="<?= esc(form_value('tracking_number', $note)) ?>">
                <?= field_error('tracking_number') ?>
            </div>
            <div class="col-12">
                <label for="note" class="form-label"><?= lang('App.note') ?></label>
                <input type="text" class="form-control<?= invalid('note') ?>" id="note" name="note" maxlength="2000" placeholder="<?= esc(lang('Deliveries.noteHint'), 'attr') ?>"
                       value="<?= esc(form_value('note', $note)) ?>">
                <?= field_error('note') ?>
            </div>
        </div>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-header bg-white fw-semibold"><?= $isEdit ? lang('Deliveries.goodsFixed') : lang('Deliveries.goodsToShip') ?></div>
        <?php if ($lineErrs !== []) : ?>
            <div class="alert alert-danger small rounded-0 mb-0 py-2">
                <?php foreach ($lineErrs as $message) : ?><div><?= esc($message) ?></div><?php endforeach ?>
            </div>
        <?php endif ?>
        <div class="table-responsive">
            <table class="table align-middle mb-0 table-lines">
                <thead class="table-light small">
                    <tr>
                        <th class="ps-3"><?= lang('App.description') ?></th>
                        <th class="text-end"><?= lang('Invoices.invoiced') ?></th>
                        <?php if (! $isEdit) : ?>
                            <th class="text-end"><?= lang('Deliveries.alreadyShipped') ?></th>
                            <th class="pe-3 split-col"><?= lang('Deliveries.shipNow') ?><?php if ($canPurchase) : ?> · <?= lang('Deliveries.source') ?><?php endif ?></th>
                        <?php else : ?>
                            <th class="text-end pe-3"><?= lang('Deliveries.shippedWithNote') ?></th>
                        <?php endif ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($lines as $line) : ?>
                        <?php if ($isEdit) : ?>
                            <tr>
                                <td class="ps-3 line-title"><?= esc(up($line['item_title'])) ?><div class="small text-body-secondary"><?= esc($line['pl_sku'] ?? '') ?></div></td>
                                <td class="text-end small"><?= esc(format_qty($line['invoiced_quantity'])) ?> <?= esc($line['unit_code']) ?></td>
                                <td class="text-end pe-3"><?= esc(format_qty($line['quantity'])) ?> <?= esc($line['unit_code']) ?></td>
                            </tr>
                        <?php else : ?>
                            <?php
                            $lid  = (int) $line['id'];
                            $done = bccomp((string) $line['remaining'], '0', 3) <= 0;
                            $max  = rtrim(rtrim((string) $line['remaining'], '0'), '.');
                            $src  = $sources[$lid] ?? [];
                            $rows = isset($old[$lid]['splits']) && is_array($old[$lid]['splits']) ? array_values($old[$lid]['splits'])
                                : [['quantity' => $done ? '' : $max, 'source' => $canPurchase && $src !== [] ? (string) $src[0]['vendor_id'] : 'stock', 'ship' => 'CUSTOMER']];
                            $part = ['lid' => $lid, 'unit' => (string) $line['unit_code'], 'canPurchase' => $canPurchase, 'sources' => $src, 'vendors' => $vendors];
                            ?>
                            <tr class="<?= isset($errors['lines.' . $lid]) ? 'table-danger' : '' ?>">
                                <td class="ps-3"><?= esc(up($line['item_title'])) ?><div class="small text-body-secondary"><?= esc($line['pl_sku'] ?? '') ?></div></td>
                                <td class="text-end small text-nowrap"><?= esc(format_qty($line['quantity'])) ?> <?= esc($line['unit_code']) ?></td>
                                <td class="text-end small text-nowrap"><?= (float) $line['shipped'] > 0 ? esc(format_qty($line['shipped'])) . ' ' . esc($line['unit_code']) : '<span class="text-body-secondary">-</span>' ?></td>
                                <td class="pe-3">
                                    <?php if ($done) : ?>
                                        <div class="text-end small text-success"><i class="bi bi-check2 me-1"></i><?= lang('Deliveries.allShipped') ?></div>
                                    <?php else : ?>
                                        <div data-splits data-line="<?= $lid ?>">
                                            <div data-split-rows>
                                                <?php foreach ($rows as $n => $row) : ?><?= view('deliveries/_split_row', $part + ['n' => $n, 'split' => is_array($row) ? $row : []], ['saveData' => false]) ?><?php endforeach ?>
                                            </div>
                                            <?php if ($canPurchase) : ?>
                                                <template data-split-template><?= view('deliveries/_split_row', $part + ['n' => '__N__', 'split' => ['quantity' => '', 'source' => 'stock', 'ship' => 'CUSTOMER']], ['saveData' => false]) ?></template>
                                            <?php endif ?>
                                            <div class="d-flex flex-wrap justify-content-between gap-2 small">
                                                <?php if ($canPurchase) : ?><button type="button" class="btn btn-link btn-sm p-0" data-split-add><i class="bi bi-plus-lg me-1"></i><?= lang('Deliveries.addSplit') ?></button><?php endif ?>
                                                <span class="text-body-secondary ms-auto" data-split-total data-max-label="<?= esc(lang('Deliveries.max', [format_qty($line['remaining'])]), 'attr') ?>"><?= esc(lang('Deliveries.max', [format_qty($line['remaining'])])) ?></span>
                                            </div>
                                        </div>
                                    <?php endif ?>
                                </td>
                            </tr>
                        <?php endif ?>
                    <?php endforeach ?>
                    <?php if ($lines === []) : ?>
                        <tr><td colspan="4" class="text-center text-body-secondary py-3 small"><?= lang('Deliveries.noGoodsLines') ?></td></tr>
                    <?php endif ?>
                </tbody>
            </table>
        </div>
        <?php if (! $isEdit) : ?>
            <div class="card-footer bg-white small text-body-secondary"><?= lang('Deliveries.goodsFooter') ?><?php if ($canPurchase) : ?> <?= lang('Deliveries.splitFooter') ?><?php endif ?></div>
        <?php endif ?>
    </div>

    <div class="d-flex gap-2 mb-4">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i><?= $isEdit ? lang('App.save') : lang('Deliveries.create') ?></button>
        <a href="<?= $back ?>" class="btn btn-outline-secondary"><?= lang('App.cancel') ?></a>
    </div>
</form>

<?= $this->endSection() ?>

<?= $this->section('pageScripts') ?>
<script src="<?= asset_url('assets/js/delivery-form.js') ?>"></script>
<?= $this->endSection() ?>
