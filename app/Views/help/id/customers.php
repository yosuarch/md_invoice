<h2 id="schools">Sekolah</h2>
<ul>
    <li>Data penting: <strong>NPSN</strong>, jenjang dan status <strong>negeri / swasta</strong>. Status menentukan pajak yang dipotong bendahara.</li>
    <li>Alamat dipilih dengan dropdown provinsi → kabupaten / kota → kecamatan; desa dan jalan ditulis di baris alamat. Satu alamat penagihan dan satu alamat pengiriman utama.</li>
    <?php if (user_can('customers.manage')) : ?><li>Buat dan ubah sekolah dari menu <strong>Sekolah</strong>.</li><?php endif ?>
    <?php if (user_can('proposals.manage')) : ?><li>Sekolah baru juga dapat dibuat langsung dari formulir penawaran dengan tombol <strong>Sekolah baru</strong>.</li><?php endif ?>
</ul>

<h2 id="contacts">Orang kontak</h2>
<ul>
    <li>Satu orang disimpan sekali dan dapat terhubung ke beberapa sekolah dengan peran (kepala sekolah, bendahara, operator, komite, …).</li>
    <li>Tambah kontak di halaman sekolah: pilih orang yang sudah ada atau isi orang baru. Tandai nomor yang aktif di WhatsApp agar muncul tombol WhatsApp.</li>
    <li>Satu kontak utama per sekolah. Orang yang pindah: isi <strong>keluar pada</strong>; kontak yang sudah dipakai di penawaran tidak dihapus.</li>
    <li>Kepala sekolah dengan NIP otomatis menjadi penandatangan pihak sekolah di SPK dan kontrak.</li>
</ul>

<h2 id="reps">Sales</h2>
<p>Sekolah ditugaskan ke sales. Pengguna sales hanya melihat sekolahnya sendiri beserta dokumennya. Memilih sales di penawaran atau invoice otomatis menugaskan sekolah itu ke sales tersebut.</p>
