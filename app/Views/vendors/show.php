<?php
/**
 * @var array<string, mixed>       $vendor
 * @var array<string, mixed>|null  $term
 * @var list<array<string, mixed>> $sources Products supplied (only with costs.view).
 * @var list<array<string, mixed>> $orders  Latest purchase orders.
 * @var bool                       $inUse
 * @var array{score: array<string, mixed>, prices: list<array<string, mixed>>}|null $score VendorScore::forVendor() (costs.view).
 * @var string                     $scoreFrom Start of the scorecard period.
 * @var list<array<string, mixed>> $files     Vendor attachments.
 */
$pct = static fn (?float $v): string => $v === null ? '-' : number_format($v, 1, ',', '.') . ' %';
$wa  = $vendor['whatsapp'] ? \App\Models\ContactPersonModel::whatsappUrl($vendor['phone']) : null;
$actions = user_can('vendors.manage') ? '<a href="' . site_url('vendors/' . $vendor['id'] . '/edit') . '" class="btn btn-outline-primary"><i class="bi bi-pencil me-1"></i>' . esc(lang('App.edit')) . '</a>' : '';

if (user_can('purchases.manage') && $vendor['is_active']) {
    $actions .= ' <a href="' . site_url('purchase-orders/new?vendor=' . $vendor['id']) . '" class="btn btn-primary"><i class="bi bi-cart-plus me-1"></i>' . esc(lang('Purchases.new')) . '</a>';
}
?>
<?= $this->extend('layouts/app_layout') ?>

<?= $this->section('title') ?><?= esc(up($vendor['vd_name'])) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?= view('components/page_header', ['help' => 'purchasing', 
    'title'      => up($vendor['vd_name']),
    'subtitle'   => $vendor['is_pkp'] ? lang('Vendors.pkpYes') : lang('Vendors.pkpNo'),
    'breadcrumb' => [[lang('Vendors.title'), site_url('vendors')], [up($vendor['vd_name']), '']],
    'actions'    => $actions . ' ' . view('components/deletion_request', ['type' => 'vendor', 'record' => $vendor]),
]) ?>

<div class="row g-3">
    <div class="col-12 col-xl-4">
        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold d-flex justify-content-between"><span><?= lang('App.details') ?></span><?= active_badge($vendor['is_active']) ?></div>
            <div class="card-body">
                <dl class="row mb-0 small">
                    <dt class="col-5 text-body-secondary fw-normal"><?= lang('Vendors.npwp') ?></dt><dd class="col-7 font-monospace"><?= esc($vendor['npwp'] ?? '-') ?></dd>
                    <dt class="col-5 text-body-secondary fw-normal"><?= lang('Vendors.address') ?></dt>
                    <dd class="col-7"><?= esc(up(trim(implode(', ', array_filter([(string) $vendor['address'], ($vendor['district'] ?? '') !== '' && $vendor['district'] !== null ? 'kec. ' . $vendor['district'] : '', (string) $vendor['city'], (string) $vendor['province']]))))) ?: '-' ?></dd>
                    <dt class="col-5 text-body-secondary fw-normal"><?= lang('Vendors.contact') ?></dt><dd class="col-7"><?= esc(up((string) $vendor['contact_name']) ?: '-') ?></dd>
                    <dt class="col-5 text-body-secondary fw-normal"><?= lang('Vendors.phone') ?></dt><dd class="col-7"><?= esc($vendor['phone'] ?? '-') ?><?= $wa !== null ? ' <a href="' . esc($wa, 'attr') . '" target="_blank" rel="noopener" hx-boost="false" class="text-success" title="WhatsApp" aria-label="WhatsApp"><i class="bi bi-whatsapp"></i></a>' : '' ?></dd>
                    <dt class="col-5 text-body-secondary fw-normal"><?= lang('Vendors.email') ?></dt><dd class="col-7 text-break"><?= esc($vendor['email'] ?? '-') ?></dd>
                    <dt class="col-5 text-body-secondary fw-normal"><?= lang('Vendors.bank') ?></dt>
                    <dd class="col-7"><?= $vendor['bank_account_number'] ? esc(up((string) $vendor['bank_name']) . ' ' . $vendor['bank_account_number']) . '<div class="text-body-secondary">' . esc(up((string) $vendor['bank_account_name'])) . '</div>' : '-' ?></dd>
                    <dt class="col-5 text-body-secondary fw-normal"><?= lang('Vendors.paymentTerms') ?></dt><dd class="col-7"><?= esc($term['code'] ?? '-') ?></dd>
                    <?php if (! empty($vendor['note'])) : ?><dt class="col-5 text-body-secondary fw-normal"><?= lang('Vendors.note') ?></dt><dd class="col-7"><?= nl2br(esc($vendor['note'])) ?></dd><?php endif ?>
                </dl>
            </div>
        </div>
        <?= view('vendors/_files', ['vendor' => $vendor, 'files' => $files]) ?>
    </div>
    <div class="col-12 col-xl-8">
        <?php if ($score !== null) : ?>
            <?php $sc = $score['score'] ?>
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold d-flex justify-content-between flex-wrap gap-1">
                    <span><i class="bi bi-speedometer2 me-1"></i><?= lang('Vendors.scorecard') ?> <span class="badge bg-light text-body-secondary border fw-normal"><?= lang('Purchases.internal') ?></span></span>
                    <span class="small text-body-secondary fw-normal"><?= esc(lang('Vendors.scorePeriod', [format_date($scoreFrom), format_date(date('Y-m-d'))])) ?></span>
                </div>
                <div class="card-body">
                    <?php if ($sc['orders'] === 0) : ?>
                        <p class="small text-body-secondary mb-0"><?= lang('Vendors.noScore') ?></p>
                    <?php else : ?>
                        <div class="row g-2 text-center small">
                            <div class="col-6 col-md-3"><div class="border rounded p-2 h-100"><div class="text-body-secondary"><?= lang('Vendors.scoreOrders') ?></div><div class="fs-5 fw-semibold"><?= $sc['orders'] ?></div><div class="text-body-secondary"><?= esc(format_idr($sc['amount'], 0)) ?></div></div></div>
                            <div class="col-6 col-md-3"><div class="border rounded p-2 h-100"><div class="text-body-secondary"><?= lang('Vendors.scoreOnTime') ?></div><div class="fs-5 fw-semibold<?= $sc['on_time_rate'] !== null && $sc['on_time_rate'] < 80 ? ' text-danger' : '' ?>"><?= $pct($sc['on_time_rate']) ?></div><div class="text-body-secondary"><?= esc(lang('Vendors.scoreDue', [$sc['on_time'], $sc['due']])) ?></div></div></div>
                            <div class="col-6 col-md-3"><div class="border rounded p-2 h-100"><div class="text-body-secondary"><?= lang('Vendors.scoreDelay') ?></div><div class="fs-5 fw-semibold"><?= $sc['avg_delay_days'] === null ? '-' : esc(lang('Customers.days', [number_format($sc['avg_delay_days'], 1, ',', '.')])) ?></div><div class="text-body-secondary"><?= esc(lang('Vendors.scoreLate', [$sc['late']])) ?></div></div></div>
                            <div class="col-6 col-md-3"><div class="border rounded p-2 h-100"><div class="text-body-secondary"><?= lang('Vendors.scoreFill') ?></div><div class="fs-5 fw-semibold"><?= $pct($sc['fill_rate']) ?></div><div class="text-body-secondary"><?= esc(lang('Vendors.scoreConfirmed', [$pct($sc['confirm_rate'])])) ?></div></div></div>
                        </div>
                        <p class="small text-body-secondary mt-2 mb-0"><?= esc(lang('Vendors.scoreHelp', [$sc['cancelled']])) ?><?= $sc['confirm_hours'] !== null ? ' ' . esc(lang('Vendors.scoreConfirmHours', [number_format($sc['confirm_hours'], 1, ',', '.')])) : '' ?></p>
                    <?php endif ?>
                </div>
                <?php if ($score['prices'] !== []) : ?>
                    <div class="table-responsive border-top">
                        <table class="table table-sm align-middle mb-0 table-stack">
                            <thead class="table-light small"><tr><th><?= lang('Vendors.priceChanges') ?></th><th class="text-end"><?= lang('Vendors.firstPrice') ?></th><th class="text-end"><?= lang('Vendors.lastPrice') ?></th><th class="text-end"><?= lang('Vendors.change') ?></th></tr></thead>
                            <tbody>
                                <?php foreach (array_slice($score['prices'], 0, 10) as $p) : ?>
                                    <tr>
                                        <td><?= esc(up($p['title'])) ?> <span class="small text-body-secondary">/ <?= esc($p['unit']) ?> · <?= esc(lang('Vendors.poCount', [$p['orders']])) ?></span></td>
                                        <td class="text-end text-nowrap"><?= esc(format_price($p['first'])) ?></td>
                                        <td class="text-end text-nowrap"><?= esc(format_price($p['last'])) ?></td>
                                        <td class="text-end text-nowrap<?= ($p['change'] ?? 0) > 0 ? ' text-danger' : (($p['change'] ?? 0) < 0 ? ' text-success' : '') ?>"><?= $p['change'] === null ? '-' : (($p['change'] > 0 ? '+' : '') . esc(number_format($p['change'], 1, ',', '.')) . ' %') ?></td>
                                    </tr>
                                <?php endforeach ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif ?>
            </div>
        <?php endif ?>
        <?php if (user_can('costs.view')) : ?>
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold"><?= lang('Vendors.products') ?></div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 table-stack">
                        <thead class="table-light small"><tr><th><?= lang('App.title') ?></th><th><?= lang('Vendors.vendorSku') ?></th><th class="text-end"><?= lang('Vendors.cost') ?></th><th class="text-end"><?= lang('Vendors.leadTime') ?></th></tr></thead>
                        <tbody>
                            <?php foreach ($sources as $s) : ?>
                                <tr>
                                    <td><a href="<?= site_url('products/' . $s['product_id']) ?>"><?= esc(up($s['pl_title'] . ($s['pv_name'] ? ' - ' . $s['pv_name'] : ''))) ?></a><?= $s['is_preferred'] ? ' <span class="badge bg-success-subtle text-success-emphasis border">' . esc(lang('Vendors.preferred')) . '</span>' : '' ?></td>
                                    <td class="small font-monospace"><?= esc($s['vendor_sku'] ?? '-') ?></td>
                                    <td class="text-end text-nowrap"><?= esc(format_price($s['cost_price'])) ?> <span class="small text-body-secondary">/ <?= esc($s['unit_code'] ?? '') ?></span></td>
                                    <td class="text-end small"><?= $s['lead_time_days'] !== null ? esc(lang('Customers.days', [(int) $s['lead_time_days']])) : '-' ?></td>
                                </tr>
                            <?php endforeach ?>
                            <?php if ($sources === []) : ?><tr><td colspan="4" class="text-center text-body-secondary small py-3"><?= lang('Vendors.noProducts') ?></td></tr><?php endif ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif ?>
        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold"><?= lang('Purchases.title') ?></div>
            <?= view('purchase_orders/_table', ['orders' => $orders, 'showVendor' => false]) ?>
        </div>
    </div>
</div>

<?= $this->endSection() ?>
