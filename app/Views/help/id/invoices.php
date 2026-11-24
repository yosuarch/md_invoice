<h2 id="create">Membuat invoice</h2>
<p>Dari penawaran yang disetujui: <strong>Buat invoice</strong>. Semua baris disalin, tidak perlu mengetik ulang. Draf masih dapat diubah: alamat penagihan, ongkos kirim, rekening bank, catatan. Satu penawaran hanya punya satu invoice yang berlaku.</p>

<h2 id="issue">Menerbitkan</h2>
<ul>
    <li><strong>Terbitkan</strong>: invoice mendapat nomor INV dan tanggal jatuh tempo, lalu terkunci.</li>
    <li>Perkiraan potongan oleh bendahara dihitung dari aturan pajak (PPN dipungut, PPh 22, PPh 23, PPh final UMKM) menurut status sekolah, sumber dana dan jenis barang / jasa. PDF menunjukkan jumlah bersih yang diharapkan.</li>
    <li>Invoice yang belum lunas setelah jatuh tempo otomatis menjadi <strong>Jatuh tempo</strong>.</li>
</ul>

<h2 id="correct">Koreksi setelah terbit</h2>
<ul>
    <?php if (user_can('credit_notes.manage')) : ?><li><strong>Nota kredit</strong>: retur, koreksi harga atau pembatalan, per baris. Mengkredit semuanya membuat invoice <strong>Dibatalkan</strong>; uang yang sudah dibayar dikembalikan dengan refund.</li><?php endif ?>
    <li><strong>Void</strong> (manajemen, dengan alasan): hanya bila belum ada pembayaran, potongan pajak atau nota kredit. Nomornya tetap terpakai dan penawarannya dapat ditagih lagi.</li>
</ul>

<h2 id="stages">Invoice per termin</h2>
<p>Untuk kontrak dengan jadwal pembayaran, invoice dibuat per termin dari halaman kontrak (uang muka, termin setelah BAST, retensi).</p>
