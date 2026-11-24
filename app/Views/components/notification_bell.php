<?php
/**
 * Notification bell in the top bar: unread count and the latest notifications (App\Services\NotificationService).
 */
$notificationService = new \App\Services\NotificationService();
$notificationUser    = (int) auth()->id();
$unread              = $notificationService->unreadCount($notificationUser);
$latest              = $notificationService->latest($notificationUser, 8);
?>
<div class="dropdown me-2">
    <button class="btn btn-sm btn-outline-secondary position-relative notification-bell" type="button" data-bs-toggle="dropdown" aria-expanded="false"
            aria-label="<?= esc(lang('Notifications.title') . ($unread > 0 ? ' (' . $unread . ')' : ''), 'attr') ?>">
        <i class="bi bi-bell<?= $unread > 0 ? '-fill' : '' ?>"></i>
        <?php if ($unread > 0) : ?>
            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger"><?= $unread > 99 ? '99+' : $unread ?></span>
        <?php endif ?>
    </button>
    <div class="dropdown-menu dropdown-menu-end shadow notification-menu p-0">
        <div class="px-3 py-2 border-bottom fw-semibold small"><?= lang('Notifications.title') ?></div>
        <?php if ($latest === []) : ?>
            <div class="px-3 py-3 small text-body-secondary"><?= lang('Notifications.empty') ?></div>
        <?php endif ?>
        <?php foreach ($latest as $n) : ?>
            <a class="dropdown-item small text-wrap py-2<?= $n['read_at'] === null ? ' fw-semibold' : ' text-body-secondary' ?>" href="<?= site_url('notifications/' . $n['id']) ?>">
                <?= $n['read_at'] === null ? '<i class="bi bi-dot text-danger"></i>' : '' ?><?= esc($n['text']) ?>
                <div class="small text-body-secondary fw-normal"><?= esc(format_date($n['created_at'])) ?> <?= esc(substr((string) $n['created_at'], 11, 5)) ?></div>
            </a>
        <?php endforeach ?>
        <div class="d-flex justify-content-between align-items-center px-3 py-2 border-top">
            <a href="<?= site_url('notifications') ?>" class="small"><?= lang('Notifications.all') ?></a>
            <?php if ($unread > 0) : ?>
                <form method="post" action="<?= site_url('notifications/read-all') ?>" class="m-0">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-link btn-sm p-0"><?= lang('Notifications.markAllRead') ?></button>
                </form>
            <?php endif ?>
        </div>
    </div>
</div>
