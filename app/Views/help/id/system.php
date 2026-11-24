<?php if (user_can('users.manage')) : ?>
<h2 id="users">Pengguna dan grup</h2>
<ul>
    <li><strong>app_admin</strong>: sistem (pengguna, cadangan, penomoran, perhitungan, log audit).</li>
    <li><strong>management</strong>: seluruh bisnis dan semua persetujuan.</li>
    <li><strong>admin</strong>: administrasi bisnis tanpa persetujuan.</li>
    <li><strong>sales</strong>, <strong>finance</strong>, <strong>warehouse</strong>: sesuai tugasnya.</li>
</ul>
<p>Pengguna yang keluar diblokir, tidak dihapus.</p>
<?php endif ?>

<?php if (user_can('backups.manage')) : ?>
<h2 id="backups">Cadangan</h2>
<p>Pengaturan → Cadangan: buat, unduh, hapus. <strong>Pulihkan</strong> mengganti semua data (ketik RESTORE); cadangan pengaman dibuat dulu dan semua pengguna keluar. Setelah memulihkan, DBA memasang ulang pemicu proteksi. Simpan salinan di luar server.</p>
<?php endif ?>

<?php if (user_can('settings.system')) : ?>
<h2 id="numbering">Penomoran dan perhitungan</h2>
<p><strong>Penomoran dokumen</strong>: format nomor per jenis dokumen dengan contoh langsung; mengubah format tidak menomori ulang dokumen lama. <strong>Perhitungan</strong>: pajak per baris atau per total, pembulatan, rupiah bulat, desimal harga satuan; berlaku untuk dokumen baru dan draf.</p>
<?php endif ?>

<?php if (user_can('audit.view')) : ?>
<h2 id="audit">Log audit</h2>
<p>Setiap perubahan data bisnis tercatat: siapa, kapan, nilai lama → baru.</p>
<?php endif ?>

<h2 id="jobs">Tugas harian server</h2>
<p>Dijadwalkan sekali sehari (cron): <code>invoices:mark-overdue</code> (invoice jatuh tempo), <code>contracts:check</code> (status dan pengingat kontrak) dan <code>backup:create --prune</code>. <code>php spark app:check</code> memeriksa kesiapan server.</p>
