<?php
/**
 * Files of one record (attachment entity_type + id): list, upload (AttachmentService::canUpload()), remove
 * (uploader / admin). Used for vendors (quotations) and contracts (signed contract, budget documents).
 *
 * @var string                     $type     Attachment entity type (AttachmentService::TYPES key).
 * @var int                        $id       Record id.
 * @var string                     $returnTo Page path, e.g. "contracts/5".
 * @var string                     $title    Card title.
 * @var string                     $empty    Text when there are no files.
 * @var string                     $uploadLabel Label of the file input.
 * @var list<array<string, mixed>> $files    AttachmentModel::forEntities([$type => [$id]]).
 */

use App\Services\AttachmentService;

$maxBytes = AttachmentService::maxBytes();
?>
<div class="card shadow-sm mb-3" id="files">
    <div class="card-header bg-white fw-semibold"><i class="bi bi-folder2-open me-1"></i><?= esc($title) ?></div>
    <div class="card-body px-0 pb-0">
        <?php if ($files === []) : ?>
            <p class="px-3 small text-body-secondary mb-2"><?= esc($empty) ?></p>
        <?php endif ?>
        <ul class="list-unstyled mb-2">
            <?php foreach ($files as $a) : ?>
                <li class="d-flex align-items-start justify-content-between gap-2 px-3 py-1 file-row">
                    <div class="small text-truncate">
                        <a href="<?= site_url('attachments/' . (int) $a['id']) ?>" target="_blank" rel="noopener" class="text-decoration-none">
                            <i class="bi bi-<?= esc(AttachmentService::icon($a['file_name']), 'attr') ?> me-2"></i><?= esc($a['file_name']) ?>
                        </a>
                        <div class="text-body-secondary ms-4"><?= esc($a['uploader_name'] ? up($a['uploader_name']) : ($a['uploader_username'] ?? '-')) ?> · <?= esc(format_date($a['created_at'], true)) ?></div>
                    </div>
                    <div class="d-flex text-nowrap">
                        <a href="<?= site_url('attachments/' . (int) $a['id']) ?>?download=1" hx-boost="false" class="btn btn-link btn-sm py-0" title="<?= esc(lang('App.download'), 'attr') ?>" aria-label="<?= esc(lang('App.download') . ' ' . $a['file_name'], 'attr') ?>"><i class="bi bi-download"></i></a>
                        <?php if (AttachmentService::canDelete($a)) : ?>
                            <form action="<?= site_url('attachments/' . (int) $a['id'] . '/delete') ?>" method="post" class="m-0" data-confirm="<?= esc(lang('Orders.removeFileConfirm', [$a['file_name']]), 'attr') ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="return_to" value="<?= esc($returnTo, 'attr') ?>">
                                <button type="submit" class="btn btn-link btn-sm py-0 text-danger" title="<?= esc(lang('App.remove'), 'attr') ?>" aria-label="<?= esc(lang('App.remove') . ' ' . $a['file_name'], 'attr') ?>"><i class="bi bi-trash"></i></button>
                            </form>
                        <?php endif ?>
                    </div>
                </li>
            <?php endforeach ?>
        </ul>
        <?php if (AttachmentService::canUpload($type)) : ?>
            <form action="<?= site_url('attachments') ?>" method="post" enctype="multipart/form-data" class="px-3 pb-3 pt-2 border-top" data-max-bytes="<?= $maxBytes ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="return_to" value="<?= esc($returnTo, 'attr') ?>">
                <input type="hidden" name="entity" value="<?= esc($type . ':' . $id, 'attr') ?>">
                <label for="attach-file" class="form-label small mb-1"><?= esc($uploadLabel) ?> <span class="text-body-secondary">(<?= lang('Orders.maxSize', [number_format($maxBytes / 1048576, 1)]) ?>)</span></label>
                <div class="input-group input-group-sm">
                    <input type="file" class="form-control" id="attach-file" name="file" required accept="<?= esc(AttachmentService::acceptList(), 'attr') ?>">
                    <button type="submit" class="btn btn-primary"><i class="bi bi-upload me-1"></i><?= lang('Orders.upload') ?></button>
                </div>
                <div class="invalid-feedback d-block small" data-size-error hidden></div>
            </form>
        <?php endif ?>
    </div>
</div>
