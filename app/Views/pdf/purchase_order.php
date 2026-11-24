<?php
/**
 * Pesanan Pembelian (purchase order to a vendor) PDF. Internal cost document, no verification QR.
 *
 * @var array<string, mixed>       $po      PO with vendor details.
 * @var array<string, mixed>       $vendor  Vendor as party block (cl_organization_name, cl_tax_id, address_text).
 * @var list<array<string, mixed>> $items
 * @var array<string, mixed>       $company
 * @var string|null                $logo
 * @var string                     $number
 * @var string                     $place
 */
$shipTo = $po['ship_to'] === 'CUSTOMER'
    ? 'Langsung ke ' . ($po['customer_name'] ?? 'pelanggan') . (! empty($po['ship_address']) ? ': ' . $po['ship_address'] : '')
    : 'Ke toko ' . $company['company_name'] . (! empty($po['ship_address']) ? ': ' . $po['ship_address'] : '');
?>
<?= $this->extend('pdf/layout') ?>

<?= $this->section('title') ?>Pesanan Pembelian <?= esc($number) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?= pdf_part('header', ['logo' => $logo, 'title' => 'PESANAN PEMBELIAN', 'meta' => [
    'No. PO'           => $number,
    'Tanggal'          => format_date_id($po['order_date']),
    'Diharapkan tiba'  => $po['expected_date'] ? format_date_id($po['expected_date']) : '',
    'Ref. pemasok'     => (string) ($po['vendor_reference'] ?? ''),
]]) ?>

<?= pdf_part('parties', [
    'company'  => $company,
    'customer' => $vendor,
    'toTitle'  => 'Kepada (pemasok)',
]) ?>

<p style="margin: 9pt 0 0">Dengan hormat, mohon dikirimkan barang / jasa berikut:</p>

<?= pdf_part('items', ['items' => $items]) ?>

<table style="margin-top: 6pt">
    <tr>
        <td style="width: 52%; padding-right: 12pt">
            <div class="section-title" style="margin-top: 0">Pengiriman</div>
            <div><?= esc($shipTo) ?></div>
            <div class="section-title">Terbilang</div>
            <div class="bold" style="font-style: italic"><?= esc(terbilang($po['grand_total'])) ?></div>
        </td>
        <td style="width: 48%">
            <table class="totals">
                <tr><td>Subtotal</td><td class="right nowrap"><?= esc(format_idr($po['subtotal'])) ?></td></tr>
                <tr><td>PPN</td><td class="right nowrap"><?= esc(format_idr($po['tax_total'])) ?></td></tr>
                <tr class="grand"><td>Total</td><td class="right nowrap"><?= esc(format_idr($po['grand_total'])) ?></td></tr>
            </table>
        </td>
    </tr>
</table>

<?php if (! empty($po['notes'])) : ?>
    <div class="section-title">Catatan</div>
    <div><?= nl2br(esc($po['notes'])) ?></div>
<?php endif ?>

<p class="small" style="margin: 8pt 0 0">Mohon cantumkan nomor PO ini pada surat jalan dan faktur. Harga sesuai pesanan ini; perubahan harga hanya berlaku setelah disetujui tertulis oleh kami.</p>

<div class="keep">
    <?= pdf_part('signatures', ['qr' => null, 'place' => $place, 'date' => $po['order_date'], 'blocks' => [
        ['title' => 'Pemasok', 'position' => $vendor['cl_organization_name'], 'name' => (string) ($po['vendor_contact'] ?? '')],
        ['title' => 'Hormat kami,', 'name' => $company['signatory_name'] ?? '', 'position' => trim(($company['signatory_position'] ?? '') . ' ' . $company['company_name'])],
    ]]) ?>
</div>

<?= $this->endSection() ?>
