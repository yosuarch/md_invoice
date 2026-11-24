<h2 id="record">Mencatat pembayaran</h2>
<ol>
    <li>Di invoice: <strong>Catat pembayaran</strong>. Isi tanggal, uang yang diterima, metode dan rekening.</li>
    <li>Tambahkan pajak yang dipotong bendahara (PPN, PPh) dengan nomor <strong>bukti potong / NTPN</strong>. Nomor bukti dapat dilengkapi kemudian.</li>
    <li>Status invoice berubah otomatis: dibayar sebagian atau lunas. Setiap pembayaran mendapat <strong>kwitansi</strong> (KW) untuk dicetak.</li>
</ol>

<h2 id="overpayment">Kelebihan bayar dan refund</h2>
<p>Pembayaran di atas sisa tagihan harus dikonfirmasi; kelebihannya menjadi saldo kredit. <strong>Refund</strong> mengembalikan saldo kredit, paling banyak uang tunai yang diterima. Pajak yang sudah dipotong bendahara tidak dikembalikan oleh toko: bendahara mengoreksinya sendiri di kantor pajak.</p>

<?php if (user_can('payments.reverse')) : ?>
<h2 id="reverse">Membatalkan pembayaran</h2>
<p>Transfer gagal atau salah catat? <strong>Batalkan</strong> dengan alasan. Pembayaran tetap terlihat (dicoret), jumlah dan status invoice dihitung ulang. Batalkan refund terlebih dahulu bila ada.</p>
<?php endif ?>
