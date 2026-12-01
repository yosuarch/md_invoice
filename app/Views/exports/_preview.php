<?php
/**
 * Export preview table (fragment returned as JSON html by POST exports/preview).
 *
 * @var list<string>       $headers Column titles.
 * @var list<list<string>> $rows    First rows, formatted for the screen.
 * @var int                $count   Rows the export would contain.
 * @var bool               $tooMany More rows than one export may contain.
 */
?>
<?php if ($tooMany) : ?>
    <div class="alert alert-warning m-3 mb-0"><i class="bi bi-exclamation-triangle me-1"></i><?= lang('Exports.previewTooMany', [number_format($count, 0, ',', '.'), number_format(config('Exports')->maxRows, 0, ',', '.')]) ?></div>
<?php endif ?>
<?php if ($rows === []) : ?>
    <div class="card-body small text-body-secondary"><?= lang('Exports.previewEmpty') ?></div>
<?php else : ?>
    <div class="table-responsive">
        <table class="table table-sm table-striped align-middle mb-0 small export-preview-table">
            <thead class="table-light">
                <tr>
                    <?php foreach ($headers as $header) : ?>
                        <th class="text-nowrap"><?= esc($header) ?></th>
                    <?php endforeach ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $row) : ?>
                    <tr>
                        <?php foreach ($row as $cell) : ?>
                            <td class="text-nowrap"><?= esc(mb_strimwidth($cell, 0, 80, '…')) ?></td>
                        <?php endforeach ?>
                    </tr>
                <?php endforeach ?>
            </tbody>
        </table>
    </div>
    <?php if ($count > count($rows)) : ?>
        <div class="card-body small text-body-secondary py-2"><?= lang('Exports.previewMore', [count($rows), number_format($count, 0, ',', '.')]) ?></div>
    <?php endif ?>
<?php endif ?>
