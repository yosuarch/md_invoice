<?php
/**
 * One help guide as a page: contents, the guide, related pages and the other guides.
 *
 * @var string                              $topic
 * @var array<string, mixed>                $meta     Config\Help topic.
 * @var string                              $body     Rendered guide.
 * @var list<array{id: string, title: string}> $contents
 * @var array<string, array<string, mixed>> $topics   Visible topics.
 */
$title = lang('Help.topic_' . $topic);
?>
<?= $this->extend('layouts/app_layout') ?>

<?= $this->section('title') ?><?= esc($title) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?= view('components/page_header', [
    'title'      => $title,
    'subtitle'   => lang('Help.summary_' . $topic),
    'breadcrumb' => [[lang('Help.title'), site_url('help')], [$title, '']],
]) ?>

<div class="row g-4">
    <div class="col-12 col-lg-8">
        <article class="card shadow-sm"><div class="card-body help-content"><?= $body ?></div></article>
    </div>
    <div class="col-12 col-lg-4">
        <?php if (count($contents) > 1) : ?>
            <nav class="card shadow-sm mb-3" aria-label="<?= esc(lang('Help.contents'), 'attr') ?>">
                <div class="card-header bg-white fw-semibold"><?= lang('Help.contents') ?></div>
                <div class="list-group list-group-flush small">
                    <?php foreach ($contents as $h) : ?><a class="list-group-item list-group-item-action" href="#<?= esc($h['id'], 'attr') ?>" hx-boost="false"><?= esc($h['title']) ?></a><?php endforeach ?>
                </div>
            </nav>
        <?php endif ?>
        <?php $pages = array_filter($meta['pages'], static fn (array $p): bool => ! isset($p[2]) || user_can($p[2])) ?>
        <?php if ($pages !== []) : ?>
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold"><?= lang('Help.relatedPages') ?></div>
                <div class="list-group list-group-flush small">
                    <?php foreach ($pages as $p) : ?><a class="list-group-item list-group-item-action" href="<?= site_url($p[0]) ?>"><?= lang($p[1]) ?> <i class="bi bi-arrow-right-short" aria-hidden="true"></i></a><?php endforeach ?>
                </div>
            </div>
        <?php endif ?>
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-semibold"><?= lang('Help.otherGuides') ?></div>
            <div class="list-group list-group-flush small">
                <?php foreach ($topics as $key => $t) : ?>
                    <?php if ($key === $topic) continue ?>
                    <a class="list-group-item list-group-item-action" href="<?= site_url('help/' . $key) ?>"><i class="bi bi-<?= esc($t['icon'], 'attr') ?> me-2" aria-hidden="true"></i><?= lang('Help.topic_' . $key) ?></a>
                <?php endforeach ?>
            </div>
        </div>
    </div>
</div>

<?= $this->endSection() ?>
