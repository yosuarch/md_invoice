<?php
/**
 * Adendum Surat Perintah Kerja: the agreed change of an SPK before invoicing (old vs new lines and totals).
 *
 * @var array<string, mixed>       $agreement SPK.
 * @var array<string, mixed>       $addendum  agreement_addendum row.
 * @var array<string, mixed>       $proposal  Proposal with details.
 * @var array<string, mixed>       $customer
 * @var list<array<string, mixed>> $changes   ProposalRevisions::diff() of the old and new version.
 * @var array<string, mixed>|null  $old       Previous version (AgreementService::revisionContent()).
 * @var array<string, mixed>       $new       Agreed version.
 * @var string                     $delta     New − old total (PrintDocuments).
 * @var array<string, mixed>       $wh        Estimated treasurer withholding of the new version.
 * @var array<string, mixed>       $company
 * @var string                     $number
 * @var string                     $place
 */

use Config\Documents;

$stamp = bccomp((string) $addendum['new_grand_total'], config(Documents::class)->stampDutyThreshold, 2) > 0;
$row   = static fn (string $label, string $value): string => '<tr><td class="muted" style="width: 30%; padding: 1.2pt 0">' . esc($label)
    . '</td><td style="width: 3%">:</td><td style="padding: 1.2pt 0">' . $value . '</td></tr>';
$kinds = ['added' => 'Ditambah', 'removed' => 'Dihapus', 'changed' => 'Diubah'];
$field = ['quantity' => 'Jumlah', 'unit_price' => 'Harga satuan', 'discount' => 'Diskon', 'tax_rate' => 'PPN', 'title' => 'Uraian', 'description' => 'Keterangan', 'line_total' => 'Jumlah harga'];
$value = static fn (string $f, string $v): string => match ($f) {
    'quantity'                          => format_qty($v),
    'unit_price', 'discount', 'line_total' => format_idr($v),
    'tax_rate'                          => rtrim(rtrim($v, '0'), '.') . '%',
    default                             => $v,
};
?>
<?= $this->extend('pdf/layout') ?>

<?= $this->section('title') ?>Adendum SPK <?= esc($number) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?= pdf_part('header', ['logo' => $logo, 'title' => 'ADENDUM SURAT PERINTAH KERJA', 'meta' => [
    'Nomor'          => $number,
    'Tanggal'        => format_date_id($addendum['addendum_date']),
    'SPK'            => $agreement['agreement_number'],
    'Ref. Penawaran' => $proposal['cpl_id'],
]]) ?>

<p style="margin: 12pt 0 6pt">Pada hari ini, <?= esc(date_words_id($addendum['addendum_date'])) ?>, PIHAK PERTAMA (Penyedia) <span class="bold"><?= esc($company['company_name']) ?></span>
    dan PIHAK KEDUA (Pemesan) <span class="bold"><?= esc($customer['cl_organization_name']) ?></span> sepakat mengubah Surat Perintah Kerja
    Nomor <span class="bold"><?= esc($agreement['agreement_number']) ?></span> tanggal <?= esc(format_date_id($agreement['agreement_date'])) ?> sebagai berikut:</p>

<table style="margin-left: 8pt; width: 97%">
    <?= $row('Paket pekerjaan', '<span class="bold">' . esc($proposal['cpl_proposal_title']) . '</span>') ?>
    <?php if (! empty($addendum['reason'])) : ?><?= $row('Alasan perubahan', nl2br(esc($addendum['reason']))) ?><?php endif ?>
    <?php if (! empty($addendum['budget_reference'])) : ?><?= $row('Ref. ARKAS / RAB', esc($addendum['budget_reference'])) ?><?php endif ?>
    <?= $row('Nilai semula', esc(format_idr($addendum['old_grand_total']))) ?>
    <?= $row('Nilai baru', '<span class="bold">' . esc(format_idr($addendum['new_grand_total'])) . '</span> (termasuk PPN)<br><span style="font-style: italic">' . esc(terbilang($addendum['new_grand_total'])) . '</span>') ?>
    <?= $row('Selisih', esc((bccomp($delta, '0', 2) > 0 ? '+' : '') . format_idr($delta))) ?>
</table>

<div class="section-title">Perubahan</div>
<table class="items">
    <thead><tr><th>Uraian</th><th style="width: 14%">Perubahan</th><th>Semula</th><th>Menjadi</th></tr></thead>
    <tbody>
        <?php foreach ($changes as $c) : ?>
            <?php if ($c['kind'] === 'changed') : ?>
                <?php foreach ($c['changes'] as $i => $ch) : ?>
                    <tr>
                        <td><?= $i === 0 ? esc(up($c['title'])) : '' ?></td>
                        <td class="small"><?= esc($field[$ch['field']] ?? $ch['label']) ?></td>
                        <td><?= esc($value($ch['field'], $ch['old'])) ?></td>
                        <td class="bold"><?= esc($value($ch['field'], $ch['new'])) ?></td>
                    </tr>
                <?php endforeach ?>
            <?php else : ?>
                <?php $l = $c['new'] ?? $c['old'] ?>
                <tr>
                    <td><?= esc(up($c['title'])) ?></td>
                    <td class="small"><?= esc($kinds[$c['kind']]) ?></td>
                    <td><?= $c['kind'] === 'removed' ? esc(format_qty($l['quantity']) . ' ' . $l['unit'] . ' × ' . format_idr($l['unit_price'])) : '-' ?></td>
                    <td class="bold"><?= $c['kind'] === 'added' ? esc(format_qty($l['quantity']) . ' ' . $l['unit'] . ' × ' . format_idr($l['unit_price'])) : '-' ?></td>
                </tr>
            <?php endif ?>
        <?php endforeach ?>
    </tbody>
</table>

<div class="section-title">Rincian pekerjaan setelah perubahan</div>
<?= pdf_part('items', ['items' => $new['items']]) ?>
<table class="totals" style="width: 48%; margin-left: auto; margin-top: 4pt">
    <tr><td>Subtotal (DPP)</td><td class="right nowrap"><?= esc(format_idr($new['subtotal'])) ?></td></tr>
    <tr><td>PPN</td><td class="right nowrap"><?= esc(format_idr($new['tax_total'])) ?></td></tr>
    <tr class="grand"><td>Nilai pekerjaan</td><td class="right nowrap"><?= esc(format_idr($new['grand_total'])) ?></td></tr>
    <?= pdf_part('withholding', ['wh' => $wh ?? null, 'note' => null]) ?>
</table>

<p style="margin: 8pt 0 0">Ketentuan lain dalam Surat Perintah Kerja tersebut tetap berlaku. Adendum ini merupakan bagian yang tidak terpisahkan dari Surat Perintah Kerja
    dan dibuat dalam rangkap 2 (dua) untuk dilaksanakan sebagaimana mestinya.</p>

<div class="keep">
    <?= pdf_part('signatures', ['qr' => null, 'place' => $place, 'date' => $addendum['addendum_date'], 'blocks' => [
        ['title' => 'PIHAK KEDUA (Pemesan)', 'position' => trim(($addendum['client_signatory_position'] ?? '') . ' ' . $customer['cl_organization_name']), 'name' => $addendum['client_signatory_name'], 'extra' => ! empty($addendum['client_signatory_nip']) ? 'NIP ' . $addendum['client_signatory_nip'] : '', 'stamp' => $stamp],
        ['title' => 'PIHAK PERTAMA (Penyedia)', 'position' => trim(($addendum['store_signatory_position'] ?? '') . ' ' . $company['company_name']), 'name' => $addendum['store_signatory_name'], 'stamp' => $stamp],
    ]]) ?>
</div>

<?= $this->endSection() ?>
