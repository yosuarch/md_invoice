<h2 id="create">Membuat surat jalan</h2>
<p>Dari invoice yang sudah terbit: <strong>Buat surat jalan</strong>, pilih baris barang dan jumlahnya (pengiriman sebagian boleh). Alamat pengiriman disalin dari sekolah dan dapat diubah.</p>
<?php if (user_can('purchases.manage')) : ?>
<p><strong>Sumber:</strong> setiap baris dapat dibagi antara stok sendiri dan pemasok (<strong>Bagi</strong>). Setiap bagian pemasok menjadi draf PO untuk pengiriman ini, langsung ke sekolah atau ke toko kita. Barang yang dikirim pemasok ke toko harus dicatat diterima di PO sebelum dikirim.</p>
<?php endif ?>

<h2 id="status">Status dan pelacakan</h2>
<ul>
    <li><strong>Disiapkan</strong> → <strong>Dikirim</strong> (tanggal kirim, kurir, nomor resi) → <strong>Diterima</strong> (nama penerima, tanggal).</li>
    <li>Tambahkan pembaruan pelacakan (lokasi, keterlambatan) kapan saja selama pengiriman terbuka.</li>
    <li>Diambil di toko? Langsung tandai diterima.</li>
    <li>Batal: <strong>Batalkan</strong> dengan alasan; surat jalan tidak dihapus.</li>
</ul>

<h2 id="documents">Dokumen</h2>
<p>Cetak <strong>Surat Jalan</strong> dan <strong>Berita Acara Serah Terima (BAST)</strong> untuk ditandatangani sekolah. Scan yang sudah ditandatangani dapat diunggah sebagai lampiran.</p>

<?php if (user_can('purchases.receive')) : ?>
<h2 id="dropship">Barang dikirim langsung oleh pemasok</h2>
<p>Bila pemasok mengirim langsung ke sekolah, setelah surat jalan diterima klik <strong>Catat penerimaan pemasok dari BAST ini</strong>: penerimaan PO yang dibuat untuk surat jalan ini (dan PO langsung lama dari pesanan) tercatat sesuai jumlah yang diterima sekolah.</p>
<?php endif ?>
