<?php
/**
 * Export builder: pick fields (grouped by relation), order the columns, filter, choose format / mode, preview and
 * download (GET exports/run with the form state) or save as a template.
 *
 * @var \App\Exports\Dataset                         $dataset
 * @var array<string, list<array<string, mixed>>>    $groups   Relation key ('' = base) => allowed fields.
 * @var list<string>                                 $selected Selected field keys in column order.
 * @var array<string, array<string, mixed>>          $filters  Active filters.
 * @var string                                       $mode     readable | raw.
 * @var string                                       $format   csv | xlsx.
 * @var bool                                         $canRaw   User may export raw values.
 * @var array<string, mixed>|null                    $template Loaded template.
 * @var bool                                         $canEdit  User may update the loaded template.
 * @var string|null                                  $notice   Fields of the template that were left out.
 */

use App\Exports\Dataset;

$all        = array_merge(...array_values($groups));
$byKey      = array_column($all, null, 'key');
$filterable = array_filter($all, static fn (array $f): bool => $f['filter']);
$rows       = $filters;
$dateField  = $dataset->dateField();

if ($dateField !== null && ($byKey[$dateField]['filter'] ?? false) && ! isset($rows[$dateField]) && $template === null) {
    $rows = [$dateField => []] + $rows;
}

$title = $template !== null ? up($template['name']) : $dataset->title();
?>
<?= $this->extend('layouts/app_layout') ?>

<?= $this->section('title') ?><?= esc($title) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?= view('components/page_header', [
    'help'       => 'exports',
    'title'      => $title,
    'subtitle'   => $template !== null ? $dataset->title() . ' · ' . $dataset->description() : $dataset->description(),
    'breadcrumb' => [[lang('Exports.exports'), site_url('exports')], [$title, '']],
]) ?>

<?php if ($notice !== null) : ?>
    <div class="alert alert-warning"><i class="bi bi-info-circle me-1"></i><?= esc($notice) ?></div>
<?php endif ?>

<form id="export-form" action="<?= site_url('exports/run') ?>" method="get" hx-boost="false" data-preview-url="<?= site_url('exports/preview') ?>">
    <input type="hidden" name="dataset" value="<?= esc($dataset->key(), 'attr') ?>">

    <div class="row g-3">
        <div class="col-12 col-lg-5">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white">
                    <div class="fw-semibold mb-2"><i class="bi bi-ui-checks me-1"></i><?= lang('Exports.availableFields') ?></div>
                    <input type="search" class="form-control form-control-sm" id="export-field-search" placeholder="<?= esc(lang('Exports.searchFields'), 'attr') ?>" aria-label="<?= esc(lang('Exports.searchFields'), 'attr') ?>">
                </div>
                <div class="card-body export-field-tree">
                    <?php foreach ($groups as $rel => $fields) : ?>
                        <div class="export-field-group mb-3" data-group>
                            <div class="d-flex justify-content-between align-items-center border-bottom pb-1 mb-1">
                                <span class="small fw-semibold text-uppercase text-body-secondary"><?= esc(Dataset::relationTitle($rel === '' ? null : $rel)) ?></span>
                                <span class="small">
                                    <button type="button" class="btn btn-link btn-sm p-0" data-group-all><?= lang('Exports.selectAll') ?></button> ·
                                    <button type="button" class="btn btn-link btn-sm p-0" data-group-none><?= lang('Exports.selectNone') ?></button>
                                </span>
                            </div>
                            <?php foreach ($fields as $field) : ?>
                                <?php $id = 'fld-' . preg_replace('/[^a-z0-9]+/i', '-', $field['key']) ?>
                                <div class="form-check" data-field-item>
                                    <input class="form-check-input" type="checkbox" id="<?= $id ?>" value="<?= esc($field['key'], 'attr') ?>"
                                           data-header="<?= esc($dataset->header($field['key']), 'attr') ?>"<?= in_array($field['key'], $selected, true) ? ' checked' : '' ?>>
                                    <label class="form-check-label small" for="<?= $id ?>"><?= esc(lang($field['label'])) ?></label>
                                </div>
                            <?php endforeach ?>
                        </div>
                    <?php endforeach ?>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-7">
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <span class="fw-semibold"><i class="bi bi-layout-three-columns me-1"></i><?= lang('Exports.columns') ?> <span class="badge bg-secondary-subtle text-secondary-emphasis" id="export-column-count"><?= count($selected) ?></span></span>
                    <button type="button" class="btn btn-link btn-sm p-0" id="export-clear"><?= lang('Exports.clearColumns') ?></button>
                </div>
                <ol class="list-group list-group-flush list-group-numbered export-columns" id="export-columns">
                    <?php foreach ($selected as $key) : ?>
                        <?= view('exports/_column', ['key' => $key, 'header' => $dataset->header($key)]) ?>
                    <?php endforeach ?>
                </ol>
                <div class="card-body small text-body-secondary py-2<?= $selected === [] ? '' : ' d-none' ?>" id="export-columns-empty"><?= lang('Exports.noColumns') ?></div>
            </div>

            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold"><i class="bi bi-funnel me-1"></i><?= lang('Exports.filters') ?></div>
                <div class="card-body">
                    <div id="export-filters">
                        <?php foreach ($rows as $key => $value) : ?>
                            <?php if (isset($byKey[$key]) && $byKey[$key]['filter']) : ?>
                                <?= view('exports/_filter', ['dataset' => $dataset, 'field' => $byKey[$key], 'value' => (array) $value]) ?>
                            <?php endif ?>
                        <?php endforeach ?>
                    </div>
                    <label for="export-add-filter" class="visually-hidden"><?= lang('Exports.addFilter') ?></label>
                    <select class="form-select form-select-sm" id="export-add-filter">
                        <option value=""><?= lang('Exports.addFilter') ?>…</option>
                        <?php foreach ($groups as $rel => $fields) : ?>
                            <?php $options = array_filter($fields, static fn (array $f): bool => $f['filter']) ?>
                            <?php if ($options !== []) : ?>
                                <optgroup label="<?= esc(Dataset::relationTitle($rel === '' ? null : $rel), 'attr') ?>">
                                    <?php foreach ($options as $field) : ?>
                                        <option value="<?= esc($field['key'], 'attr') ?>"<?= isset($rows[$field['key']]) ? ' disabled' : '' ?>><?= esc(lang($field['label'])) ?></option>
                                    <?php endforeach ?>
                                </optgroup>
                            <?php endif ?>
                        <?php endforeach ?>
                    </select>
                    <p class="small text-body-secondary mb-0 mt-2"><i class="bi bi-shield-lock me-1"></i><?= lang('Exports.scopeNote') ?></p>
                </div>
            </div>

            <div class="card shadow-sm mb-3">
                <div class="card-body row g-3">
                    <fieldset class="col-12 col-sm-6">
                        <legend class="form-label small fw-semibold mb-1"><?= lang('Exports.format') ?></legend>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="format" id="fmt-xlsx" value="xlsx"<?= $format === 'xlsx' ? ' checked' : '' ?>>
                            <label class="form-check-label" for="fmt-xlsx"><i class="bi bi-file-earmark-excel me-1"></i><?= lang('Exports.formatXlsx') ?></label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="format" id="fmt-csv" value="csv"<?= $format === 'csv' ? ' checked' : '' ?>>
                            <label class="form-check-label" for="fmt-csv"><i class="bi bi-filetype-csv me-1"></i><?= lang('Exports.formatCsv') ?></label>
                        </div>
                    </fieldset>
                    <fieldset class="col-12 col-sm-6">
                        <legend class="form-label small fw-semibold mb-1"><?= lang('Exports.mode') ?></legend>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="mode" id="mode-readable" value="readable"<?= $mode === 'readable' ? ' checked' : '' ?>>
                            <label class="form-check-label" for="mode-readable"><?= lang('Exports.modeReadable') ?></label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="mode" id="mode-raw" value="raw"<?= $mode === 'raw' ? ' checked' : '' ?><?= $canRaw ? '' : ' disabled' ?>>
                            <label class="form-check-label" for="mode-raw"><?= lang('Exports.modeRaw') ?></label>
                        </div>
                        <div class="form-text"><?= lang($canRaw ? 'Exports.modeHelp' : 'Exports.modeRawDenied') ?></div>
                    </fieldset>
                </div>
            </div>

            <div class="d-flex flex-wrap gap-2 form-actions">
                <button type="submit" class="btn btn-primary" id="export-download"<?= $selected === [] ? ' disabled' : '' ?> <?= tip('exportDownload') ?>>
                    <i class="bi bi-download me-1"></i><?= lang('Exports.download') ?>
                </button>
                <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#export-template-modal">
                    <i class="bi bi-bookmark-plus me-1"></i><?= lang($template !== null && $canEdit ? 'Exports.saveTemplateEdit' : 'Exports.saveTemplate') ?>
                </button>
            </div>
        </div>
    </div>
</form>

<div class="card shadow-sm mt-3">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <span class="fw-semibold"><i class="bi bi-eye me-1"></i><?= lang('Exports.preview') ?></span>
        <span class="small text-body-secondary" id="export-count"></span>
    </div>
    <div id="export-preview" class="calc-area">
        <div class="card-body small text-body-secondary"><?= lang('Exports.previewLoading') ?></div>
    </div>
</div>

<template id="export-filter-templates">
    <?php foreach ($filterable as $field) : ?>
        <?= view('exports/_filter', ['dataset' => $dataset, 'field' => $field, 'value' => []]) ?>
    <?php endforeach ?>
</template>
<template id="export-column-template">
    <?= view('exports/_column', ['key' => '', 'header' => '']) ?>
</template>

<div class="modal fade" id="export-template-modal" tabindex="-1" aria-labelledby="export-template-title" aria-hidden="true">
    <div class="modal-dialog modal-fullscreen-sm-down">
        <form class="modal-content" method="post" action="<?= site_url('exports/templates') ?>" id="export-template-form">
            <?= csrf_field() ?>
            <input type="hidden" name="state" id="export-template-state" value="">
            <div class="modal-header">
                <h2 class="modal-title h5" id="export-template-title"><?= lang('Exports.saveTemplate') ?></h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= esc(lang('App.close'), 'attr') ?>"></button>
            </div>
            <div class="modal-body">
                <label for="export-template-name" class="form-label"><?= lang('Exports.templateName') ?></label>
                <input type="text" class="form-control text-uppercase" id="export-template-name" name="name" maxlength="120" required
                       value="<?= esc($template !== null ? up($template['name']) : '', 'attr') ?>">
                <div class="form-check form-switch mt-3">
                    <input type="hidden" name="is_shared" value="0">
                    <input class="form-check-input" type="checkbox" role="switch" id="export-template-shared" name="is_shared" value="1"<?= $template !== null && (int) $template['is_shared'] === 1 ? ' checked' : '' ?>>
                    <label class="form-check-label" for="export-template-shared"><?= lang('Exports.shareTemplate') ?></label>
                </div>
                <div class="form-text"><?= lang('Exports.shareHelp') ?></div>
            </div>
            <div class="modal-footer">
                <?php if ($template !== null && $canEdit) : ?>
                    <button type="submit" class="btn btn-outline-primary" formaction="<?= site_url('exports/templates') ?>"><?= lang('Exports.saveAsNew') ?></button>
                    <button type="submit" class="btn btn-primary" formaction="<?= site_url('exports/templates/' . (int) $template['id']) ?>"><?= lang('Exports.updateTemplate') ?></button>
                <?php else : ?>
                    <button type="submit" class="btn btn-primary"><?= lang('App.save') ?></button>
                <?php endif ?>
            </div>
        </form>
    </div>
</div>

<?= $this->endSection() ?>

<?= $this->section('pageScripts') ?>
<script src="<?= asset_url('assets/js/export-builder.js') ?>"></script>
<?= $this->endSection() ?>
