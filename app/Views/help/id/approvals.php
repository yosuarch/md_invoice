<p>Persetujuan dipegang manajemen (app administrator sebagai cadangan). Semuanya tercatat di log audit.</p>

<?php if (user_can('proposals.approve')) : ?>
<h2 id="proposals">Penawaran dan harga</h2>
<ul>
    <li><strong>Setujui</strong> penawaran yang diajukan / ditinjau (boleh penawaran sendiri; tercatat).</li>
    <li><strong>Harga di bawah minimum</strong>: kartu Persetujuan harga di penawaran; setujui (catatan opsional) atau tolak (alasan wajib, pembuat diberi tahu). Filter "Menunggu persetujuan harga" di daftar penawaran.</li>
    <li><strong>Adendum SPK</strong>: revisi harga setelah SPK disetujui lagi oleh Anda.</li>
</ul>

<h2 id="money">Invoice dan pembayaran</h2>
<ul>
    <li><strong>Void</strong> invoice tanpa pembayaran / nota kredit, dengan alasan.</li>
    <li><strong>Batalkan pembayaran atau refund</strong> yang gagal / salah, dengan alasan.</li>
</ul>

<h2 id="contracts">Kontrak</h2>
<p>Setujui draf (nomor KTR), aktifkan tanpa scan bila perlu, catat adendum, selesaikan atau akhiri kontrak.</p>
<?php endif ?>

<h2 id="deletions">Penghapusan dengan persetujuan</h2>
<p>Hanya data yang belum dipakai (sekolah, kontak, produk, pemasok) dan draf tanpa nomor dapat dihapus. Draf penawaran yang belum pernah dikirim (belum bernomor) cukup <strong>dibuang</strong> oleh pembuatnya. Selain itu: app administrator <strong>mengajukan</strong> penghapusan dengan alasan; pengguna lain dengan hak persetujuan <strong>menyetujui atau menolak</strong> (empat mata). Data yang dihapus masuk <strong>Tempat sampah</strong> dan dapat dipulihkan.</p>
