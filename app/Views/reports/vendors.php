<?php
/**
 * Vendor scorecards (internal, costs.view): orders and amount, confirmation, on-time rate, delay, fill rate.
 *
 * @var list<array<string, mixed>> $rows VendorScore::all().
 * @var string                     $from Y-m-d
 * @var string                     $to   Y-m-d
 */
$csvUrl = site_url('reports/vendors') . '?' . http_build_query(['from' => $from, 'to' => $to, 'export' => 'csv']);
$pct    = static fn (?float $v): string => $v === null ? '–' : number_format($v, 1, ',', '.') . ' %';
?>
<?= $this->extend('layouts/app_layout') ?>

<?= $this->section('title') ?><?= lang('Reports.vendors') ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?= view('components/page_header', ['help' => 'reports', 
    'title'      => lang('Reports.vendors'),
    'subtitle'   => lang('Reports.vendorsSubtitle', [format_date($from), format_date($to)]),
    'breadcrumb' => [[lang('Reports.reports'), site_url('reports')], [lang('Reports.vendors'), '']],
    'actions'    => '<a href="' . esc($csvUrl, 'attr') . '" class="btn btn-outline-secondary" hx-boost="false"><i class="bi bi-filetype-csv me-1"></i>' . esc(lang('Reports.exportCsv')) . '</a>',
]) ?>

<form method="get" class="card shadow-sm mb-3" data-live-filter>
    <div class="card-body row g-2 align-items-end">
        <div class="col-6 col-md-3">
            <label for="from" class="form-label small mb-1"><?= lang('Reports.orderedFrom') ?></label>
            <input type="date" class="form-control" id="from" name="from" value="<?= esc($from, 'attr') ?>">
        </div>
        <div class="col-6 col-md-3">
            <label for="to" class="form-label small mb-1"><?= lang('Reports.to') ?></label>
            <input type="date" class="form-control" id="to" name="to" value="<?= esc($to, 'attr') ?>">
        </div>
        <div class="col-12 col-md-auto">
            <button type="submit" class="btn btn-outline-primary"><i class="bi bi-search"></i><span class="visually-hidden"><?= lang('App.filter') ?></span></button>
        </div>
    </div>
</form>

<div id="list-results">
    <div class="card shadow-sm mb-3">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 table-stack">
                <thead class="table-dark">
                    <tr>
                        <th><?= lang('Purchases.vendor') ?></th>
                        <th class="text-end"><?= lang('Vendors.scoreOrders') ?></th>
                        <th class="text-end"><?= lang('Reports.csvAmount') ?></th>
                        <th class="text-end"><?= lang('Reports.csvConfirmRate') ?></th>
                        <th class="text-end"><?= lang('Vendors.scoreOnTime') ?></th>
                        <th class="text-end"><?= lang('Vendors.scoreDelay') ?></th>
                        <th class="text-end"><?= lang('Vendors.scoreFill') ?></th>
                        <th class="text-end"><?= lang('Reports.csvCancelled') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $r) : ?>
                        <tr>
                            <td><a href="<?= site_url('vendors/' . $r['vendor_id']) ?>" class="fw-semibold text-decoration-none"><?= esc(up($r['vd_name'])) ?></a></td>
                            <td class="text-end"><?= $r['orders'] ?></td>
                            <td class="text-end text-nowrap"><?= esc(format_idr($r['amount'])) ?></td>
                            <td class="text-end"><?= $pct($r['confirm_rate']) ?></td>
                            <td class="text-end<?= $r['on_time_rate'] !== null && $r['on_time_rate'] < 80 ? ' text-danger fw-semibold' : '' ?>"><?= $pct($r['on_time_rate']) ?> <span class="small text-body-secondary">(<?= $r['on_time'] ?>/<?= $r['due'] ?>)</span></td>
                            <td class="text-end text-nowrap"><?= $r['avg_delay_days'] === null ? '–' : esc(lang('Customers.days', [number_format($r['avg_delay_days'], 1, ',', '.')])) ?></td>
                            <td class="text-end"><?= $pct($r['fill_rate']) ?></td>
                            <td class="text-end"><?= $r['cancelled'] ?></td>
                        </tr>
                    <?php endforeach ?>
                    <?php if ($rows === []) : ?>
                        <tr><td colspan="8" class="text-center text-body-secondary small py-3"><?= lang('Reports.noVendorOrders') ?></td></tr>
                    <?php endif ?>
                </tbody>
            </table>
        </div>
    </div>
    <p class="small text-body-secondary"><?= lang('Reports.vendorsHelp') ?></p>
</div>

<?= $this->endSection() ?>
