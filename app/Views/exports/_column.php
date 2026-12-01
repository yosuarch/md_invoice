<?php
/**
 * One selected column of the export builder (hidden input fields[] keeps the order).
 *
 * @var string $key    Field key.
 * @var string $header Column title.
 */
?>
<li class="list-group-item d-flex align-items-center gap-2 py-1" data-column="<?= esc($key, 'attr') ?>">
    <input type="hidden" name="fields[]" value="<?= esc($key, 'attr') ?>">
    <span class="flex-grow-1 small text-truncate" data-column-title><?= esc($header) ?></span>
    <span class="btn-group btn-group-sm flex-shrink-0">
        <button type="button" class="btn btn-outline-secondary" data-column-up aria-label="<?= esc(lang('Exports.moveUp'), 'attr') ?>"><i class="bi bi-arrow-up"></i></button>
        <button type="button" class="btn btn-outline-secondary" data-column-down aria-label="<?= esc(lang('Exports.moveDown'), 'attr') ?>"><i class="bi bi-arrow-down"></i></button>
        <button type="button" class="btn btn-outline-danger" data-column-remove aria-label="<?= esc(lang('Exports.removeColumn'), 'attr') ?>"><i class="bi bi-x-lg"></i></button>
    </span>
</li>
