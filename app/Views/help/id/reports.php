<h2 id="aging">Umur piutang</h2>
<p>Invoice terbuka per sekolah atau per invoice, dikelompokkan menurut umur (belum jatuh tempo sampai lebih dari 90 hari). Menunjukkan pajak yang belum dipotong dan uang yang masih diharapkan.</p>

<h2 id="withholding">Rekonsiliasi potongan pajak</h2>
<p>Membandingkan potongan yang diharapkan dengan yang benar-benar dipotong per periode. Status: <strong>cocok</strong>, <strong>bukti belum ada</strong>, <strong>selisih</strong>, <strong>tidak dipotong</strong>, <strong>tak terduga</strong>. Gunakan untuk menagih bukti potong / NTPN dari bendahara.</p>

<h2 id="leadtime">Waktu proses</h2>
<p>Berapa lama setiap langkah pesanan berlangsung (penawaran, persetujuan, invoice, pembayaran, pengiriman): rata-rata, median, tercepat dan terlambat, lalu satu baris per pesanan.</p>

<?php if (user_can('costs.view')) : ?>
<h2 id="vendors">Kinerja pemasok</h2>
<p>Jumlah PO, nilai, konfirmasi, ketepatan waktu, rata-rata keterlambatan, tingkat pemenuhan dan perubahan harga per pemasok.</p>
<?php endif ?>

<h2 id="csv">Ekspor</h2>
<p>Setiap laporan dapat diunduh sebagai CSV yang langsung terbuka di Excel dengan format Indonesia.</p>
