<h2 id="create">Membuat penawaran</h2>
<ol>
    <li><strong>Penawaran → Penawaran baru</strong>. Pilih sekolah (atau <strong>Sekolah baru</strong>), kontak, sumber dana dan sales.</li>
    <li>Bila sekolah punya satu kontrak aktif, kontrak itu terpilih otomatis di <strong>Bagian dari kontrak</strong> (pilih "Bukan bagian kontrak" untuk melepasnya). Harga sepakat kontrak muncul di pencarian produk.</li>
    <li>Tambah produk: judul, satuan, harga dan pajak disalin dari produk. Per baris dapat diubah: deskripsi, jumlah, harga, diskon dan pajak. Pilih apakah harga yang diketik <strong>belum</strong> atau <strong>sudah termasuk pajak</strong>.</li>
    <li>Isi nomor referensi ARKAS / RAB sekolah, syarat pembayaran, pengiriman dan tanggal berlaku.</li>
</ol>

<h2 id="status">Status dan negosiasi</h2>
<ul>
    <li><strong>Draf</strong>: masih bisa diubah.</li>
    <li><strong>Diajukan</strong>: dikirim ke sekolah. Setiap pengiriman disimpan sebagai revisi (PDF menunjukkan nomor revisi).</li>
    <li><strong>Ditinjau</strong>: sekolah meminta perubahan. Catat permintaannya, ubah penawaran, lalu <strong>Simpan &amp; kirim revisi</strong>. Kartu Negosiasi membandingkan setiap revisi.</li>
    <li><strong>Disetujui toko</strong> (oleh manajemen), atau dibatalkan oleh sekolah / toko.</li>
</ul>

<h2 id="minimum">Harga di bawah minimum</h2>
<p>Baris dengan harga di bawah harga minimum produk tetap disimpan, tetapi perlu persetujuan manajemen (lencana "Minimum"). Selama menunggu atau ditolak, penawaran tidak dapat dikirim atau disetujui.</p>

<h2 id="spk">PDF, SPK dan adendum</h2>
<ul>
    <li><strong>Surat Penawaran Harga</strong> dicetak dari tombol PDF.</li>
    <li>Setelah disetujui: buat <strong>Surat Perintah Kerja (SPK)</strong> dengan penandatangan kedua pihak. Surat pesanan sekolah diunggah sebagai lampiran dan nomornya dicatat.</li>
    <li>Harga berubah setelah SPK? <strong>Perubahan harga (adendum SPK)</strong> dengan alasan, hanya sebelum invoice. Revisi dikirim lagi ke sekolah dan disetujui manajemen; adendum tercatat dan dapat dicetak.</li>
</ul>

<h2 id="next">Setelah disetujui</h2>
<ul>
    <?php if (user_can('invoices.manage')) : ?><li><strong>Buat invoice</strong>: semua baris disalin.</li><?php endif ?>
    <?php if (user_can('purchases.manage')) : ?><li><strong>Pesan ke pemasok</strong>: buat PO untuk baris yang dibeli dari pemasok.</li><?php endif ?>
    <?php if (user_can('contracts.manage')) : ?><li><strong>Buat kontrak</strong>: jadikan pesanan ini kontrak (misalnya pesanan berulang atau proyek dengan termin).</li><?php endif ?>
    <li><strong>Laporan gabungan</strong> setelah pesanan selesai (ditagih, dibayar, dikirim).</li>
</ul>
