<h2 id="own">Tugas sendiri</h2>
<ol>
    <li>Buka <strong>Tugas → Tugas baru</strong>.</li>
    <li>Isi tugas, tanggal jatuh tempo dan prioritas. Sekolah, penawaran atau invoice boleh dikosongkan.</li>
    <li>Tanpa sekolah, tugas bersifat pribadi: hanya Anda (dan pemberi tugas) yang melihatnya.</li>
</ol>
<p>Selesai? Klik <strong>Tandai selesai</strong> dan tulis hasilnya. Tugas terlambat ditandai merah.</p>

<?php if (user_can('tasks.assign')) : ?>
<h2 id="assign">Memberi tugas kepada orang lain</h2>
<p>Pilih orangnya di <strong>Tugaskan ke</strong>. Penerima mendapat notifikasi; Anda mendapat notifikasi saat tugas selesai. Filter "Diberikan oleh saya" dan "Semua" menampilkan tugas tim; kartu <strong>Tugas terlambat</strong> di dasbor menunjukkan yang tertinggal.</p>
<?php endif ?>

<?php if (user_can('crm.view')) : ?>
<h2 id="activities">Aktivitas dan tindak lanjut sekolah</h2>
<ul>
    <li>Di halaman sekolah, penawaran, invoice atau kontrak: <strong>Catat aktivitas</strong> (telepon, kunjungan, WhatsApp, email, rapat, catatan), boleh sekaligus dengan tindak lanjut berikutnya.</li>
    <li><strong>Rencanakan tindak lanjut</strong> untuk mengingatkan diri sendiri, misalnya menagih atau menanyakan penawaran.</li>
    <li>Menu <strong>Aktivitas</strong> menampilkan semua aktivitas sekolah dengan filter terbuka / terlambat / hari ini.</li>
</ul>
<?php endif ?>

<h2 id="automatic">Tugas otomatis</h2>
<p>Aplikasi membuat tugas berprioritas tinggi untuk pemilik kontrak (sales kontrak, atau pembuatnya) 30 hari sebelum kontrak berakhir, dan saat nilai kontrak terpakai 80 % dan 100 %.</p>
