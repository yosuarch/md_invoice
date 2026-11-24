<?php
/**
 * @var array<string, mixed> $vendor Empty on create.
 * @var array<int, string>   $terms  Payment terms.
 * @var bool|null            $inUse
 * @var array<string, list<array{code: string, name: string}>> $regions Address dropdown options (RegionModel::formOptions()).
 */
$isEdit = $vendor !== [];
$title  = $isEdit ? lang('Vendors.edit') : lang('Vendors.add');
$action = $isEdit ? site_url('vendors/' . $vendor['id']) : site_url('vendors');
$text   = static fn (string $name, string $label, int $max, string $type = 'text', bool $upper = false, string $col = 'col-12 col-md-6', bool $required = false) =>
    '<div class="' . $col . '"><label for="' . $name . '" class="form-label">' . esc($label) . ($required ? ' <span class="text-danger">*</span>' : '') . '</label>'
    . '<input type="' . $type . '" class="form-control' . ($upper ? ' text-uppercase' : '') . invalid($name) . '" id="' . $name . '" name="' . $name . '" maxlength="' . $max . '"'
    . ($required ? ' required' : '') . ' value="' . esc(form_value($name, $vendor)) . '">' . field_error($name) . '</div>';
?>
<?= $this->extend('layouts/app_layout') ?>

<?= $this->section('title') ?><?= esc($title) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?= view('components/page_header', ['help' => 'purchasing', 
    'title'      => $title,
    'breadcrumb' => [[lang('Vendors.title'), site_url('vendors')], [$isEdit ? up($vendor['vd_name']) : lang('App.add'), '']],
]) ?>

<form action="<?= $action ?>" method="post" novalidate>
    <?= csrf_field() ?>
    <div class="card shadow-sm mb-3" style="max-width: 960px">
        <div class="card-body row g-3">
            <?= $text('vd_name', lang('Vendors.name'), 150, 'text', true, 'col-12 col-md-8', true) ?>
            <?= $text('npwp', lang('Vendors.npwp'), 32, 'text', false, 'col-12 col-md-4') ?>
            <div class="col-12">
                <input type="hidden" name="is_pkp" value="0">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" role="switch" id="is_pkp" name="is_pkp" value="1"<?= form_checked('is_pkp', $vendor) ?>>
                    <label class="form-check-label" for="is_pkp"><?= lang('Vendors.isPkp') ?></label>
                </div>
                <div class="form-text"><?= lang('Vendors.isPkpHelp') ?></div>
            </div>
            <div class="col-12">
                <label for="address" class="form-label"><?= lang('Vendors.address') ?></label>
                <textarea class="form-control text-uppercase<?= invalid('address') ?>" id="address" name="address" rows="2" maxlength="1000"><?= esc(form_value('address', $vendor)) ?></textarea>
                <?= field_error('address') ?>
            </div>
            <?= view('components/region_selects', ['record' => $vendor, 'regions' => $regions, 'colClass' => 'col-12 col-md-4']) ?>
            <?= $text('contact_name', lang('Vendors.contact'), 128, 'text', true, 'col-12 col-md-4') ?>
            <div class="col-12 col-md-4">
                <label for="phone" class="form-label"><?= lang('Vendors.phone') ?></label>
                <input type="tel" class="form-control<?= invalid('phone') ?>" id="phone" name="phone" maxlength="32" value="<?= esc(form_value('phone', $vendor)) ?>">
                <?= field_error('phone') ?>
                <input type="hidden" name="whatsapp" value="0">
                <div class="form-check mt-1">
                    <input class="form-check-input" type="checkbox" id="whatsapp" name="whatsapp" value="1"<?= form_checked('whatsapp', $vendor, true) ?>>
                    <label class="form-check-label small" for="whatsapp"><i class="bi bi-whatsapp text-success me-1"></i><?= lang('Vendors.whatsapp') ?></label>
                </div>
            </div>
            <?= $text('email', lang('Vendors.email'), 255, 'email', false, 'col-12 col-md-4') ?>
        </div>
    </div>
    <div class="card shadow-sm mb-3" style="max-width: 960px">
        <div class="card-header bg-white fw-semibold"><?= lang('Vendors.paymentData') ?></div>
        <div class="card-body row g-3">
            <?= $text('bank_name', lang('Vendors.bankName'), 64, 'text', true, 'col-12 col-md-4') ?>
            <?= $text('bank_account_number', lang('Vendors.bankAccountNumber'), 32, 'text', false, 'col-12 col-md-4') ?>
            <?= $text('bank_account_name', lang('Vendors.bankAccountName'), 128, 'text', true, 'col-12 col-md-4') ?>
            <div class="col-12 col-md-6">
                <label for="payment_term_id" class="form-label"><?= lang('Vendors.paymentTerms') ?></label>
                <select class="form-select<?= invalid('payment_term_id') ?>" id="payment_term_id" name="payment_term_id">
                    <option value=""><?= lang('App.select') ?></option>
                    <?php foreach ($terms as $id => $label) : ?>
                        <option value="<?= $id ?>"<?= form_value('payment_term_id', $vendor) === (string) $id ? ' selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach ?>
                </select>
                <?= field_error('payment_term_id') ?>
            </div>
            <div class="col-12">
                <label for="note" class="form-label"><?= lang('Vendors.note') ?></label>
                <textarea class="form-control<?= invalid('note') ?>" id="note" name="note" rows="2" maxlength="5000"><?= esc(form_value('note', $vendor)) ?></textarea>
                <?= field_error('note') ?>
            </div>
            <div class="col-12">
                <input type="hidden" name="is_active" value="0">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1"<?= form_checked('is_active', $vendor, true) ?>>
                    <label class="form-check-label" for="is_active"><?= lang('Vendors.activeHelp') ?></label>
                </div>
            </div>
        </div>
    </div>
    <div class="d-flex gap-2 mb-3">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i><?= lang('App.save') ?></button>
        <a href="<?= $isEdit ? site_url('vendors/' . $vendor['id']) : site_url('vendors') ?>" class="btn btn-outline-secondary"><?= lang('App.cancel') ?></a>
    </div>
</form>
<?php if ($isEdit && empty($inUse)) : ?>
    <?= view('components/delete_button', [
        'action'  => site_url('vendors/' . $vendor['id'] . '/delete'),
        'label'   => lang('Vendors.delete'),
        'icon'    => 'trash',
        'confirm' => lang('Vendors.deleteConfirm', [up($vendor['vd_name'])]),
    ]) ?>
<?php endif ?>

<?= $this->endSection() ?>
