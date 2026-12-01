<?php
/**
 * One filter row of the export builder (also rendered inside <template> for "Add filter").
 *
 * @var \App\Exports\Dataset $dataset
 * @var array<string, mixed> $field   Field definition.
 * @var array<string, mixed> $value   Current filter value ({from,to} | {min,max} | {in} | {is} | {q}).
 */

use App\Exports\ValueFormatter;

$key   = $field['key'];
$name  = 'filters[' . $key . ']';
$id    = 'flt-' . preg_replace('/[^a-z0-9]+/i', '-', $key);
$type  = $field['type'];
$label = static fn (string $code): string => match (true) {
    $type === 'itemType'            => item_type_label($code),
    str_starts_with($type, 'code:') => code_label(substr($type, 5), $code),
    default                         => $code,
};
?>
<div class="export-filter border rounded p-2 mb-2" data-filter-key="<?= esc($key, 'attr') ?>">
    <div class="d-flex justify-content-between align-items-center mb-1">
        <span class="small fw-semibold"><?= esc($dataset->header($key)) ?></span>
        <button type="button" class="btn btn-sm btn-link text-danger p-0" data-filter-remove aria-label="<?= esc(lang('Exports.removeFilter'), 'attr') ?>"><i class="bi bi-x-lg"></i></button>
    </div>
    <?php if ($type === 'date' || $type === 'datetime') : ?>
        <div class="row g-2">
            <div class="col-6">
                <label class="form-label small mb-0" for="<?= $id ?>-from"><?= lang('Exports.from') ?></label>
                <input type="date" class="form-control form-control-sm" id="<?= $id ?>-from" name="<?= esc($name, 'attr') ?>[from]" value="<?= esc((string) ($value['from'] ?? ''), 'attr') ?>">
            </div>
            <div class="col-6">
                <label class="form-label small mb-0" for="<?= $id ?>-to"><?= lang('Exports.to') ?></label>
                <input type="date" class="form-control form-control-sm" id="<?= $id ?>-to" name="<?= esc($name, 'attr') ?>[to]" value="<?= esc((string) ($value['to'] ?? ''), 'attr') ?>">
            </div>
        </div>
    <?php elseif (in_array($type, ValueFormatter::NUMERIC, true)) : ?>
        <div class="row g-2">
            <div class="col-6">
                <label class="form-label small mb-0" for="<?= $id ?>-min"><?= lang('Exports.min') ?></label>
                <input type="text" inputmode="decimal" class="form-control form-control-sm" id="<?= $id ?>-min" name="<?= esc($name, 'attr') ?>[min]" value="<?= esc((string) ($value['min'] ?? ''), 'attr') ?>">
            </div>
            <div class="col-6">
                <label class="form-label small mb-0" for="<?= $id ?>-max"><?= lang('Exports.max') ?></label>
                <input type="text" inputmode="decimal" class="form-control form-control-sm" id="<?= $id ?>-max" name="<?= esc($name, 'attr') ?>[max]" value="<?= esc((string) ($value['max'] ?? ''), 'attr') ?>">
            </div>
        </div>
    <?php elseif ($type === 'bool') : ?>
        <select class="form-select form-select-sm" name="<?= esc($name, 'attr') ?>[is]" aria-label="<?= esc($dataset->header($key), 'attr') ?>">
            <option value=""><?= lang('App.all') ?></option>
            <option value="1"<?= ($value['is'] ?? '') === '1' ? ' selected' : '' ?>><?= lang('App.yes') ?></option>
            <option value="0"<?= ($value['is'] ?? '') === '0' ? ' selected' : '' ?>><?= lang('App.no') ?></option>
        </select>
    <?php elseif ($field['options'] !== []) : ?>
        <div class="d-flex flex-wrap gap-2">
            <?php foreach ($field['options'] as $i => $code) : ?>
                <div class="form-check form-check-inline me-0">
                    <input class="form-check-input" type="checkbox" id="<?= $id ?>-<?= $i ?>" name="<?= esc($name, 'attr') ?>[in][]" value="<?= esc($code, 'attr') ?>"<?= in_array($code, (array) ($value['in'] ?? []), true) ? ' checked' : '' ?>>
                    <label class="form-check-label small" for="<?= $id ?>-<?= $i ?>"><?= esc($label($code)) ?></label>
                </div>
            <?php endforeach ?>
        </div>
    <?php else : ?>
        <input type="search" class="form-control form-control-sm" name="<?= esc($name, 'attr') ?>[q]" value="<?= esc((string) ($value['q'] ?? ''), 'attr') ?>"
               placeholder="<?= esc(lang('Exports.contains'), 'attr') ?>" aria-label="<?= esc($dataset->header($key), 'attr') ?>" maxlength="100">
    <?php endif ?>
</div>
