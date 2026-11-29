<?php
/**
 * @var array<string, mixed>       $po
 * @var list<array<string, mixed>> $items    Lines with received_qty.
 * @var list<array<string, mixed>> $receipts GoodsReceiptModel::forOrder().
 * @var string|null                $whatsapp wa.me link with the PO message (vendor on WhatsApp, PO sent).
 */
$id      = (int) $po['id'];
$number  = \App\Models\PurchaseOrderModel::displayNumber($po);
$canCost = user_can('costs.view');
$manage  = user_can('purchases.manage');
$open    = in_array($po['status'], ['SENT', 'PARTIALLY_RECEIVED'], true);
$actions = '<a href="' . site_url("purchase-orders/{$id}/pdf") . '" target="_blank" hx-boost="false" class="btn btn-outline-primary"><i class="bi bi-file-earmark-pdf me-1"></i>PDF</a>';

if ($manage && $po['status'] === 'DRAFT') {
    $actions .= ' <a href="' . site_url("purchase-orders/{$id}/edit") . '" class="btn btn-outline-primary"><i class="bi bi-pencil me-1"></i>' . esc(lang('App.edit')) . '</a>'
        . ' <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#send-modal" ' . tip('poSend') . '><i class="bi bi-send me-1"></i>' . esc(lang('Purchases.send')) . '</button>';
}

if ($whatsapp !== null) {
    $actions .= ' <a href="' . esc($whatsapp, 'attr') . '" target="_blank" rel="noopener" hx-boost="false" class="btn btn-success"><i class="bi bi-whatsapp me-1"></i>' . esc(lang('Purchases.sendWhatsapp')) . '</a>';
}

if ($manage && $open) {
    $actions .= ' <button type="button" class="btn btn-outline-success" data-bs-toggle="modal" data-bs-target="#confirm-modal"><i class="bi bi-check2-circle me-1"></i>' . esc(lang($po['confirmed_at'] ? 'Purchases.confirmChange' : 'Purchases.confirm')) . '</button>';
}

$due  = \App\Services\PurchaseOrderService::dueDate($po);
$late = $open && $due !== null && $due < date('Y-m-d');

if (user_can('purchases.receive') && $open) {
    $actions .= ' <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#receive-modal" ' . tip('poReceive') . '><i class="bi bi-box-arrow-in-down me-1"></i>' . esc(lang('Purchases.receive')) . '</button>';
}
?>
<?= $this->extend('layouts/app_layout') ?>

<?= $this->section('title') ?><?= esc($number) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?= view('components/page_header', [
    'title'      => $number,
    'subtitle'   => up($po['vd_name']),
    'breadcrumb' => [[lang('Purchases.title'), site_url('purchase-orders')], [$number, '']],
    'actions'    => $actions . ' ' . view('components/deletion_request', ['type' => 'purchase_order', 'record' => $po]),
]) ?>

<?php if ($po['status'] === 'CANCELLED') : ?>
    <div class="alert alert-dark"><?= esc(lang('Purchases.cancelledInfo', [format_date($po['cancelled_at'], true)])) ?><?= $po['cancel_reason'] ? ': ' . esc($po['cancel_reason']) : '' ?></div>
<?php endif ?>

<div class="row g-3">
    <div class="col-12 col-xl-4">
        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold d-flex justify-content-between"><span><?= lang('App.details') ?></span><?= po_status_badge($po['status']) ?></div>
            <div class="card-body">
                <dl class="row mb-0 small">
                    <dt class="col-5 text-body-secondary fw-normal"><?= lang('Purchases.vendor') ?></dt>
                    <dd class="col-7"><a href="<?= site_url('vendors/' . $po['vendor_id']) ?>"><?= esc(up($po['vd_name'])) ?></a><?= $po['vendor_is_pkp'] ? ' <span class="badge bg-info-subtle text-info-emphasis border">PKP</span>' : '' ?></dd>
                    <?php if (! empty($contract)) : ?>
                        <dt class="col-5 text-body-secondary fw-normal"><?= lang('Contracts.contract') ?></dt>
                        <dd class="col-7"><a href="<?= site_url('contracts/' . $contract['id']) ?>" class="font-monospace"><?= esc(\App\Models\ContractModel::displayNumber($contract)) ?></a> <?= contract_status_badge(\App\Models\ContractModel::displayStatus($contract)) ?></dd>
                    <?php elseif (in_array($po['status'], ['SENT', 'PARTIALLY_RECEIVED', 'RECEIVED'], true) && user_can('contracts.manage')) : ?>
                        <dt class="col-5 text-body-secondary fw-normal"><?= lang('Contracts.contract') ?></dt>
                        <dd class="col-7"><form method="post" action="<?= site_url('contracts/from-po/' . $po['id']) ?>" data-confirm="<?= esc(lang('Contracts.fromPoConfirm'), 'attr') ?>">
                            <?= csrf_field() ?><input type="hidden" name="with_prices" value="1">
                            <button type="submit" class="btn btn-sm btn-outline-primary" <?= tip('contractFromOrder') ?>><i class="bi bi-file-earmark-ruled me-1"></i><?= lang('Contracts.createFromPo') ?></button></form></dd>
                    <?php endif ?>
                    <dt class="col-5 text-body-secondary fw-normal"><?= lang('Purchases.forOrder') ?></dt>
                    <dd class="col-7"><?= $po['proposal_id'] ? '<a href="' . site_url('proposals/' . $po['proposal_id']) . '">' . esc($po['proposal_number']) . '</a><div class="text-body-secondary">' . esc(up((string) $po['customer_name'])) . '</div>' : esc(lang('Purchases.forStock')) ?></dd>
                    <?php if (! empty($po['delivery_note_id'])) : ?>
                        <dt class="col-5 text-body-secondary fw-normal"><?= lang('Purchases.forDelivery') ?></dt>
                        <dd class="col-7"><a href="<?= site_url('deliveries/' . $po['delivery_note_id']) ?>"><?= esc((string) $po['delivery_number']) ?></a></dd>
                    <?php endif ?>
                    <dt class="col-5 text-body-secondary fw-normal"><?= lang('App.date') ?></dt><dd class="col-7"><?= esc(format_date($po['order_date'])) ?></dd>
                    <dt class="col-5 text-body-secondary fw-normal"><?= lang('Purchases.expected') ?></dt><dd class="col-7"><?= esc(format_date($po['expected_date']) ?: '-') ?></dd>
                    <?php if ($po['status'] !== 'DRAFT') : ?>
                        <dt class="col-5 text-body-secondary fw-normal"><?= lang('Purchases.vendorConfirmation') ?></dt>
                        <dd class="col-7">
                            <?php if ($po['confirmed_at']) : ?>
                                <i class="bi bi-check2-circle text-success me-1"></i><?= esc(lang('Purchases.confirmedOn', [format_date($po['confirmed_at'], true)])) ?>
                                <?= $po['confirmed_by_name'] ? '<div class="text-body-secondary">' . esc(lang('Purchases.confirmedByName', [up($po['confirmed_by_name'])])) . '</div>' : '' ?>
                                <div><?= esc(lang('Purchases.promised', [format_date($po['confirmed_date'])])) ?></div>
                            <?php elseif ($po['status'] !== 'CANCELLED') : ?>
                                <span class="badge bg-warning-subtle text-warning-emphasis border"><?= lang('Purchases.awaitingBadge') ?></span>
                            <?php else : ?>-<?php endif ?>
                            <?php if ($late) : ?><div><span class="badge bg-danger"><?= lang('Purchases.lateBadge') ?></span></div><?php endif ?>
                        </dd>
                    <?php endif ?>
                    <dt class="col-5 text-body-secondary fw-normal"><?= lang('Purchases.shipTo') ?></dt>
                    <dd class="col-7"><?= esc(code_label('shipTo', $po['ship_to'])) ?><?= $po['ship_address'] ? '<div class="text-body-secondary">' . nl2br(esc($po['ship_address'])) . '</div>' : '' ?></dd>
                    <?php if ($po['vendor_reference']) : ?><dt class="col-5 text-body-secondary fw-normal"><?= lang('Purchases.vendorReference') ?></dt><dd class="col-7"><?= esc($po['vendor_reference']) ?></dd><?php endif ?>
                    <?php if ($po['vendor_tax_invoice_number']) : ?><dt class="col-5 text-body-secondary fw-normal"><?= lang('Purchases.vendorTaxInvoice') ?></dt><dd class="col-7"><?= esc($po['vendor_tax_invoice_number']) ?></dd><?php endif ?>
                    <?php if ($po['notes']) : ?><dt class="col-5 text-body-secondary fw-normal"><?= lang('Purchases.notes') ?></dt><dd class="col-7"><?= nl2br(esc($po['notes'])) ?></dd><?php endif ?>
                </dl>
            </div>
        </div>
        <?php if ($manage && $po['status'] === 'SENT') : ?>
            <button type="button" class="btn btn-outline-danger mb-3" data-bs-toggle="modal" data-bs-target="#cancel-po"><i class="bi bi-x-circle me-1"></i><?= lang('Purchases.cancel') ?></button>
            <?= view('components/reason_modal', [
                'id'      => 'cancel-po',
                'action'  => site_url("purchase-orders/{$id}/cancel"),
                'title'   => lang('Purchases.cancel'),
                'help'    => lang('Purchases.cancelHelp'),
                'button'  => lang('Purchases.cancel'),
            ]) ?>
        <?php endif ?>
        <?php if ($manage && $po['status'] === 'DRAFT') : ?>
            <?= view('components/delete_button', ['action' => site_url("purchase-orders/{$id}/delete"), 'label' => lang('Purchases.deleteDraft'), 'icon' => 'trash', 'confirm' => lang('Purchases.deleteConfirm')]) ?>
        <?php endif ?>
    </div>
    <div class="col-12 col-xl-8">
        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold"><?= lang('Purchases.lines') ?></div>
            <div class="table-responsive">
                <table class="table table-striped align-middle mb-0 table-lines">
                    <thead class="table-light small">
                        <tr>
                            <th class="ps-3">#</th><th><?= lang('App.description') ?></th><th class="text-end"><?= lang('App.quantity') ?></th>
                            <th class="text-end"><?= lang('Purchases.receivedQty') ?></th>
                            <?php if ($canCost) : ?><th class="text-end"><?= lang('Purchases.unitCost') ?></th><th class="text-end pe-3"><?= lang('App.lineTotal') ?></th><?php endif ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $i => $item) : ?>
                            <?php $full = bccomp((string) $item['received_qty'], (string) $item['quantity'], 3) >= 0 ?>
                            <tr>
                                <td class="ps-3 text-body-secondary small line-no"><?= $i + 1 ?></td>
                                <td class="line-title"><?= esc(up($item['item_title'])) ?><?php if ($item['item_description']) : ?><div class="small"><?= nl2br(esc($item['item_description'])) ?></div><?php endif ?>
                                    <div class="small text-body-secondary"><?= esc($item['pl_sku'] ?? '') ?></div></td>
                                <td class="text-end text-nowrap"><?= esc(format_qty($item['quantity'])) ?> <span class="small text-body-secondary"><?= esc($item['unit_code']) ?></span></td>
                                <td class="text-end text-nowrap<?= $full ? ' text-success' : '' ?>"><?= esc(format_qty($item['received_qty'])) ?></td>
                                <?php if ($canCost) : ?>
                                    <td class="text-end text-nowrap"><?= esc(format_price($item['unit_price'])) ?><?= $item['tax_code'] ? '<div class="small text-body-secondary">' . esc($item['tax_code']) . '</div>' : '' ?></td>
                                    <td class="text-end text-nowrap pe-3"><?= esc(format_idr($item['line_total'])) ?></td>
                                <?php endif ?>
                            </tr>
                        <?php endforeach ?>
                    </tbody>
                    <?php if ($canCost) : ?>
                        <tfoot>
                            <tr><td colspan="5" class="text-end text-body-secondary small border-0 pb-0"><?= lang('App.subtotal') ?></td><td class="text-end pe-3 border-0 pb-0"><?= esc(format_idr($po['subtotal'])) ?></td></tr>
                            <tr><td colspan="5" class="text-end text-body-secondary small border-0 pb-0">PPN</td><td class="text-end pe-3 border-0 pb-0"><?= esc(format_idr($po['tax_total'])) ?></td></tr>
                            <tr><td colspan="5" class="text-end fw-semibold"><?= lang('App.total') ?></td><td class="text-end fw-semibold pe-3"><?= esc(format_idr($po['grand_total'])) ?></td></tr>
                        </tfoot>
                    <?php endif ?>
                </table>
            </div>
        </div>

        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold"><?= lang('Purchases.receipts') ?></div>
            <div class="card-body small">
                <?php foreach ($receipts as $r) : ?>
                    <div class="mb-2">
                        <strong><?= esc(format_date($r['received_on'])) ?></strong>
                        <?= $r['received_by_name'] ? ' · ' . esc(up($r['received_by_name'])) : '' ?>
                        <span class="text-body-secondary">· <?= esc($r['full_name'] ? up($r['full_name']) : (string) $r['username']) ?></span>
                        <ul class="mb-1">
                            <?php foreach ($r['lines'] as $l) : ?><li><?= esc(up($l['item_title'])) ?>: <?= esc(format_qty($l['quantity'])) ?> <?= esc($l['unit_code']) ?></li><?php endforeach ?>
                        </ul>
                        <?php if ($r['note']) : ?><div><?= nl2br(esc($r['note'])) ?></div><?php endif ?>
                    </div>
                <?php endforeach ?>
                <?php if ($receipts === []) : ?><span class="text-body-secondary"><?= lang('Purchases.noReceipts') ?></span><?php endif ?>
            </div>
        </div>
    </div>
</div>

<?php if ($manage && $po['status'] === 'DRAFT') : ?>
<div class="modal fade" id="send-modal" tabindex="-1" aria-labelledby="send-title" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post" action="<?= site_url("purchase-orders/{$id}/send") ?>" class="modal-content">
            <?= csrf_field() ?>
            <div class="modal-header"><h2 class="modal-title fs-5" id="send-title"><?= lang('Purchases.send') ?></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= esc(lang('App.close'), 'attr') ?>"></button></div>
            <div class="modal-body">
                <p><?= lang('Purchases.sendConfirm') ?></p>
                <?php if ($canCost) : ?>
                    <input type="hidden" name="update_costs" value="0">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="update_costs" name="update_costs" value="1" checked>
                        <label class="form-check-label" for="update_costs"><?= lang('Purchases.updateCosts') ?></label>
                    </div>
                    <div class="form-text"><?= lang('Purchases.updateCostsHelp') ?></div>
                <?php endif ?>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?= lang('App.cancel') ?></button><button type="submit" class="btn btn-primary"><i class="bi bi-send me-1"></i><?= lang('Purchases.send') ?></button></div>
        </form>
    </div>
</div>
<?php endif ?>

<?php if ($manage && $open) : ?>
<div class="modal fade" id="confirm-modal" tabindex="-1" aria-labelledby="confirm-title" aria-hidden="true">
    <div class="modal-dialog modal-fullscreen-sm-down">
        <form method="post" action="<?= site_url("purchase-orders/{$id}/confirm") ?>" class="modal-content">
            <?= csrf_field() ?>
            <div class="modal-header"><h2 class="modal-title fs-5" id="confirm-title"><?= lang('Purchases.confirm') ?></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= esc(lang('App.close'), 'attr') ?>"></button></div>
            <div class="modal-body row g-2">
                <p class="small text-body-secondary col-12 mb-1"><?= lang('Purchases.confirmHelp') ?></p>
                <div class="col-12 col-md-6"><label class="form-label small" for="confirmed_date"><?= lang('Purchases.promisedDate') ?> <span class="text-danger">*</span></label>
                    <input type="date" class="form-control" id="confirmed_date" name="confirmed_date" min="<?= esc($po['order_date'], 'attr') ?>" value="<?= esc($po['confirmed_date'] ?? $po['expected_date'] ?? '', 'attr') ?>" required></div>
                <div class="col-12 col-md-6"><label class="form-label small" for="confirmed_by_name"><?= lang('Purchases.confirmedBy') ?></label>
                    <input type="text" class="form-control text-uppercase" id="confirmed_by_name" name="confirmed_by_name" maxlength="128" value="<?= esc(up((string) ($po['confirmed_by_name'] ?? $po['vendor_contact'] ?? '')), 'attr') ?>"></div>
                <div class="col-12"><label class="form-label small" for="confirm_reference"><?= lang('Purchases.vendorReference') ?></label>
                    <input type="text" class="form-control" id="confirm_reference" name="vendor_reference" maxlength="64" value="<?= esc((string) ($po['vendor_reference'] ?? ''), 'attr') ?>"></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?= lang('App.cancel') ?></button><button type="submit" class="btn btn-success"><i class="bi bi-check2-circle me-1"></i><?= lang('App.save') ?></button></div>
        </form>
    </div>
</div>
<?php endif ?>

<?php if (user_can('purchases.receive') && $open) : ?>
<div class="modal fade" id="receive-modal" tabindex="-1" aria-labelledby="receive-title" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-fullscreen-sm-down">
        <form method="post" action="<?= site_url("purchase-orders/{$id}/receive") ?>" class="modal-content">
            <?= csrf_field() ?>
            <div class="modal-header"><h2 class="modal-title fs-5" id="receive-title"><?= lang('Purchases.receive') ?></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= esc(lang('App.close'), 'attr') ?>"></button></div>
            <div class="modal-body">
                <div class="row g-2 mb-3">
                    <div class="col-12 col-md-4"><label class="form-label small" for="received_on"><?= lang('Purchases.receivedOn') ?></label>
                        <input type="date" class="form-control" id="received_on" name="received_on" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required></div>
                    <div class="col-12 col-md-8"><label class="form-label small" for="received_by_name"><?= lang('Purchases.receivedBy') ?></label>
                        <input type="text" class="form-control text-uppercase" id="received_by_name" name="received_by_name" maxlength="128"></div>
                </div>
                <table class="table table-sm align-middle">
                    <thead class="small"><tr><th><?= lang('App.description') ?></th><th class="text-end"><?= lang('Purchases.openQty') ?></th><th class="text-end" style="width: 9rem"><?= lang('Purchases.receiveNow') ?></th></tr></thead>
                    <tbody>
                        <?php foreach ($items as $item) : ?>
                            <?php $rest = bcsub((string) $item['quantity'], (string) $item['received_qty'], 3) ?>
                            <?php if (bccomp($rest, '0', 3) > 0) : ?>
                                <tr>
                                    <td><?= esc(up($item['item_title'])) ?></td>
                                    <td class="text-end text-nowrap"><?= esc(format_qty($rest)) ?> <?= esc($item['unit_code']) ?></td>
                                    <td><input type="number" class="form-control form-control-sm text-end" name="qty[<?= (int) $item['id'] ?>]" min="0" max="<?= esc($rest, 'attr') ?>" step="any" value="<?= esc(decimal_input($rest), 'attr') ?>" aria-label="<?= esc(lang('Purchases.receiveNow'), 'attr') ?>"></td>
                                </tr>
                            <?php endif ?>
                        <?php endforeach ?>
                    </tbody>
                </table>
                <label class="form-label small" for="receive-note"><?= lang('Purchases.notes') ?></label>
                <textarea class="form-control" id="receive-note" name="note" rows="2" maxlength="2000"></textarea>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?= lang('App.cancel') ?></button><button type="submit" class="btn btn-success"><?= lang('Purchases.receive') ?></button></div>
        </form>
    </div>
</div>
<?php endif ?>

<?= $this->endSection() ?>
