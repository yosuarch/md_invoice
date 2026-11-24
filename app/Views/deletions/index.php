<?php
/**
 * Deletion requests: pending (approve / reject / withdraw), decided, trash (restore).
 *
 * @var string                     $tab      pending | decided | trash
 * @var list<array<string, mixed>> $requests DeletionRequestModel::withUsers() rows.
 * @var \CodeIgniter\Pager\Pager   $pager
 * @var int                        $pending  Number of pending requests.
 * @var int                        $userId   Current user.
 */

use App\Services\DeletionService;

$canApprove = user_can('records.delete_approve');
$canRequest = user_can('records.delete_request');
$who        = static fn (?string $name, ?string $username): string => $name ? up($name) : (string) ($username ?? '-');
$badge      = static fn (string $status): string => '<span class="badge ' . match ($status) {
    'PENDING'  => 'bg-warning text-dark',
    'APPROVED' => 'bg-danger',
    'REJECTED' => 'bg-secondary',
    default    => 'bg-light text-body-secondary border',
} . '">' . esc(code_label('deletionStatus', $status)) . '</span>';
?>
<?= $this->extend('layouts/app_layout') ?>

<?= $this->section('title') ?><?= lang('Deletions.title') ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?= view('components/page_header', ['help' => 'approvals', 'title' => lang('Deletions.title'), 'subtitle' => lang('Deletions.subtitle')]) ?>

<ul class="nav nav-tabs mb-3">
    <li class="nav-item"><a class="nav-link<?= $tab === 'pending' ? ' active' : '' ?>" href="<?= site_url('deletions?tab=pending') ?>"><?= lang('Deletions.tabPending') ?><?= $pending > 0 ? ' <span class="badge bg-warning text-dark">' . $pending . '</span>' : '' ?></a></li>
    <li class="nav-item"><a class="nav-link<?= $tab === 'decided' ? ' active' : '' ?>" href="<?= site_url('deletions?tab=decided') ?>"><?= lang('Deletions.tabDecided') ?></a></li>
    <li class="nav-item"><a class="nav-link<?= $tab === 'trash' ? ' active' : '' ?>" href="<?= site_url('deletions?tab=trash') ?>"><i class="bi bi-trash3 me-1"></i><?= lang('Deletions.tabTrash') ?></a></li>
</ul>

<div class="card shadow-sm mb-3">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 table-stack">
            <thead class="table-dark">
                <tr>
                    <th><?= lang('Deletions.record') ?></th>
                    <th><?= lang('App.reason') ?></th>
                    <th><?= lang('Deletions.requestedBy') ?></th>
                    <th><?= lang('App.status') ?></th>
                    <th class="text-end"></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($requests as $r) : ?>
                    <?php $id = (int) $r['id'] ?>
                    <tr>
                        <td>
                            <?php $url = DeletionService::url($r['entity_type'], (int) $r['entity_id']) ?>
                            <?php if ($r['status'] === 'PENDING' || $r['restored_at'] !== null || $r['status'] !== 'APPROVED') : ?>
                                <a href="<?= site_url($url) ?>" class="fw-semibold text-decoration-none"><?= esc($r['label']) ?></a>
                            <?php else : ?>
                                <span class="fw-semibold"><?= esc($r['label']) ?></span>
                            <?php endif ?>
                            <div class="small text-body-secondary"><?= esc(code_label('deletionType', $r['entity_type'])) ?></div>
                        </td>
                        <td class="small"><?= nl2br(esc($r['reason'])) ?>
                            <?php if ($r['decision_note']) : ?><div class="text-body-secondary mt-1"><i class="bi bi-chat-left-text me-1"></i><?= nl2br(esc($r['decision_note'])) ?></div><?php endif ?></td>
                        <td class="small"><?= esc($who($r['requester_name'], $r['requester_username'])) ?><div class="text-body-secondary"><?= esc(format_date($r['created_at'], true)) ?></div></td>
                        <td class="small"><?= $badge($r['status']) ?>
                            <?php if ($r['decided_at'] && $r['status'] !== 'PENDING') : ?><div class="text-body-secondary"><?= esc($who($r['decider_name'], $r['decider_username'])) ?> · <?= esc(format_date($r['decided_at'], true)) ?></div><?php endif ?>
                            <?php if ($r['restored_at']) : ?><div><span class="badge bg-success-subtle text-success-emphasis border"><?= esc(lang('Deletions.restoredOn', [format_date($r['restored_at'], true)])) ?></span></div><?php endif ?>
                        </td>
                        <td class="text-end text-nowrap">
                            <?php if ($r['status'] === 'PENDING' && $canApprove && DeletionService::canDecide($r, $userId)) : ?>
                                <form method="post" action="<?= site_url("deletions/{$id}/decide") ?>" class="d-inline" data-confirm="<?= esc(lang('Deletions.approveConfirm', [$r['label']]), 'attr') ?>">
                                    <?= csrf_field() ?><input type="hidden" name="decision" value="approve">
                                    <button type="submit" class="btn btn-sm btn-danger"><i class="bi bi-trash3 me-1"></i><?= lang('Deletions.approve') ?></button>
                                </form>
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#reject-<?= $id ?>"><?= lang('Deletions.reject') ?></button>
                            <?php elseif ($r['status'] === 'PENDING' && (int) $r['requested_by'] === $userId) : ?>
                                <span class="small text-body-secondary d-block mb-1"><?= lang('Deletions.waitingOther') ?></span>
                                <form method="post" action="<?= site_url("deletions/{$id}/cancel") ?>" class="d-inline">
                                    <?= csrf_field() ?><button type="submit" class="btn btn-sm btn-outline-secondary"><?= lang('Deletions.withdraw') ?></button>
                                </form>
                            <?php elseif ($r['status'] === 'APPROVED' && $r['restored_at'] === null && $canRequest) : ?>
                                <form method="post" action="<?= site_url("deletions/{$id}/restore") ?>" class="d-inline" data-confirm="<?= esc(lang('Deletions.restoreConfirm', [$r['label']]), 'attr') ?>">
                                    <?= csrf_field() ?><button type="submit" class="btn btn-sm btn-outline-success"><i class="bi bi-arrow-counterclockwise me-1"></i><?= lang('Deletions.restore') ?></button>
                                </form>
                            <?php endif ?>
                        </td>
                    </tr>
                <?php endforeach ?>
                <?php if ($requests === []) : ?>
                    <tr><td colspan="5" class="text-center text-body-secondary small py-3"><?= lang('Deletions.none') ?></td></tr>
                <?php endif ?>
            </tbody>
        </table>
    </div>
</div>
<?= $pager->links('default', 'bootstrap') ?>

<?php foreach ($requests as $r) : ?>
    <?php if ($r['status'] === 'PENDING' && $canApprove && DeletionService::canDecide($r, $userId)) : ?>
        <div class="modal fade" id="reject-<?= (int) $r['id'] ?>" tabindex="-1" aria-labelledby="reject-<?= (int) $r['id'] ?>-title" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <form class="modal-content" action="<?= site_url('deletions/' . (int) $r['id'] . '/decide') ?>" method="post">
                    <?= csrf_field() ?><input type="hidden" name="decision" value="reject">
                    <div class="modal-header"><h5 class="modal-title" id="reject-<?= (int) $r['id'] ?>-title"><?= lang('Deletions.reject') ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= esc(lang('App.close'), 'attr') ?>"></button></div>
                    <div class="modal-body">
                        <p class="small"><?= esc($r['label']) ?></p>
                        <label for="reject-note-<?= (int) $r['id'] ?>" class="form-label"><?= lang('App.reason') ?> <span class="text-danger">*</span></label>
                        <textarea class="form-control" id="reject-note-<?= (int) $r['id'] ?>" name="note" rows="3" maxlength="2000" required></textarea>
                    </div>
                    <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?= lang('App.close') ?></button><button type="submit" class="btn btn-secondary"><?= lang('Deletions.reject') ?></button></div>
                </form>
            </div>
        </div>
    <?php endif ?>
<?php endforeach ?>

<?= $this->endSection() ?>
