<h2 id="start">Memulai ekspor</h2>
<p>Buka <strong>Ekspor data</strong> lalu pilih kumpulan data. Setiap kumpulan data berisi satu baris per data: misalnya <em>Invoice</em> satu baris per invoice, <em>Baris invoice</em> satu baris per baris invoice. Pilih kumpulan data dengan baris yang Anda butuhkan.</p>

<h2 id="columns">Memilih kolom</h2>
<p>Centang kolom di sebelah kiri. Selain kolom data itu sendiri, Anda dapat menambah kolom dari data terkait (misalnya sekolah, penawaran atau invoice dari sebuah baris). Kolom tampil di sebelah kanan sesuai urutan di file; pindahkan dengan tombol panah. Gunakan kotak pencarian untuk menemukan kolom dengan cepat.</p>

<h2 id="filters">Filter</h2>
<p>Tambahkan filter rentang tanggal, status, sekolah, nilai dan lainnya. Pratinjau di bawah menampilkan baris pertama dan jumlah baris file. Anda hanya mendapat data yang boleh Anda lihat di aplikasi; data yang dihapus tidak ikut.</p>

<h2 id="format">Excel atau CSV</h2>
<p><strong>Excel (.xlsx)</strong> menyimpan nilai sebagai angka dan tanggal sebagai tanggal asli, sehingga langsung bisa dijumlah dan diurutkan. <strong>CSV</strong> memakai titik koma dan koma desimal untuk Excel dengan pengaturan Indonesia.</p>
<?php if (user_can('export.raw')) : ?>
<p><strong>Nilai mentah</strong> mengekspor kode, nama huruf kecil dan tanggal ISO sesuai tersimpan, dengan kunci kolom sebagai judul: gunakan untuk memindahkan data ke sistem lain.</p>
<?php endif ?>

<h2 id="templates">Templat</h2>
<p>Simpan pilihan kolom dan filter yang sering dipakai sebagai <strong>templat</strong>. Templat yang dibagikan tampil untuk semua rekan yang boleh mengekspor; masing-masing tetap hanya melihat kolom dan data sesuai hak aksesnya. Anda hanya dapat mengubah atau menghapus templat milik sendiri.</p>

<h2 id="audit">Perlu diketahui</h2>
<p>Setiap unduhan dicatat di log audit (kumpulan data, kolom, filter, jumlah baris). Satu ekspor berisi paling banyak 100.000 baris; persempit rentang tanggal bila lebih. Harga beli dan margin hanya tampil untuk pengguna yang boleh melihat biaya.</p>
