<?php
/**
 * Contract form: party (customer / vendor / other) and terms. Draft = everything; approved / active = only notes,
 * sales rep and signatories (value, end date and prices by addendum).
 *
 * @var array<string, mixed>      $contract Contract (or defaults).
 * @var array<string, mixed>|null $customer Selected school.
 * @var array<int, string>        $vendors  Active vendors (+ the chosen one).
 * @var array<int, string>        $scopes
 * @var array<int, string>        $funding  Funding sources.
 * @var array<int, string>        $reps
 * @var list<string>              $state    Funding codes that are state money.
 */

use App\Models\ContractModel;

$isEdit  = isset($contract['id']);
$active  = ($contract['status'] ?? 'DRAFT') !== 'DRAFT';
$party   = (string) (old('party_type') ?? $contract['party_type'] ?? 'CUSTOMER');
$title   = $isEdit ? lang('Contracts.edit', [ContractModel::displayNumber($contract)]) : lang('Contracts.new');
$action  = $isEdit ? site_url('contracts/' . $contract['id']) : site_url('contracts');
$lock    = $active ? ' disabled' : '';
$codes   = array_column((new \App\Models\FundingSourceModel())->findAll(), 'code', 'id');
$text    = static fn (string $name, string $label, int $max, string $col = 'col-12 col-md-6', bool $upper = false, bool $required = false, string $type = 'text', bool $disabled = false) =>
    '<div class="' . $col . '"><label for="' . $name . '" class="form-label">' . esc($label) . ($required ? ' <span class="text-danger">*</span>' : '') . '</label>'
    . '<input type="' . $type . '" class="form-control' . ($upper ? ' text-uppercase' : '') . invalid($name) . '" id="' . $name . '" name="' . $name . '"'
    . ($type === 'text' ? ' maxlength="' . $max . '"' : '') . ($required ? ' required' : '') . ($disabled ? ' disabled' : '') . ' value="' . esc(form_value($name, $contract)) . '">' . field_error($name) . '</div>';
?>
<?= $this->extend('layouts/app_layout') ?>

<?= $this->section('title') ?><?= esc($title) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?= view('components/page_header', ['help' => 'contracts', 'title' => $title, 'breadcrumb' => [[lang('Contracts.title'), site_url('contracts')], [$title, '']]]) ?>

<?php if ($active) : ?><div class="alert alert-info small"><?= lang('Contracts.activeEditInfo') ?></div><?php endif ?>

<form action="<?= $action ?>" method="post" novalidate id="contract-form" data-customers-url="<?= site_url('api/customers') ?>">
    <?= csrf_field() ?>
    <div class="card shadow-sm mb-3" style="max-width: 1000px">
        <div class="card-header bg-white fw-semibold"><?= lang('Contracts.sectionContract') ?></div>
        <div class="card-body row g-3">
            <div class="col-12">
                <span class="form-label d-block"><?= lang('Contracts.party') ?></span>
                <div class="btn-group" role="group" aria-label="<?= esc(lang('Contracts.party'), 'attr') ?>">
                    <?php foreach (ContractModel::PARTIES as $p) : ?>
                        <input type="radio" class="btn-check" name="party_type" id="party_<?= $p ?>" value="<?= $p ?>"<?= $party === $p ? ' checked' : '' ?><?= $isEdit && $active ? ' disabled' : '' ?>>
                        <label class="btn btn-outline-primary" for="party_<?= $p ?>"><?= esc(code_label('contractParty', $p)) ?></label>
                    <?php endforeach ?>
                </div>
                <?php if ($isEdit && $active) : ?><input type="hidden" name="party_type" value="<?= esc($party) ?>"><?php endif ?>
                <div class="form-text"><?= lang('Contracts.partyHelp') ?></div>
            </div>
            <div class="col-12 col-md-6" data-party="CUSTOMER">
                <label for="customer_search" class="form-label"><?= lang('App.customer') ?> <span class="text-danger">*</span></label>
                <input type="hidden" id="customer_id" name="customer_id" value="<?= (int) ($customer['id'] ?? 0) ?: '' ?>" data-school-status="<?= esc((string) ($customer['school_status'] ?? ''), 'attr') ?>">
                <input type="text" class="form-control text-uppercase<?= invalid('customer_id') ?>" id="customer_search" autocomplete="off"<?= $active ? ' disabled' : '' ?>
                       placeholder="<?= esc(lang('Tasks.schoolHint'), 'attr') ?>" value="<?= esc($customer !== null ? up($customer['cl_organization_name']) : '') ?>">
                <?= field_error('customer_id') ?>
            </div>
            <div class="col-12 col-md-6" data-party="VENDOR">
                <label for="vendor_id" class="form-label"><?= lang('Purchases.vendor') ?> <span class="text-danger">*</span></label>
                <select class="form-select<?= invalid('vendor_id') ?>" id="vendor_id" name="vendor_id"<?= $lock ?>>
                    <option value=""><?= lang('App.select') ?></option>
                    <?php foreach ($vendors as $id => $name) : ?><option value="<?= $id ?>"<?= form_value('vendor_id', $contract) === (string) $id ? ' selected' : '' ?>><?= esc($name) ?></option><?php endforeach ?>
                </select>
                <?= field_error('vendor_id') ?>
            </div>
            <div class="col-12" data-party="OTHER">
                <div class="row g-3">
                    <?= $text('party_name', lang('Contracts.partyName'), 150, 'col-12 col-md-6', true, true, 'text', $active) ?>
                    <?= $text('party_representative', lang('Contracts.partyRepresentative'), 128, 'col-12 col-md-3', true, false, 'text', $active) ?>
                    <?= $text('party_tax_id', 'NPWP', 32, 'col-12 col-md-3', false, false, 'text', $active) ?>
                    <div class="col-12">
                        <label for="party_address" class="form-label"><?= lang('Contracts.partyAddress') ?></label>
                        <textarea class="form-control text-uppercase" id="party_address" name="party_address" rows="2" maxlength="1000"<?= $lock ?>><?= esc(form_value('party_address', $contract)) ?></textarea>
                    </div>
                </div>
            </div>
            <?= $text('title', lang('Contracts.titleField'), 200, 'col-12 col-md-6', true, true, 'text', $active) ?>
            <div class="col-6 col-md-3">
                <label for="scope_id" class="form-label"><?= lang('Contracts.scope') ?></label>
                <select class="form-select" id="scope_id" name="scope_id"<?= $lock ?>>
                    <option value=""><?= lang('App.select') ?></option>
                    <?php foreach ($scopes as $id => $name) : ?><option value="<?= $id ?>"<?= form_value('scope_id', $contract) === (string) $id ? ' selected' : '' ?>><?= esc($name) ?></option><?php endforeach ?>
                </select>
            </div>
            <div class="col-6 col-md-3">
                <label for="budget_ceiling" class="form-label"><?= lang('Contracts.valueOptional') ?></label>
                <input type="number" class="form-control<?= invalid('budget_ceiling') ?>" id="budget_ceiling" name="budget_ceiling" min="0" step="0.01" value="<?= esc(form_value('budget_ceiling', $contract)) ?>"<?= $lock ?>>
                <?= field_error('budget_ceiling') ?>
                <div class="form-text"><?= lang('Contracts.valueHelp') ?></div>
            </div>
            <div class="col-12 col-md-4" data-party="CUSTOMER">
                <label for="funding_source_id" class="form-label"><?= lang('Contracts.funding') ?></label>
                <select class="form-select<?= invalid('funding_source_id') ?>" id="funding_source_id" name="funding_source_id"<?= $lock ?>>
                    <option value="" data-state="0"><?= lang('Proposals.noneOption') ?></option>
                    <?php foreach ($funding as $id => $name) : ?>
                        <option value="<?= $id ?>" data-state="<?= in_array($codes[$id] ?? '', $state, true) ? 1 : 0 ?>"<?= form_value('funding_source_id', $contract) === (string) $id ? ' selected' : '' ?>><?= esc($name) ?></option>
                    <?php endforeach ?>
                </select>
                <?= field_error('funding_source_id') ?>
            </div>
            <?= $text('budget_reference', lang('Contracts.budgetReference'), 64, 'col-12 col-md-4', false, false, 'text', $active) ?>
            <?php // Procurement fields and the state-money note only matter for customers (data-party). ?>
            <?= $text('start_date', lang('Contracts.startDate'), 10, 'col-6 col-md-2', false, true, 'date', $active) ?>
            <?= $text('end_date', lang('Contracts.endDate'), 10, 'col-6 col-md-2', false, true, 'date', $active) ?>
            <div class="col-12" data-state-note hidden>
                <div class="alert alert-warning small mb-0"><i class="bi bi-shield-exclamation me-1"></i><?= lang('Contracts.stateNote') ?></div>
            </div>
            <div class="col-12" data-party="CUSTOMER">
                <div class="row g-3">
                    <?= $text('procurement_reference', lang('Contracts.procurementReference'), 128, 'col-12 col-md-8', false, false, 'text', $active) ?>
                    <?= $text('procurement_date', lang('Contracts.procurementDate'), 10, 'col-6 col-md-4', false, false, 'date', $active) ?>
                </div>
            </div>
            <div class="col-12">
                <input type="hidden" name="exclusive" value="0">
                <div class="form-check form-switch">
                    <input class="form-check-input<?= invalid('exclusive') ?>" type="checkbox" role="switch" id="exclusive" name="exclusive" value="1"<?= form_checked('exclusive', $contract) ?><?= $lock ?>>
                    <label class="form-check-label" for="exclusive"><?= lang('Contracts.exclusive') ?></label>
                </div>
                <div class="form-text"><?= lang('Contracts.exclusiveHelp') ?></div>
                <?= field_error('exclusive') ?>
            </div>
        </div>
    </div>

    <div class="card shadow-sm mb-3" style="max-width: 1000px">
        <div class="card-header bg-white fw-semibold"><?= lang('Contracts.sectionSignatories') ?></div>
        <div class="card-body row g-3">
            <?= $text('client_signatory_name', lang('Contracts.partySignatory'), 128, 'col-12 col-md-5', true) ?>
            <?= $text('client_signatory_position', lang('Contracts.position'), 64, 'col-12 col-md-4', true) ?>
            <?= $text('client_signatory_nip', 'NIP', 32, 'col-12 col-md-3') ?>
            <?= $text('store_signatory_name', lang('Contracts.storeSignatory'), 128, 'col-12 col-md-5', true) ?>
            <?= $text('store_signatory_position', lang('Contracts.position'), 64, 'col-12 col-md-4', true) ?>
            <?= $text('contract_date', lang('Contracts.contractDate'), 10, 'col-12 col-md-3', false, false, 'date', $active) ?>
            <div class="col-12 col-md-6">
                <label for="sales_rep_id" class="form-label"><?= lang('Proposals.salesRep') ?></label>
                <select class="form-select" id="sales_rep_id" name="sales_rep_id">
                    <option value=""><?= lang('Proposals.noneOption') ?></option>
                    <?php foreach ($reps as $id => $name) : ?><option value="<?= $id ?>"<?= form_value('sales_rep_id', $contract) === (string) $id ? ' selected' : '' ?>><?= esc($name) ?></option><?php endforeach ?>
                </select>
            </div>
            <div class="col-12">
                <label for="terms" class="form-label"><?= lang('Contracts.terms') ?></label>
                <textarea class="form-control" id="terms" name="terms" rows="5" maxlength="10000"<?= $lock ?>><?= esc(form_value('terms', $contract)) ?></textarea>
                <div class="form-text"><?= lang('Contracts.termsHelp') ?></div>
            </div>
            <div class="col-12">
                <label for="notes" class="form-label"><?= lang('Contracts.notes') ?></label>
                <textarea class="form-control" id="notes" name="notes" rows="2" maxlength="5000"><?= esc(form_value('notes', $contract)) ?></textarea>
            </div>
        </div>
        <div class="card-footer bg-white d-flex gap-2">
            <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i><?= lang('App.save') ?></button>
            <a href="<?= site_url($isEdit ? 'contracts/' . $contract['id'] : 'contracts') ?>" class="btn btn-outline-secondary"><?= lang('App.cancel') ?></a>
        </div>
    </div>
</form>

<?= $this->endSection() ?>

<?= $this->section('pageScripts') ?>
<script src="<?= asset_url('assets/js/contract-form.js') ?>"></script>
<?= $this->endSection() ?>
