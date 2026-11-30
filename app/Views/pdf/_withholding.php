<?php
/**
 * Rows for a <table class="totals">: taxes the school treasurer is expected to collect / withhold and the
 * estimated net amount (invoice, proposal, SPK, SPK addendum, contract). Nothing is calculated here.
 *
 * @var array{rows: list<array<string, mixed>>, total: string, net: string}|null $wh   WithholdingEstimate::summary().
 * @var string|null                                                            $note Footnote (e.g. contracts).
 */
$kinds = ['PPN' => 'PPN dipungut bendahara', 'PPH22' => 'PPh Pasal 22', 'PPH23' => 'PPh Pasal 23', 'PPH_FINAL' => 'PPh Final UMKM (PP 55/2022)'];
?>
<?php if ($wh !== null && $wh['rows'] !== []) : ?>
    <tr><td colspan="2" class="small muted" style="padding-top: 6pt">Perkiraan pajak yang dipungut/dipotong bendahara:</td></tr>
    <?php foreach ($wh['rows'] as $w) : ?>
        <tr><td class="small"><?= esc($kinds[$w['tax_kind']] ?? $w['tax_kind']) ?> (<?= esc(rtrim(rtrim((string) $w['rate'], '0'), '.')) ?>%)</td><td class="right nowrap small">−<?= esc(format_idr($w['amount'])) ?></td></tr>
    <?php endforeach ?>
    <tr><td class="bold">Perkiraan diterima (netto)</td><td class="right nowrap bold"><?= esc(format_idr($wh['net'])) ?></td></tr>
    <?php if (! empty($note)) : ?>
        <tr><td colspan="2" class="small muted"><?= esc($note) ?></td></tr>
    <?php endif ?>
<?php endif ?>
