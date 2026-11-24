<?php
/**
 * "Use a saved address" select that copies the chosen address into a document's address box (the box keeps a
 * snapshot of the address on the document). The saved addresses come from the region dropdowns (schools, store).
 * Handled by the delegated listener for select[data-fill-target] in app.js.
 *
 * @var string                $target  Id of the textarea to fill.
 * @var array<string, string> $options Label => address text.
 */
if ($options === []) {
    return;
}
?>
<select class="form-select form-select-sm mt-1" data-fill-target="#<?= esc($target, 'attr') ?>" aria-label="<?= esc(lang('App.pickAddress'), 'attr') ?>">
    <option value=""><?= lang('App.pickAddress') ?></option>
    <?php foreach ($options as $label => $text) : ?>
        <option value="<?= esc(up($text), 'attr') ?>"><?= esc($label) ?></option>
    <?php endforeach ?>
</select>
