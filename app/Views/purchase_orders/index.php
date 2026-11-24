<?php
/**
 * @var list<array<string, mixed>> $orders
 * @var \CodeIgniter\Pager\Pager   $pager
 * @var array<string, string>      $filters
 * @var array<int, string>         $vendors
 */
?>
<?= $this->extend('layouts/app_layout') ?>

<?= $this->section('title') ?><?= lang('Purchases.title') ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?= view('components/page_header', ['help' => 'purchasing', 
    'title'    => lang('Purchases.title'),
    'subtitle' => lang('Purchases.subtitle'),
    'actions'  => user_can('purchases.manage') ? '<a href="' . site_url('purchase-orders/new') . '" class="btn btn-primary"><i class="bi bi-cart-plus me-1"></i>' . esc(lang('Purchases.new')) . '</a>' : '',
]) ?>

<form method="get" class="card shadow-sm mb-3" data-live-filter>
    <div class="card-body row g-2 align-items-end">
        <div class="col-12 col-md-4">
            <label for="q" class="form-label small mb-1"><?= lang('App.search') ?></label>
            <input type="search" class="form-control" id="q" name="q" value="<?= esc($filters['q']) ?>" placeholder="<?= esc(lang('Purchases.searchHint'), 'attr') ?>">
        </div>
        <div class="col-6 col-md-3">
            <label for="vendor" class="form-label small mb-1"><?= lang('Purchases.vendor') ?></label>
            <select class="form-select" id="vendor" name="vendor">
                <option value=""><?= lang('App.all') ?></option>
                <?php foreach ($vendors as $id => $name) : ?>
                    <option value="<?= $id ?>"<?= $filters['vendor'] === (string) $id ? ' selected' : '' ?>><?= esc($name) ?></option>
                <?php endforeach ?>
            </select>
        </div>
        <div class="col-6 col-md-3">
            <label for="status" class="form-label small mb-1"><?= lang('App.status') ?></label>
            <select class="form-select" id="status" name="status">
                <option value=""><?= lang('App.all') ?></option>
                <option value="open"<?= $filters['status'] === 'open' ? ' selected' : '' ?>><?= lang('Purchases.statusOpen') ?></option>
                <option value="awaiting"<?= $filters['status'] === 'awaiting' ? ' selected' : '' ?>><?= lang('Purchases.statusAwaiting') ?></option>
                <option value="late"<?= $filters['status'] === 'late' ? ' selected' : '' ?>><?= lang('Purchases.statusLate') ?></option>
                <?php foreach (\App\Models\PurchaseOrderModel::STATUSES as $s) : ?>
                    <option value="<?= $s ?>"<?= $filters['status'] === $s ? ' selected' : '' ?>><?= esc(code_label('poStatus', $s)) ?></option>
                <?php endforeach ?>
            </select>
        </div>
        <div class="col-12 col-md-2 d-flex gap-2">
            <button type="submit" class="btn btn-outline-primary flex-grow-1"><i class="bi bi-search me-1"></i><?= lang('App.filter') ?></button>
            <?php if (implode('', $filters) !== '') : ?>
                <a href="<?= site_url('purchase-orders') ?>" class="btn btn-outline-secondary" title="<?= esc(lang('App.clearFilters'), 'attr') ?>"><i class="bi bi-x-lg"></i></a>
            <?php endif ?>
        </div>
    </div>
</form>

<div class="card shadow-sm" id="list-results">
    <?= view('purchase_orders/_table', ['orders' => $orders]) ?>
    <?php if ($pager->getPageCount() > 1) : ?>
        <div class="card-footer bg-white"><?= $pager->links('default', 'bootstrap') ?></div>
    <?php endif ?>
</div>

<?= $this->endSection() ?>
