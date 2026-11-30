<?php
/**
 * Card: estimated taxes the school treasurer collects / withholds and the expected net amount (proposal and
 * contract pages). Amounts come from WithholdingEstimate (server); this view only formats them.
 *
 * @var array{rows: list<array<string, mixed>>, total: string, net: string, gross: string}|null $wh
 * @var string|null                                                                            $note Extra footnote.
 */
if (! isset($wh) || $wh === null) {
    return;
}
?>
<div class="card shadow-sm mb-3">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <span class="fw-semibold" tabindex="0" <?= tip('withholding') ?>><?= lang('Invoices.whTitle') ?> <i class="bi bi-info-circle text-body-secondary small" aria-hidden="true"></i></span>
        <span class="badge bg-secondary-subtle text-secondary-emphasis border"><?= lang('App.whEstimate') ?></span>
    </div>
    <?php if ($wh['rows'] === []) : ?>
        <div class="card-body small text-body-secondary"><?= lang('Invoices.whNoneDraft') ?></div>
    <?php else : ?>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0 table-lines">
                <thead class="table-light small">
                    <tr>
                        <th class="ps-3 line-title"><?= lang('App.tax') ?></th>
                        <th class="text-end"><?= lang('Invoices.base') ?></th>
                        <th class="text-end"><?= lang('Invoices.rate') ?></th>
                        <th class="text-end pe-3"><?= lang('Invoices.expected') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($wh['rows'] as $w) : ?>
                        <tr>
                            <td class="ps-3 line-title">
                                <div class="small fw-semibold"><?= esc(code_label('taxKind', $w['tax_kind'])) ?></div>
                                <div class="small text-body-secondary"><?= esc($w['description']) ?><?= ! empty($w['regulation']) ? ' · ' . esc($w['regulation']) : '' ?></div>
                            </td>
                            <td class="text-end text-nowrap small"><?= esc(format_idr($w['base_amount'])) ?></td>
                            <td class="text-end text-nowrap small"><?= esc(rtrim(rtrim((string) $w['rate'], '0'), '.')) ?>%</td>
                            <td class="text-end text-nowrap pe-3">−<?= esc(format_idr($w['amount'])) ?></td>
                        </tr>
                    <?php endforeach ?>
                </tbody>
                <tfoot>
                    <tr><td colspan="3" class="text-end small text-body-secondary border-0 pb-0"><?= lang('App.grandTotal') ?></td><td class="text-end text-nowrap pe-3 border-0 pb-0"><?= esc(format_idr($wh['gross'])) ?></td></tr>
                    <tr><td colspan="3" class="text-end small text-body-secondary border-0 py-0"><?= lang('Invoices.expectedWithholdingShort') ?></td><td class="text-end text-nowrap pe-3 border-0 py-0">−<?= esc(format_idr($wh['total'])) ?></td></tr>
                    <tr class="table-light"><td colspan="3" class="text-end fw-semibold"><?= lang('Invoices.expectedNet') ?></td><td class="text-end text-nowrap fw-bold pe-3"><?= esc(format_idr($wh['net'])) ?></td></tr>
                </tfoot>
            </table>
        </div>
    <?php endif ?>
    <div class="card-footer bg-white small text-body-secondary"><?= lang('App.whEstimateNote') ?><?= ! empty($note) ? ' ' . esc($note) : '' ?></div>
</div>
