<?php
/**
 * Page header with optional breadcrumb, subtitle and action buttons.
 *
 * @var string                                   $title
 * @var string|null                              $subtitle
 * @var list<array{0: string, 1: string}>|null   $breadcrumb [label, url] pairs (last one = current page, url ignored)
 * @var string|null                              $actions    Pre-rendered HTML for the right side.
 * @var string|null                              $help       Help topic (Config\Help): "?" button opening the guide in the side panel.
 */
$breadcrumb ??= [];
$help     = ! empty($help) && isset(\App\Services\HelpGuide::forCurrentUser()[$help]) ? $help : null;
?>
<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
    <div>
        <?php if ($breadcrumb !== []) : ?>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb small mb-1">
                    <?php foreach ($breadcrumb as $i => [$label, $url]) : ?>
                        <?php if ($i === array_key_last($breadcrumb)) : ?>
                            <li class="breadcrumb-item active" aria-current="page"><?= esc($label) ?></li>
                        <?php else : ?>
                            <li class="breadcrumb-item"><a href="<?= esc($url, 'attr') ?>"><?= esc($label) ?></a></li>
                        <?php endif ?>
                    <?php endforeach ?>
                </ol>
            </nav>
        <?php endif ?>
        <h1 class="h4 mb-0 d-flex align-items-center gap-2"><?= esc($title) ?>
            <?php if ($help !== null) : ?>
                <a href="<?= site_url('help/' . $help) ?>" class="btn btn-sm btn-outline-secondary rounded-circle btn-help" data-help-topic="<?= esc($help, 'attr') ?>"
                   aria-label="<?= esc(lang('Help.openGuide', [lang('Help.topic_' . $help)]), 'attr') ?>" <?= tip('helpButton') ?>><i class="bi bi-question-lg" aria-hidden="true"></i></a>
            <?php endif ?>
        </h1>
        <?php if (! empty($subtitle)) : ?>
            <div class="text-body-secondary small mt-1"><?= esc($subtitle) ?></div>
        <?php endif ?>
    </div>
    <?php if (! empty($actions)) : ?>
        <div class="d-flex flex-wrap gap-2"><?= $actions ?></div>
    <?php endif ?>
</div>
