<?php
/**
 * Data export: templates and dataset cards.
 *
 * @var array<string, list<\App\Exports\Dataset>> $groups    Datasets the user may export, per group.
 * @var list<array<string, mixed>>                $templates Templates the user may use.
 * @var array<string, string>                     $titles    Dataset key => title.
 * @var int                                       $userId    Logged-in user.
 * @var bool                                      $isAdmin   App administrator (may delete any template).
 */
?>
<?= $this->extend('layouts/app_layout') ?>

<?= $this->section('title') ?><?= lang('Exports.exports') ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?= view('components/page_header', ['help' => 'exports', 'title' => lang('Exports.exports'), 'subtitle' => lang('Exports.subtitle')]) ?>

<?php if ($templates !== []) : ?>
    <div class="card shadow-sm mb-4">
        <div class="card-header bg-white fw-semibold"><i class="bi bi-bookmark-star me-1"></i><?= lang('Exports.templates') ?></div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 table-stack">
                <thead class="table-light small">
                    <tr>
                        <th><?= lang('Exports.templateName') ?></th>
                        <th><?= lang('Exports.dataset') ?></th>
                        <th><?= lang('Exports.format') ?></th>
                        <th><?= lang('Exports.owner') ?></th>
                        <th><?= lang('Exports.updated') ?></th>
                        <th class="text-end"><span class="visually-hidden"><?= lang('App.actions') ?></span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($templates as $t) : ?>
                        <tr>
                            <td>
                                <a href="<?= site_url('exports/new?template=' . (int) $t['id']) ?>" class="fw-semibold"><?= esc(up($t['name'])) ?></a>
                                <?php if ((int) $t['is_shared'] === 1) : ?>
                                    <span class="badge bg-info-subtle text-info-emphasis ms-1"><?= lang('Exports.shared') ?></span>
                                <?php endif ?>
                            </td>
                            <td><?= esc($titles[$t['dataset']] ?? $t['dataset']) ?></td>
                            <td><?= esc(strtoupper((string) $t['format'])) ?><?= $t['mode'] === 'raw' ? ' · ' . lang('Exports.modeRaw') : '' ?></td>
                            <td><?= esc(up((string) $t['creator_name'])) ?></td>
                            <td><?= esc(format_date((string) $t['updated_at'])) ?></td>
                            <td class="text-end text-nowrap">
                                <a href="<?= site_url('exports/new?template=' . (int) $t['id']) ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-sliders me-1"></i><?= lang('Exports.open') ?></a>
                                <?php if ((int) $t['created_by'] === $userId || $isAdmin) : ?>
                                    <?= view('components/delete_button', [
                                        'action'  => site_url('exports/templates/' . (int) $t['id'] . '/delete'),
                                        'label'   => '',
                                        'icon'    => 'trash',
                                        'confirm' => lang('Exports.confirmDeleteTemplate'),
                                    ]) ?>
                                <?php endif ?>
                            </td>
                        </tr>
                    <?php endforeach ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif ?>

<?php if ($groups === []) : ?>
    <div class="alert alert-info"><?= lang('Exports.noDatasets') ?></div>
<?php endif ?>

<?php foreach ($groups as $group => $datasets) : ?>
    <h2 class="h6 text-uppercase text-body-secondary mt-2 mb-2"><?= lang('Exports.group_' . $group) ?></h2>
    <div class="row g-3 mb-4">
        <?php foreach ($datasets as $dataset) : ?>
            <div class="col-12 col-md-6 col-xl-4">
                <a href="<?= site_url('exports/new?dataset=' . $dataset->key()) ?>" class="card shadow-sm h-100 text-reset text-decoration-none export-dataset-card">
                    <div class="card-body d-flex gap-3">
                        <i class="bi bi-<?= esc($dataset->icon(), 'attr') ?> fs-3 text-primary" aria-hidden="true"></i>
                        <div>
                            <div class="fw-semibold"><?= esc($dataset->title()) ?></div>
                            <div class="small text-body-secondary"><?= esc($dataset->description()) ?></div>
                        </div>
                    </div>
                </a>
            </div>
        <?php endforeach ?>
    </div>
<?php endforeach ?>

<?= $this->endSection() ?>
