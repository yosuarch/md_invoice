<?php
/**
 * Adendum Kontrak: the agreed change of a contract (ceiling and / or end date), old → new, with reason.
 *
 * @var array<string, mixed> $contract
 * @var array<string, mixed> $addendum
 * @var list<array<string, mixed>> $prices Price changes: title, old, new (null = removed / added).
 * @var array<string, mixed> $customer
 * @var array<string, mixed> $company
 * @var string               $number
 * @var string               $place
 */

use Config\Documents;

$stamp = bccomp((string) $addendum['new_ceiling'], '0', 2) === 0 || bccomp((string) $addendum['new_ceiling'], config(Documents::class)->stampDutyThreshold, 2) > 0;
?>
<?= $this->extend('pdf/layout') ?>

<?= $this->section('title') ?>Adendum <?= esc($number) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?= pdf_part('header', ['logo' => $logo, 'title' => 'ADENDUM KONTRAK', 'meta' => [
    'Nomor'      => $number,
    'Tanggal'    => format_date_id($addendum['addendum_date']),
    'Ref. Kontrak' => $contract['contract_number'],
]]) ?>

<p style="margin: 12pt 0 6pt">Pada hari ini, <?= esc(date_words_id($addendum['addendum_date'])) ?>, <span class="bold"><?= esc($company['company_name']) ?></span> (PIHAK PERTAMA / <?= esc($customer['store_role']) ?>) dan <span class="bold"><?= esc($customer['cl_organization_name']) ?></span> (PIHAK KEDUA / <?= esc($customer['party_role']) ?>) sepakat mengubah Kontrak Nomor <span class="bold"><?= esc($contract['contract_number']) ?></span> tentang <?= esc(up($contract['title'])) ?> sebagai berikut:</p>

<table class="items" style="margin-top: 6pt">
    <thead><tr><th style="width: 34%">Ketentuan</th><th class="right">Semula</th><th class="right">Menjadi</th></tr></thead>
    <tbody>
        <?php if (bccomp((string) $addendum['old_ceiling'], (string) $addendum['new_ceiling'], 2) !== 0) : ?>
        <tr><td>Nilai (termasuk PPN)</td><td class="right"><?= bccomp((string) $addendum['old_ceiling'], '0', 2) > 0 ? esc(format_idr($addendum['old_ceiling'])) : '-' ?></td><td class="right bold"><?= bccomp((string) $addendum['new_ceiling'], '0', 2) > 0 ? esc(format_idr($addendum['new_ceiling'])) : 'tanpa batas nilai' ?></td></tr>
        <?php endif ?>
        <tr><td>Masa berlaku sampai</td><td class="right"><?= esc(format_date_id($addendum['old_end_date'])) ?></td><td class="right bold"><?= esc(format_date_id($addendum['new_end_date'])) ?></td></tr>
    </tbody>
</table>

<?php if ($prices !== []) : ?>
    <div class="section-title">Perubahan harga satuan (belum termasuk PPN)</div>
    <table class="items">
        <thead><tr><th>Uraian</th><th class="right">Semula</th><th class="right">Menjadi</th></tr></thead>
        <tbody>
            <?php foreach ($prices as $p) : ?>
                <tr><td><?= esc(up((string) $p['title'])) ?></td><td class="right nowrap"><?= $p['old'] !== null ? esc(format_price($p['old'])) : 'baru' ?></td><td class="right nowrap bold"><?= $p['new'] !== null ? esc(format_price($p['new'])) : 'dihapus' ?></td></tr>
            <?php endforeach ?>
        </tbody>
    </table>
<?php endif ?>

<p style="margin: 8pt 0 2pt"><span class="bold">Alasan perubahan:</span> <?= nl2br(esc($addendum['reason'])) ?></p>
<?php if (! empty($addendum['budget_reference'])) : ?><p style="margin: 2pt 0"><span class="bold">Ref. anggaran perubahan:</span> <?= esc($addendum['budget_reference']) ?></p><?php endif ?>
<p style="margin: 6pt 0 0">Ketentuan lain dalam kontrak tetap berlaku dan tidak berubah. Adendum ini merupakan bagian yang tidak terpisahkan dari kontrak.</p>

<div class="keep">
    <?= pdf_part('signatures', ['qr' => null, 'verifyCode' => null, 'verifyPage' => null, 'place' => $place, 'date' => $addendum['addendum_date'], 'blocks' => [
        ['title' => 'PIHAK KEDUA (' . $customer['party_role'] . ')', 'position' => trim(($contract['client_signatory_position'] ?? '') . ' ' . $customer['cl_organization_name']), 'name' => up((string) $contract['client_signatory_name']), 'extra' => ! empty($contract['client_signatory_nip']) ? 'NIP ' . $contract['client_signatory_nip'] : '', 'stamp' => $stamp],
        ['title' => 'PIHAK PERTAMA (' . $customer['store_role'] . ')', 'position' => trim(($contract['store_signatory_position'] ?? '') . ' ' . $company['company_name']), 'name' => up((string) $contract['store_signatory_name']), 'stamp' => $stamp],
    ]]) ?>
</div>

<?= $this->endSection() ?>
