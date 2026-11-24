<?php
/**
 * @var list<array<string, mixed>> $vendors
 * @var \CodeIgniter\Pager\Pager   $pager
 * @var string                     $search
 * @var string                     $status
 */
$canManage = user_can('vendors.manage');
?>
<?= $this->extend('layouts/app_layout') ?>

<?= $this->section('title') ?><?= lang('Vendors.title') ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?= view('components/page_header', ['help' => 'purchasing', 
    'title'    => lang('Vendors.title'),
    'subtitle' => lang('Vendors.subtitle'),
    'actions'  => $canManage ? '<a href="' . site_url('vendors/new') . '" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>' . esc(lang('Vendors.add')) . '</a>' : '',
]) ?>

<form method="get" class="card shadow-sm mb-3" data-live-filter>
    <div class="card-body row g-2 align-items-end">
        <div class="col-12 col-md-6">
            <label for="q" class="form-label small mb-1"><?= lang('App.search') ?></label>
            <input type="search" class="form-control" id="q" name="q" value="<?= esc($search) ?>" placeholder="<?= esc(lang('Vendors.searchHint'), 'attr') ?>">
        </div>
        <div class="col-6 col-md-3">
            <label for="status" class="form-label small mb-1"><?= lang('App.status') ?></label>
            <select class="form-select" id="status" name="status">
                <option value=""><?= lang('App.all') ?></option>
                <option value="active"<?= $status === 'active' ? ' selected' : '' ?>><?= lang('App.active') ?></option>
                <option value="inactive"<?= $status === 'inactive' ? ' selected' : '' ?>><?= lang('App.inactive') ?></option>
            </select>
        </div>
        <div class="col-6 col-md-3 d-flex gap-2">
            <button type="submit" class="btn btn-outline-primary flex-grow-1"><i class="bi bi-search me-1"></i><?= lang('App.filter') ?></button>
            <?php if ($search !== '' || $status !== '') : ?>
                <a href="<?= site_url('vendors') ?>" class="btn btn-outline-secondary" title="<?= esc(lang('App.clearFilters'), 'attr') ?>"><i class="bi bi-x-lg"></i></a>
            <?php endif ?>
        </div>
    </div>
</form>

<div class="card shadow-sm" id="list-results">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 table-stack">
            <thead class="table-dark">
                <tr>
                    <th><?= lang('Vendors.name') ?></th>
                    <th><?= lang('Vendors.npwp') ?></th>
                    <th><?= lang('Vendors.phone') ?></th>
                    <th><?= lang('Vendors.city') ?></th>
                    <th class="text-end"><?= lang('Vendors.orders') ?></th>
                    <th><?= lang('App.status') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($vendors as $v) : ?>
                    <tr>
                        <td>
                            <a href="<?= site_url('vendors/' . $v['id']) ?>" class="fw-semibold text-reset text-decoration-none"><?= esc(up($v['vd_name'])) ?></a>
                            <?php if ($v['is_pkp']) : ?> <span class="badge bg-info-subtle text-info-emphasis border">PKP</span><?php endif ?>
                            <?php if (! empty($v['contact_name'])) : ?><div class="small text-body-secondary"><?= esc(up($v['contact_name'])) ?></div><?php endif ?>
                        </td>
                        <td class="small font-monospace"><?= esc($v['npwp'] ?? '-') ?></td>
                        <td class="small"><?= esc($v['phone'] ?? '-') ?></td>
                        <td class="small"><?= esc(up((string) ($v['city'] ?? '')) ?: '-') ?></td>
                        <td class="text-end"><?= (int) $v['po_count'] ?></td>
                        <td><?= active_badge($v['is_active']) ?></td>
                    </tr>
                <?php endforeach ?>
                <?php if ($vendors === []) : ?>
                    <tr><td colspan="6" class="text-center text-body-secondary py-4"><i class="bi bi-shop fs-3 d-block mb-1"></i><?= $search !== '' || $status !== '' ? lang('Vendors.noMatch') : lang('Vendors.noneYet') ?></td></tr>
                <?php endif ?>
            </tbody>
        </table>
    </div>
    <?php if ($pager->getPageCount() > 1) : ?>
        <div class="card-footer bg-white"><?= $pager->links('default', 'bootstrap') ?></div>
    <?php endif ?>
</div>

<?= $this->endSection() ?>
