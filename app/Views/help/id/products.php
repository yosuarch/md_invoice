<h2 id="product">Produk</h2>
<ul>
    <li>Judul, jenis <strong>barang / jasa</strong> (menentukan PPh 22 atau PPh 23), satuan, kategori, gambar dan deskripsi bawaan.</li>
    <li>Harga dapat diketik belum atau sudah termasuk pajak. <strong>Harga minimum</strong> (belum termasuk pajak): harga di bawahnya perlu persetujuan manajemen.</li>
    <li>SKU dibuat otomatis dan tidak dapat diubah.</li>
    <li>Hanya produk <strong>aktif</strong> yang dapat dipilih di dokumen. Tombol <strong>Aktifkan / Nonaktifkan</strong> di daftar produk atau halaman produk mengubahnya tanpa membuka form edit. Produk katalog dimuat nonaktif: saring Status = Nonaktif, periksa harganya, lalu aktifkan.</li>
</ul>

<h2 id="variants">Varian</h2>
<p>Ukuran, ketebalan, warna, …: setiap varian punya SKU, harga dan gambar sendiri. Bila produk punya varian aktif, baris dokumen harus memilih varian. Varian yang sudah dipakai tidak dapat dihapus: nonaktifkan saja.</p>

<h2 id="old">Dokumen lama tidak berubah</h2>
<p>Setiap baris dokumen menyimpan judul, harga dan pajak saat dibuat. Mengubah harga produk tidak mengubah penawaran atau invoice yang sudah ada.</p>

<?php if (user_can('costs.view')) : ?>
<h2 id="sources">Sumber pemasok (internal)</h2>
<p>Kartu <strong>Sumber</strong> di halaman produk: pemasok, harga beli, waktu kirim, tanggal penawaran dan masa berlakunya (merah = kedaluwarsa), pemasok utama, serta harga di PO terakhir. Data biaya tidak pernah dicetak di dokumen sekolah.</p>
<?php endif ?>
