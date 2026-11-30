<h2 id="create">Membuat penawaran</h2>
<ol>
    <li><strong>Penawaran → Penawaran baru</strong>. Pilih sekolah (atau <strong>Sekolah baru</strong>), kontak, sumber dana dan sales. Isian yang masih kosong diisi dengan pilihan biasa sekolah itu (sumber dana, pengiriman dan syarat pembayaran dari penawaran terakhirnya); ubah bila perlu.</li>
    <li>Bila sekolah punya satu kontrak aktif, kontrak itu terpilih otomatis di <strong>Bagian dari kontrak</strong> (pilih "Bukan bagian kontrak" untuk melepasnya). Harga sepakat kontrak muncul di pencarian produk. Pesanan baru dari halaman kontrak dimulai dengan produk yang disepakati (jumlah 1) dan berlaku paling lama sampai kontrak berakhir.</li>
    <li>Tambah produk: judul, satuan, harga dan pajak disalin dari produk. Per baris dapat diubah: deskripsi, jumlah, harga, diskon dan pajak. Pilih apakah harga yang diketik <strong>belum</strong> atau <strong>sudah termasuk pajak</strong>.</li>
    <li>Isi nomor referensi ARKAS / RAB sekolah, syarat pembayaran, pengiriman dan tanggal berlaku.</li>
    <li>Pesanan sama seperti sebelumnya? <strong>Duplikat</strong> pada penawaran membuka penawaran baru dengan sekolah, data dan baris yang sama dengan <strong>harga hari ini</strong> (produk tidak aktif dilewati). Tidak ada yang tersimpan sebelum Anda menyimpannya.</li>
</ol>

<h2 id="status">Status dan negosiasi</h2>
<ul>
    <li><strong>Draf</strong>: masih bisa diubah. Draf belum punya nomor penawaran ("Draf #12"); nomor diberikan saat <strong>pertama kali dikirim</strong>. Draf yang belum pernah dikirim dapat <strong>dibuang</strong> oleh pembuatnya (masuk tempat sampah).</li>
    <li><strong>Diajukan</strong>: dikirim ke sekolah. Setiap pengiriman disimpan sebagai revisi (PDF menunjukkan nomor revisi). Pengiriman membuat <strong>tindak lanjut telepon</strong> untuk sales beberapa hari kemudian dan memberi tahu manajemen bahwa ada penawaran menunggu persetujuan.</li>
    <li><strong>Ditinjau</strong>: sekolah meminta perubahan. Catat permintaannya, ubah penawaran, lalu <strong>Simpan &amp; kirim revisi</strong>. Kartu Negosiasi membandingkan setiap revisi.</li>
    <li><strong>Disetujui toko</strong> (oleh manajemen), atau dibatalkan oleh sekolah / toko.</li>
    <li>Beberapa hari sebelum penawaran terkirim berakhir, pemiliknya mendapat <strong>tugas pengingat</strong>: hubungi sekolah, kirim revisi dengan tanggal berlaku baru, atau tutup. Tidak ada yang dibatalkan otomatis. Saring daftar dengan <strong>Segera berakhir</strong>.</li>
</ul>

<h2 id="minimum">Harga di bawah minimum</h2>
<p>Baris dengan harga di bawah harga minimum produk tetap disimpan, tetapi perlu persetujuan manajemen (lencana "Minimum"). Selama menunggu atau ditolak, penawaran tidak dapat dikirim atau disetujui.</p>

<h2 id="spk">PDF, SPK dan adendum</h2>
<ul>
    <li><strong>Surat Penawaran Harga</strong> dicetak dari tombol PDF.</li>
    <li>Harga berubah setelah SPK? <strong>Perubahan harga (adendum SPK)</strong> dengan alasan, hanya sebelum invoice. Revisi dikirim lagi ke sekolah dan disetujui manajemen; adendum tercatat dan dapat dicetak.</li>
</ul>

<h2 id="next">Setelah disetujui</h2>
<p>Kartu <strong>Langkah berikutnya</strong> pada penawaran yang disetujui menunjukkan apa yang sudah dan belum dikerjakan:</p>
<ul>
    <li><strong>Surat Perintah Kerja (SPK)</strong>, opsional: <strong>Buat SPK</strong> mengisinya dengan satu klik dari penawaran, kepala sekolah dan profil perusahaan (dapat diubah setelahnya); bila penandatangan belum ada, formulir dibuka. Surat pesanan sekolah diunggah sebagai lampiran.</li>
    <?php if (user_can('invoices.manage')) : ?><li><strong>Invoice</strong>: <strong>Buat invoice</strong> menyalin semua baris. Pesanan dari kontrak dengan jadwal pembayaran ditagih per termin di halaman kontrak.</li><?php endif ?>
    <?php if (user_can('contracts.manage')) : ?><li><strong>Kontrak</strong>, opsional: jadikan pesanan ini kontrak (pesanan berulang dengan harga sepakat, atau proyek dengan termin).</li><?php endif ?>
    <?php if (user_can('purchases.manage')) : ?><li>PO ke pemasok dibuat dari <strong>surat jalan</strong> (pembagian sumber per baris).</li><?php endif ?>
    <li><strong>Laporan gabungan</strong> setelah pesanan selesai (ditagih, dibayar, dikirim).</li>
</ul>
