<?php
/**
 * @var list<array<string, mixed>> $items Latest notifications (with 'text').
 */
?>
<?= $this->extend('layouts/app_layout') ?>

<?= $this->section('title') ?><?= lang('Notifications.title') ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?php
$hasUnread = array_filter($items, static fn (array $n): bool => $n['read_at'] === null) !== [];
$actions   = $hasUnread ? '<form method="post" action="' . site_url('notifications/read-all') . '" class="m-0">' . csrf_field()
    . '<button type="submit" class="btn btn-outline-primary"><i class="bi bi-check2-all me-1"></i>' . esc(lang('Notifications.markAllRead')) . '</button></form>' : '';
?>
<?= view('components/page_header', ['title' => lang('Notifications.title'), 'subtitle' => lang('Notifications.subtitle'), 'actions' => $actions]) ?>

<div class="card shadow-sm">
    <div class="list-group list-group-flush">
        <?php foreach ($items as $n) : ?>
            <a href="<?= site_url('notifications/' . $n['id']) ?>" class="list-group-item list-group-item-action py-3<?= $n['read_at'] === null ? ' fw-semibold' : ' text-body-secondary' ?>">
                <div class="d-flex justify-content-between gap-3">
                    <span><?= $n['read_at'] === null ? '<span class="badge bg-danger me-2">' . esc(lang('Notifications.new')) . '</span>' : '' ?><?= esc($n['text']) ?></span>
                    <span class="small text-nowrap fw-normal"><?= esc(format_date($n['created_at'])) ?> <?= esc(substr((string) $n['created_at'], 11, 5)) ?></span>
                </div>
            </a>
        <?php endforeach ?>
        <?php if ($items === []) : ?>
            <div class="list-group-item text-center text-body-secondary py-4"><i class="bi bi-bell-slash fs-3 d-block mb-1"></i><?= lang('Notifications.empty') ?></div>
        <?php endif ?>
    </div>
</div>

<?= $this->endSection() ?>
