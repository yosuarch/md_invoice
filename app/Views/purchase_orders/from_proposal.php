<?php
/**
 * Create draft purchase orders from an approved proposal: goods lines still to order, vendor per line.
 *
 * @var array<string, mixed>       $proposal
 * @var list<array<string, mixed>> $lines    PurchaseOrderService::openToOrder().
 * @var array<int, string>         $vendors  Active vendors.
 */
$pid     = (int) $proposal['id'];
$canCost = user_can('costs.view');
?>
<?= $this->extend('layouts/app_layout') ?>

<?= $this->section('title') ?><?= lang('Purchases.fromProposalTitle') ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?= view('components/page_header', ['help' => 'purchasing', 
    'title'      => lang('Purchases.fromProposalTitle'),
    'subtitle'   => $proposal['cpl_id'] . ' · ' . up($proposal['customer_name']),
    'breadcrumb' => [[lang('Proposals.proposals'), site_url('proposals')], [$proposal['cpl_id'], site_url('proposals/' . $pid)], [lang('Purchases.title'), '']],
]) ?>

<?php if ($proposal['status_code'] !== \App\Services\ProposalWorkflow::STORE_APPROVE) : ?>
    <div class="alert alert-warning"><?= lang('Purchases.proposalNotApproved') ?></div>
<?php elseif ($lines === []) : ?>
    <div class="alert alert-info"><?= lang('Purchases.nothingToOrder') ?> <a href="<?= site_url('purchase-orders?q=' . rawurlencode($proposal['cpl_id'])) ?>"><?= lang('Purchases.showOrders') ?></a></div>
<?php else : ?>
    <form method="post" action="<?= site_url("proposals/{$pid}/purchase") ?>" class="card shadow-sm">
        <?= csrf_field() ?>
        <div class="card-body small text-body-secondary"><?= lang('Purchases.fromProposalHelp') ?></div>
        <div class="table-responsive">
            <table class="table align-middle mb-0 table-stack">
                <thead class="table-light small"><tr><th><?= lang('App.description') ?></th><th class="text-end"><?= lang('Purchases.toOrder') ?></th><th style="min-width: 18rem"><?= lang('Purchases.source') ?></th><th style="min-width: 11rem"><?= lang('Purchases.delivery') ?></th></tr></thead>
                <tbody>
                    <?php foreach ($lines as $line) : ?>
                        <?php
                        $lid     = (int) $line['id'];
                        $sourced = array_map('intval', array_column($line['sources'], 'vendor_id'));
                        $default = (int) ($line['preferred_vendor_id'] ?? 0);
                        ?>
                        <tr>
                            <td><?= esc(up($line['item_title'])) ?>
                                <?php if (bccomp((string) $line['ordered_qty'], '0', 3) > 0) : ?><div class="small text-body-secondary"><?= esc(lang('Purchases.alreadyOrdered', [format_qty($line['ordered_qty'])])) ?></div><?php endif ?></td>
                            <td class="text-end text-nowrap"><?= esc(format_qty($line['open_qty'])) ?> <span class="small text-body-secondary"><?= esc($line['unit_code']) ?></span></td>
                            <td>
                                <select class="form-select form-select-sm" name="vendor[<?= $lid ?>]" aria-label="<?= esc(lang('Purchases.source'), 'attr') ?>">
                                    <option value="stock"<?= $default === 0 ? ' selected' : '' ?>><?= lang('Purchases.fromStock') ?></option>
                                    <?php if ($line['sources'] !== []) : ?>
                                        <optgroup label="<?= esc(lang('Purchases.knownSources'), 'attr') ?>">
                                            <?php foreach ($line['sources'] as $src) : ?>
                                                <?php
                                                $parts = [up($src['vd_name'])];
                                                if ($canCost) { $parts[] = format_price($src['cost_price']); }
                                                if ($src['lead_time_days'] !== null) { $parts[] = lang('Customers.days', [(int) $src['lead_time_days']]); }
                                                if ($src['is_preferred']) { $parts[] = lang('Vendors.preferred'); }
                                                if ($src['expired']) { $parts[] = lang('Purchases.quoteExpiredShort'); }
                                                ?>
                                                <option value="<?= (int) $src['vendor_id'] ?>"<?= (int) $src['vendor_id'] === $default ? ' selected' : '' ?>><?= esc(implode(' · ', $parts)) ?></option>
                                            <?php endforeach ?>
                                        </optgroup>
                                    <?php endif ?>
                                    <optgroup label="<?= esc(lang('Purchases.otherVendors'), 'attr') ?>">
                                        <?php foreach ($vendors as $vid => $name) : ?>
                                            <?php if (! in_array($vid, $sourced, true)) : ?><option value="<?= $vid ?>"><?= esc($name) ?></option><?php endif ?>
                                        <?php endforeach ?>
                                    </optgroup>
                                </select>
                                <?php if ($line['source_expired']) : ?><div class="small text-danger-emphasis mt-1"><i class="bi bi-exclamation-triangle me-1"></i><?= esc(lang('Purchases.sourceExpired', [format_date($line['source_valid_until'])])) ?></div><?php endif ?>
                            </td>
                            <td>
                                <select class="form-select form-select-sm" name="ship[<?= $lid ?>]" aria-label="<?= esc(lang('Purchases.delivery'), 'attr') ?>">
                                    <option value="STORE"><?= lang('Purchases.toStore') ?></option>
                                    <option value="CUSTOMER"><?= lang('Purchases.directToSchool') ?></option>
                                </select>
                            </td>
                        </tr>
                    <?php endforeach ?>
                </tbody>
            </table>
        </div>
        <div class="card-footer bg-white d-flex gap-2">
            <button type="submit" class="btn btn-primary"><i class="bi bi-cart-plus me-1"></i><?= lang('Purchases.createDrafts') ?></button>
            <a href="<?= site_url('proposals/' . $pid) ?>" class="btn btn-outline-secondary"><?= lang('App.cancel') ?></a>
        </div>
    </form>
<?php endif ?>

<?= $this->endSection() ?>
