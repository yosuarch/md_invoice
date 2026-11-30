<?php
/**
 * Surat Perjanjian / Kontrak with a customer (store = Penyedia, orders with their own SPK), a vendor (supply agreement:
 * store = Pembeli, orders = purchase orders) or another party (Mitra). PIHAK PERTAMA = store, PIHAK KEDUA = the party
 * ($customer: PrintDocuments::contractParty()).
 *
 * @var array<string, mixed>|null $wh Estimated treasurer withholding (WithholdingEstimate::summary()).
 * @var array<string, mixed>       $contract ContractModel::withDetails() row.
 * @var array<string, mixed>       $customer
 * @var list<array<string, mixed>> $addenda
 * @var list<string>               $terms
 * @var array<string, mixed>       $company
 * @var string                     $number
 * @var string                     $place
 */

use Config\Documents;

$stamp = $contract['budget_ceiling'] === null || bccomp((string) $contract['budget_ceiling'], config(Documents::class)->stampDutyThreshold, 2) > 0;
$kind  = $contract['party_type'] ?? 'CUSTOMER';
$first = 'PIHAK PERTAMA (' . $customer['store_role'] . ')';
$second = 'PIHAK KEDUA (' . $customer['party_role'] . ')';
$date  = $contract['contract_date'] ?: date('Y-m-d');
$row   = static fn (string $label, string $value): string => '<tr><td class="muted" style="width: 30%; padding: 1.2pt 0">' . esc($label)
    . '</td><td style="width: 3%">:</td><td style="padding: 1.2pt 0">' . $value . '</td></tr>';
?>
<?= $this->extend('pdf/layout') ?>

<?= $this->section('title') ?>Kontrak <?= esc($number) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?= pdf_part('header', ['logo' => $logo, 'title' => 'SURAT PERJANJIAN / KONTRAK', 'meta' => [
    'Nomor'   => $number,
    'Tanggal' => format_date_id($date),
]]) ?>

<p style="margin: 12pt 0 6pt">Pada hari ini, <?= esc(date_words_id($date)) ?>, kami yang bertanda tangan di bawah ini:</p>

<table style="margin-left: 8pt; width: 97%">
    <tr><td style="width: 14pt" class="bold">1.</td><td>
        <table>
            <?= $row('Nama', '<span class="bold">' . esc((string) $contract['store_signatory_name']) . '</span>') ?>
            <?= $row('Jabatan', esc(trim(($contract['store_signatory_position'] ?? '') . ' ' . $company['company_name']))) ?>
            <?= $row('Alamat', nl2br(esc(\App\Models\CompanyProfileModel::fullAddress($company)))) ?>
        </table>
        <div style="margin: 2pt 0 6pt">selanjutnya disebut <span class="bold"><?= esc($first) ?></span>.</div>
    </td></tr>
    <tr><td class="bold">2.</td><td>
        <table>
            <?= $row('Nama', '<span class="bold">' . esc((string) $contract['client_signatory_name']) . '</span>') ?>
            <?php if (! empty($contract['client_signatory_nip'])) : ?><?= $row('NIP', esc($contract['client_signatory_nip'])) ?><?php endif ?>
            <?= $row('Jabatan', esc(trim(($contract['client_signatory_position'] ?? '') . ' ' . $customer['cl_organization_name']))) ?>
            <?= $row('Alamat', esc($customer['address_text'])) ?>
            <?php if ($kind !== 'CUSTOMER' && ! empty($customer['cl_tax_id'])) : ?><?= $row('NPWP', esc($customer['cl_tax_id'])) ?><?php endif ?>
        </table>
        <div style="margin: 2pt 0 6pt">selanjutnya disebut <span class="bold"><?= esc($second) ?></span>.</div>
    </td></tr>
</table>

<p style="margin: 4pt 0">Kedua belah pihak sepakat mengadakan perjanjian dengan ketentuan sebagai berikut:</p>

<table style="margin-left: 8pt; width: 97%">
    <?= $row($kind === 'VENDOR' ? 'Pokok perjanjian' : ($kind === 'OTHER' ? 'Perihal' : 'Pekerjaan'), '<span class="bold">' . esc(up($contract['title'])) . '</span>') ?>
    <?php if (! empty($contract['scope_name'])) : ?><?= $row('Lingkup', esc($contract['scope_name'])) ?><?php endif ?>
    <?php if ($contract['budget_ceiling'] !== null) : ?>
        <?= $row($kind === 'CUSTOMER' ? 'Nilai pagu' : 'Nilai perjanjian', '<span class="bold">' . esc(format_idr($contract['budget_ceiling'])) . '</span> (termasuk PPN)<br><span style="font-style: italic">' . esc(terbilang($contract['budget_ceiling'])) . '</span>') ?>
    <?php endif ?>
    <?php if (! empty($wh) && $wh['rows'] !== []) : ?>
        <?= $row('Perkiraan pajak bendahara', '<table class="totals" style="width: 100%">' . pdf_part('withholding', ['wh' => $wh, 'note' => 'Perkiraan atas nilai pagu; perkiraan pasti tercantum pada setiap pesanan.']) . '</table>') ?>
    <?php endif ?>
    <?= $row('Masa berlaku', esc(format_date_id($contract['start_date']) . ' s.d. ' . format_date_id($contract['end_date']))) ?>
    <?php if ($kind === 'CUSTOMER' && ! empty($contract['funding_source_name'])) : ?><?= $row('Sumber dana', esc($contract['funding_source_name'])) ?><?php endif ?>
    <?php if (! empty($contract['budget_reference'])) : ?><?= $row('Ref. anggaran (RKAS / ARKAS / DPA)', esc($contract['budget_reference'])) ?><?php endif ?>
    <?php if (! empty($contract['procurement_reference'])) : ?><?= $row('Ref. pengadaan', esc($contract['procurement_reference'] . (! empty($contract['procurement_date']) ? ' tanggal ' . format_date_id($contract['procurement_date']) : ''))) ?><?php endif ?>
    <?php if ($contract['exclusive']) : ?><?= $row('Eksklusivitas', 'PIHAK KEDUA menunjuk PIHAK PERTAMA sebagai penyedia eksklusif untuk lingkup pekerjaan ini selama masa berlaku kontrak.') ?><?php endif ?>
</table>

<?php if ($prices !== []) : ?>
    <div class="section-title">Daftar harga satuan yang disepakati</div>
    <table class="items">
        <thead><tr><th style="width: 5%">No</th><th>Uraian</th><th style="width: 12%">Satuan</th><th class="right" style="width: 24%"><?= $kind === 'VENDOR' ? 'Harga beli' : 'Harga satuan' ?> (belum termasuk PPN)</th></tr></thead>
        <tbody>
            <?php foreach ($prices as $i => $p) : ?>
                <tr><td><?= $i + 1 ?></td><td><?= esc(\App\Models\ContractPriceModel::title($p)) ?><?= $p['note'] ? '<div class="small">' . esc($p['note']) . '</div>' : '' ?></td><td><?= esc($p['unit_code']) ?></td><td class="right nowrap"><?= esc(format_price($p['unit_price'])) ?></td></tr>
            <?php endforeach ?>
        </tbody>
    </table>
<?php endif ?>

<?php if ($kind === 'VENDOR') : ?>
<div class="section-title">Ketentuan pokok</div>
<ol class="terms">
    <li>PIHAK PERTAMA memesan barang / jasa dengan Purchase Order (PO) yang mengacu pada nomor perjanjian ini; setiap PO berlaku sebagai pesanan tersendiri.</li>
    <?php if ($prices !== []) : ?><li>Harga pada setiap PO tidak melebihi harga beli yang disepakati dalam perjanjian ini.</li><?php endif ?>
    <?php if ($contract['budget_ceiling'] !== null) : ?><li>Jumlah seluruh PO berdasarkan perjanjian ini tidak melebihi nilai perjanjian.</li><?php endif ?>
    <li>PIHAK KEDUA menerbitkan faktur pajak yang sah apabila PIHAK KEDUA adalah Pengusaha Kena Pajak.</li>
    <li>Perubahan harga, nilai atau masa berlaku hanya dapat dilakukan dengan adendum yang ditandatangani kedua belah pihak.</li>
</ol>
<?php elseif ($kind === 'OTHER') : ?>
<div class="section-title">Ketentuan pokok</div>
<ol class="terms">
    <li>Perubahan atas perjanjian ini hanya dapat dilakukan dengan adendum yang ditandatangani kedua belah pihak.</li>
</ol>
<?php else : ?>
<div class="section-title">Ketentuan pokok</div>
<ol class="terms">
    <?php if ($contract['budget_ceiling'] !== null) : ?><li>Nilai pagu adalah batas tertinggi seluruh pesanan berdasarkan kontrak ini, bukan nilai yang wajib dibelanjakan. Sisa pagu yang tidak digunakan tetap menjadi hak PIHAK KEDUA.</li>
    <?php endif ?>
    <li>Setiap pesanan dibuat dengan Surat Penawaran dan Surat Perintah Kerja (SPK) yang mengacu pada nomor kontrak ini, serta ditagih dengan invoice dan Berita Acara Serah Terima tersendiri.</li>
    <li>Harga pada setiap pesanan adalah harga yang sebenarnya dibayar dan tidak melebihi pagu anggaran PIHAK KEDUA<?= $prices !== [] ? ' maupun harga satuan yang disepakati dalam kontrak ini' : '' ?>.</li>
    <li>Perubahan nilai pagu, harga atau masa berlaku hanya dapat dilakukan dengan adendum yang ditandatangani kedua belah pihak.</li>
</ol>
<?php endif ?>

<?php if ($terms !== []) : ?>
    <div class="section-title">Ketentuan lain</div>
    <ol class="terms">
        <?php foreach ($terms as $term) : ?><li><?= esc($term) ?></li><?php endforeach ?>
    </ol>
<?php endif ?>

<?php if ($addenda !== []) : ?>
    <div class="section-title">Adendum</div>
    <ol class="terms">
        <?php foreach ($addenda as $a) : ?>
            <li><?= esc($a['addendum_number']) ?>, <?= esc(format_date_id($a['addendum_date'])) ?>: <?= bccomp((string) $a['new_ceiling'], '0', 2) > 0 ? 'nilai ' . esc(format_idr($a['new_ceiling'])) . ', ' : '' ?>berlaku s.d. <?= esc(format_date_id($a['new_end_date'])) ?>.</li>
        <?php endforeach ?>
    </ol>
<?php endif ?>

<p style="margin: 8pt 0 0">Demikian perjanjian ini dibuat dalam rangkap 2 (dua) dan ditandatangani oleh kedua belah pihak untuk dilaksanakan sebagaimana mestinya.</p>

<div class="keep">
    <?= pdf_part('signatures', ['qr' => $qr, 'verifyCode' => $verifyCode ?? null, 'verifyPage' => $verifyPage ?? null, 'place' => $place, 'date' => $date, 'blocks' => [
        ['title' => $second, 'position' => trim(($contract['client_signatory_position'] ?? '') . ' ' . $customer['cl_organization_name']), 'name' => (string) $contract['client_signatory_name'], 'extra' => ! empty($contract['client_signatory_nip']) ? 'NIP ' . $contract['client_signatory_nip'] : '', 'stamp' => $stamp],
        ['title' => $first, 'position' => trim(($contract['store_signatory_position'] ?? '') . ' ' . $company['company_name']), 'name' => (string) $contract['store_signatory_name'], 'stamp' => $stamp],
    ]]) ?>
</div>

<?= $this->endSection() ?>
