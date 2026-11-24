<?php
/**
 * Purchase order table (list page, vendor page, proposal page).
 *
 * @var list<array<string, mixed>> $orders     PurchaseOrderModel::withDetails() rows.
 * @var bool                       $showVendor Show the vendor column.
 */
$showVendor ??= true;
$canCost     = user_can('costs.view');
$today       = date('Y-m-d');
?>
<div class="table-responsive">
    <table class="table table-hover align-middle mb-0 table-stack">
        <thead class="table-dark">
            <tr>
                <th><?= lang('Purchases.number') ?></th>
                <?php if ($showVendor) : ?><th><?= lang('Purchases.vendor') ?></th><?php endif ?>
                <th><?= lang('Purchases.forOrder') ?></th>
                <th><?= lang('Purchases.expected') ?></th>
                <?php if ($canCost) : ?><th class="text-end"><?= lang('App.total') ?></th><?php endif ?>
                <th><?= lang('App.status') ?></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($orders as $po) : ?>
                <tr>
                    <td><a href="<?= site_url('purchase-orders/' . $po['id']) ?>" class="fw-semibold font-monospace text-reset text-decoration-none"><?= esc(\App\Models\PurchaseOrderModel::displayNumber($po)) ?></a>
                        <div class="small text-body-secondary"><?= esc(format_date($po['order_date'])) ?></div></td>
                    <?php if ($showVendor) : ?><td><?= esc(up($po['vd_name'])) ?></td><?php endif ?>
                    <td class="small"><?= $po['proposal_id'] ? '<a href="' . site_url('proposals/' . $po['proposal_id']) . '">' . esc($po['proposal_number']) . '</a><div class="text-body-secondary">' . esc(up((string) $po['customer_name'])) . '</div>' : '<span class="text-body-secondary">' . esc(lang('Purchases.forStock')) . '</span>' ?></td>
                    <?php
                    $due  = \App\Services\PurchaseOrderService::dueDate($po);
                    $open = in_array($po['status'], ['SENT', 'PARTIALLY_RECEIVED'], true);
                    ?>
                    <td class="small"><?= esc(format_date($due) ?: '-') ?>
                        <?php if ($open && ! empty($po['confirmed_at'])) : ?><i class="bi bi-check2-circle text-success ms-1" title="<?= esc(lang('Purchases.confirmedBadge'), 'attr') ?>" aria-label="<?= esc(lang('Purchases.confirmedBadge'), 'attr') ?>"></i><?php endif ?>
                        <?php if ($open && empty($po['confirmed_at'])) : ?><div><span class="badge bg-warning-subtle text-warning-emphasis border"><?= lang('Purchases.awaitingBadge') ?></span></div><?php endif ?>
                        <?php if ($open && $due !== null && $due < $today) : ?><div><span class="badge bg-danger"><?= lang('Purchases.lateBadge') ?></span></div><?php endif ?>
                    </td>
                    <?php if ($canCost) : ?><td class="text-end text-nowrap"><?= esc(format_idr($po['grand_total'])) ?></td><?php endif ?>
                    <td><?= po_status_badge($po['status']) ?></td>
                </tr>
            <?php endforeach ?>
            <?php if ($orders === []) : ?>
                <tr><td colspan="6" class="text-center text-body-secondary small py-3"><?= lang('Purchases.noneYet') ?></td></tr>
            <?php endif ?>
        </tbody>
    </table>
</div>
