<?php
/**
 * Product sources: vendors, cost price excl. tax, lead time, preferred (internal, costs.view; edit with vendors.manage).
 *
 * @var array<string, mixed>       $product
 * @var list<array<string, mixed>> $sources  ProductVendorModel::forProduct().
 * @var list<array<string, mixed>> $variants
 * @var array<int, string>         $vendors  Active vendors.
 * @var list<array<string, mixed>> $history  PurchaseOrderItemModel::priceHistory().
 */
$pid    = (int) $product['id'];
$manage = user_can('vendors.manage');
$today  = date('Y-m-d');
$quote  = static function (array $s) use ($today): string {
    if (empty($s['quoted_on']) && empty($s['valid_until'])) {
        return '<span class="text-body-secondary">-</span>';
    }

    $html = $s['quoted_on'] ? esc(format_date($s['quoted_on'])) : '';

    if (! empty($s['valid_until'])) {
        $days  = (int) round((strtotime($s['valid_until']) - strtotime($today)) / 86400);
        $html .= '<div>' . ($days < 0
            ? '<span class="badge bg-danger-subtle text-danger-emphasis border">' . esc(lang('Vendors.quoteExpired', [format_date($s['valid_until'])])) . '</span>'
            : '<span class="badge ' . ($days <= 7 ? 'bg-warning-subtle text-warning-emphasis' : 'bg-light text-body-secondary') . ' border">' . esc(lang('Vendors.quoteValidDays', [$days])) . '</span>') . '</div>';
    }

    return $html;
};
?>
<div class="card shadow-sm mb-3" id="sources">
    <div class="card-header bg-white fw-semibold"><i class="bi bi-shop me-1"></i><?= lang('Vendors.sources') ?></div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0 table-stack">
            <thead class="table-light small"><tr><th><?= lang('Purchases.vendor') ?></th><th><?= lang('Products.variantName') ?></th><th><?= lang('Vendors.vendorSku') ?></th><th class="text-end"><?= lang('Vendors.cost') ?></th><th class="text-end"><?= lang('Vendors.leadTime') ?></th><th><?= lang('Vendors.quote') ?></th><?php if ($manage) : ?><th></th><?php endif ?></tr></thead>
            <tbody>
                <?php foreach ($sources as $s) : ?>
                    <tr>
                        <td><a href="<?= site_url('vendors/' . $s['vendor_id']) ?>"><?= esc(up($s['vd_name'])) ?></a><?= $s['is_preferred'] ? ' <span class="badge bg-success-subtle text-success-emphasis border">' . esc(lang('Vendors.preferred')) . '</span>' : '' ?></td>
                        <td class="small"><?= esc($s['pv_name'] ? up($s['pv_name']) : lang('Vendors.allVariants')) ?></td>
                        <td class="small font-monospace"><?= esc($s['vendor_sku'] ?? '-') ?></td>
                        <td class="text-end text-nowrap"><?= esc(format_price($s['cost_price'])) ?></td>
                        <td class="text-end small"><?= $s['lead_time_days'] !== null ? esc(lang('Customers.days', [(int) $s['lead_time_days']])) : '-' ?></td>
                        <td class="small"><?= $quote($s) ?></td>
                        <?php if ($manage) : ?>
                            <td class="text-end"><?= view('components/delete_button', ['action' => site_url("products/{$pid}/sources/{$s['id']}/delete"), 'label' => lang('App.remove'), 'icon' => 'x-lg', 'class' => 'btn btn-link btn-sm text-danger p-0', 'confirm' => lang('Vendors.sourceDeleteConfirm', [up($s['vd_name'])])]) ?></td>
                        <?php endif ?>
                    </tr>
                <?php endforeach ?>
                <?php if ($sources === []) : ?><tr><td colspan="7" class="text-center text-body-secondary small py-3"><?= lang('Vendors.noSources') ?></td></tr><?php endif ?>
            </tbody>
        </table>
    </div>
    <?php if ($manage && $vendors !== []) : ?>
        <form method="post" action="<?= site_url("products/{$pid}/sources") ?>" class="card-body border-top row g-2 align-items-end small">
            <?= csrf_field() ?>
            <div class="col-12 col-md-4"><label class="form-label small mb-1" for="src-vendor"><?= lang('Purchases.vendor') ?></label>
                <select class="form-select form-select-sm" id="src-vendor" name="vendor_id" required><option value=""><?= lang('App.select') ?></option>
                    <?php foreach ($vendors as $vid => $name) : ?><option value="<?= $vid ?>"><?= esc($name) ?></option><?php endforeach ?></select></div>
            <?php if ($variants !== []) : ?>
                <div class="col-12 col-md-3"><label class="form-label small mb-1" for="src-variant"><?= lang('Products.variantName') ?></label>
                    <select class="form-select form-select-sm" id="src-variant" name="variant_id"><option value=""><?= lang('Vendors.allVariants') ?></option>
                        <?php foreach ($variants as $v) : ?><option value="<?= (int) $v['id'] ?>"><?= esc(up($v['pv_name'])) ?></option><?php endforeach ?></select></div>
            <?php endif ?>
            <div class="col-6 col-md-2"><label class="form-label small mb-1" for="src-cost"><?= lang('Vendors.cost') ?></label>
                <input type="number" class="form-control form-control-sm text-end" id="src-cost" name="cost_price" min="0" step="any" required></div>
            <div class="col-6 col-md-1"><label class="form-label small mb-1" for="src-lead"><?= lang('Vendors.leadTimeShort') ?></label>
                <input type="number" class="form-control form-control-sm text-end" id="src-lead" name="lead_time_days" min="0" step="1"></div>
            <div class="col-6 col-md-2"><label class="form-label small mb-1" for="src-sku"><?= lang('Vendors.vendorSku') ?></label>
                <input type="text" class="form-control form-control-sm" id="src-sku" name="vendor_sku" maxlength="64"></div>
            <div class="col-6 col-md-2"><label class="form-label small mb-1" for="src-quoted"><?= lang('Vendors.quotedOn') ?></label>
                <input type="date" class="form-control form-control-sm" id="src-quoted" name="quoted_on" max="<?= $today ?>" value="<?= $today ?>"></div>
            <div class="col-6 col-md-2"><label class="form-label small mb-1" for="src-valid"><?= lang('Vendors.validUntil') ?></label>
                <input type="date" class="form-control form-control-sm" id="src-valid" name="valid_until"></div>
            <div class="col-6 col-md-auto">
                <input type="hidden" name="is_preferred" value="0">
                <div class="form-check"><input class="form-check-input" type="checkbox" id="src-pref" name="is_preferred" value="1"><label class="form-check-label" for="src-pref"><?= lang('Vendors.preferred') ?></label></div>
            </div>
            <div class="col-12 col-md-auto"><button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-plus-lg me-1"></i><?= lang('Vendors.addSource') ?></button></div>
            <div class="col-12 form-text"><?= lang('Vendors.sourceHelp') ?></div>
        </form>
    <?php endif ?>
    <?php if ($history !== []) : ?>
        <div class="card-body border-top small">
            <div class="fw-semibold mb-1"><?= lang('Vendors.priceHistory') ?></div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="small"><tr><th><?= lang('App.date') ?></th><th><?= lang('Purchases.vendor') ?></th><th><?= lang('Purchases.number') ?></th><th class="text-end"><?= lang('App.quantity') ?></th><th class="text-end"><?= lang('Purchases.unitCost') ?></th></tr></thead>
                    <tbody>
                        <?php foreach ($history as $h) : ?>
                            <tr>
                                <td class="text-nowrap"><?= esc(format_date($h['order_date'])) ?></td>
                                <td><a href="<?= site_url('vendors/' . $h['vendor_id']) ?>"><?= esc(up($h['vd_name'])) ?></a><?= $h['pv_name'] ? '<div class="text-body-secondary">' . esc(up($h['pv_name'])) . '</div>' : '' ?></td>
                                <td><a href="<?= site_url('purchase-orders/' . $h['po_id']) ?>" class="font-monospace"><?= esc($h['po_number']) ?></a></td>
                                <td class="text-end text-nowrap"><?= esc(format_qty($h['quantity'])) ?> <?= esc($h['unit_code']) ?></td>
                                <td class="text-end text-nowrap"><?= esc(format_price($h['unit_price'])) ?></td>
                            </tr>
                        <?php endforeach ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif ?>
</div>
