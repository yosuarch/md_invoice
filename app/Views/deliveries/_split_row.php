<?php
/**
 * One split of a delivery note line: quantity + source (own stock or a vendor → draft PO) + where the vendor delivers.
 * Rendered per row and as the <template> of each line (n = "__N__").
 *
 * @var int                        $lid         Invoice line id.
 * @var int|string                 $n           Row index.
 * @var array<string, string>      $split       quantity, source ('stock' | vendor id), ship (CUSTOMER | STORE).
 * @var string                     $unit        Unit code.
 * @var bool                       $canPurchase Vendor sources allowed (purchases.manage).
 * @var list<array<string, mixed>> $sources     PurchaseOrderService::sourcesFor() of the line.
 * @var array<int, string>         $vendors     Active vendors.
 */
use App\Services\DeliveryService;

$name    = "lines[{$lid}][splits][{$n}]";
$source  = (string) ($split['source'] ?? DeliveryService::STOCK);
$canCost = user_can('costs.view');
$sourced = array_map('intval', array_column($sources, 'vendor_id'));
?>
<div class="split-row d-flex flex-wrap gap-2 align-items-start mb-2" data-split-row>
    <div class="input-group input-group-sm split-qty">
        <input type="number" class="form-control text-end" name="<?= $name ?>[quantity]" min="0" step="any" data-split-qty
               value="<?= esc((string) ($split['quantity'] ?? '')) ?>" aria-label="<?= esc(lang('Deliveries.qtyToShip'), 'attr') ?>">
        <span class="input-group-text"><?= esc($unit) ?></span>
    </div>
    <?php if ($canPurchase) : ?>
        <select class="form-select form-select-sm split-source" name="<?= $name ?>[source]" data-split-source aria-label="<?= esc(lang('Deliveries.source'), 'attr') ?>" <?= tip('deliverySplit') ?>>
            <option value="<?= DeliveryService::STOCK ?>"<?= $source === DeliveryService::STOCK ? ' selected' : '' ?>><?= lang('Purchases.fromStock') ?></option>
            <?php if ($sources !== []) : ?>
                <optgroup label="<?= esc(lang('Purchases.knownSources'), 'attr') ?>">
                    <?php foreach ($sources as $src) : ?>
                        <?php
                        $parts = [up($src['vd_name'])];
                        if ($canCost) { $parts[] = format_price($src['cost_price']); }
                        if ($src['lead_time_days'] !== null) { $parts[] = lang('Customers.days', [(int) $src['lead_time_days']]); }
                        if ($src['is_preferred']) { $parts[] = lang('Vendors.preferred'); }
                        if ($src['expired']) { $parts[] = lang('Purchases.quoteExpiredShort'); }
                        ?>
                        <option value="<?= (int) $src['vendor_id'] ?>"<?= $source === (string) $src['vendor_id'] ? ' selected' : '' ?>><?= esc(implode(' · ', $parts)) ?></option>
                    <?php endforeach ?>
                </optgroup>
            <?php endif ?>
            <optgroup label="<?= esc(lang('Purchases.otherVendors'), 'attr') ?>">
                <?php foreach ($vendors as $vid => $vname) : ?>
                    <?php if (! in_array($vid, $sourced, true)) : ?><option value="<?= $vid ?>"<?= $source === (string) $vid ? ' selected' : '' ?>><?= esc($vname) ?></option><?php endif ?>
                <?php endforeach ?>
            </optgroup>
        </select>
        <select class="form-select form-select-sm split-ship" name="<?= $name ?>[ship]" data-split-ship aria-label="<?= esc(lang('Purchases.delivery'), 'attr') ?>"<?= $source === DeliveryService::STOCK ? ' hidden' : '' ?>>
            <option value="CUSTOMER"<?= ($split['ship'] ?? 'CUSTOMER') !== 'STORE' ? ' selected' : '' ?>><?= lang('Purchases.directToSchool') ?></option>
            <option value="STORE"<?= ($split['ship'] ?? '') === 'STORE' ? ' selected' : '' ?>><?= lang('Purchases.toStore') ?></option>
        </select>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-split-remove aria-label="<?= esc(lang('Deliveries.removeSplit'), 'attr') ?>"><i class="bi bi-x-lg"></i></button>
    <?php else : ?>
        <input type="hidden" name="<?= $name ?>[source]" value="<?= DeliveryService::STOCK ?>">
    <?php endif ?>
</div>
