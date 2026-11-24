<?php
/**
 * Handover report of a project payment stage: "Berita Acara Kemajuan Pekerjaan" (progress stage) or
 * "Berita Acara Serah Terima Pekerjaan" (final / retention stage). Basis of the stage invoice.
 *
 * @var array<string, mixed>      $stage
 * @var array<string, mixed>      $contract
 * @var array<string, mixed>|null $project  Project proposal.
 * @var array<string, mixed>      $customer
 * @var array<string, mixed>      $company
 * @var string                    $number
 * @var string                    $place
 */
$final = $stage['kind'] === 'RETENTION';
$title = $final ? 'BERITA ACARA SERAH TERIMA PEKERJAAN' : 'BERITA ACARA KEMAJUAN PEKERJAAN';
$row   = static fn (string $label, string $value): string => '<tr><td class="muted" style="width: 30%; padding: 1.2pt 0">' . esc($label)
    . '</td><td style="width: 3%">:</td><td style="padding: 1.2pt 0">' . $value . '</td></tr>';
?>
<?= $this->extend('pdf/layout') ?>

<?= $this->section('title') ?><?= esc($number) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?= pdf_part('header', ['logo' => $logo, 'title' => $title, 'meta' => [
    'Nomor'        => $number,
    'Tanggal'      => format_date_id($stage['bast_date']),
    'Ref. Kontrak' => (string) $contract['contract_number'],
]]) ?>

<p style="margin: 12pt 0 6pt">Pada hari ini, <?= esc(date_words_id($stage['bast_date'])) ?>, <span class="bold"><?= esc($company['company_name']) ?></span> (PIHAK PERTAMA / Penyedia) dan <span class="bold"><?= esc($customer['cl_organization_name']) ?></span> (PIHAK KEDUA / Pemesan) telah bersama-sama memeriksa pekerjaan berikut:</p>

<table style="margin-left: 8pt; width: 97%">
    <?= $row('Pekerjaan', '<span class="bold">' . esc(up($contract['title'])) . '</span>') ?>
    <?php if ($project !== null) : ?><?= $row('Ref. Penawaran', esc($project['cpl_id'])) ?><?php endif ?>
    <?= $row('Termin', esc($stage['stage_no'] . ' · ' . up($stage['title']))) ?>
    <?php if ($stage['work_progress'] !== null) : ?><?= $row('Kemajuan fisik pekerjaan', esc(rtrim(rtrim(number_format((float) $stage['work_progress'], 2, ',', '.'), '0'), ',')) . ' %') ?><?php endif ?>
    <?= $row('Diterima oleh', esc(up((string) $stage['bast_received_by']))) ?>
</table>

<?php if (! empty($stage['bast_note'])) : ?><p style="margin: 8pt 0 2pt"><span class="bold">Catatan:</span> <?= nl2br(esc($stage['bast_note'])) ?></p><?php endif ?>

<p style="margin: 8pt 0 0"><?= $final
    ? 'PIHAK PERTAMA menyerahkan seluruh pekerjaan kepada PIHAK KEDUA dan PIHAK KEDUA menerimanya dalam keadaan baik dan lengkap, termasuk berakhirnya masa pemeliharaan.'
    : 'Kedua belah pihak menyatakan bahwa kemajuan pekerjaan tersebut di atas telah dicapai dan menjadi dasar pembayaran termin sesuai kontrak.' ?></p>

<div class="keep">
    <?= pdf_part('signatures', ['qr' => $qr, 'verifyCode' => $verifyCode ?? null, 'verifyPage' => $verifyPage ?? null, 'place' => $place, 'date' => $stage['bast_date'], 'blocks' => [
        ['title' => 'PIHAK KEDUA (Pemesan)', 'position' => trim(($contract['client_signatory_position'] ?? '') . ' ' . $customer['cl_organization_name']), 'name' => up((string) $contract['client_signatory_name']), 'extra' => ! empty($contract['client_signatory_nip']) ? 'NIP ' . $contract['client_signatory_nip'] : '', 'stamp' => false],
        ['title' => 'PIHAK PERTAMA (Penyedia)', 'position' => trim(($contract['store_signatory_position'] ?? '') . ' ' . $company['company_name']), 'name' => up((string) $contract['store_signatory_name']), 'stamp' => false],
    ]]) ?>
</div>

<?= $this->endSection() ?>
