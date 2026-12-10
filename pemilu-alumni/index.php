<?php
require __DIR__ . '/lib/app.php';

$status = setting('status');
$tahap = tahap_aktif();
$total = (int)db()->query('SELECT COUNT(*) FROM pemilih')->fetchColumn();
$t1 = (int)db()->query('SELECT COUNT(*) FROM pemilih WHERE sudah_tahap1 = 1')->fetchColumn();
$t2 = (int)db()->query('SELECT COUNT(*) FROM pemilih WHERE sudah_tahap2 = 1')->fetchColumn();
$jml_angkatan = count(daftar_angkatan());
$jml_kandidat = (int)db()->query('SELECT COUNT(*) FROM kandidat WHERE lolos = 1')->fetchColumn();
$jml_bakal = (int)db()->query('SELECT COUNT(*) FROM kandidat')->fetchColumn();

$urutan = array_keys(STATUS_LABEL);
$posisi = array_search($status, $urutan, true);

header_html('Beranda', 'index.php');
?>
<section class="hero">
    <p class="eyebrow">Ikatan Keluarga Pondok Pesantren Madinatunnajah</p>
    <h1><?= e(setting('nama_pemilihan')) ?></h1>
    <p class="lead">Periode <?= e(setting('periode')) ?>. <strong>Seluruh alumni dari semua angkatan berhak memilih</strong>, masing-masing dengan token pribadi. Satu alumni, satu suara. Suara Anda rahasia, hasilnya terbuka untuk semua.</p>
    <div class="status-pill status-<?= e($status) ?>"><?= e(STATUS_LABEL[$status] ?? $status) ?></div>
    <?php if ($tahap): ?>
        <p><a class="btn btn-utama btn-besar" href="pilih.php">Beri Suara Sekarang</a></p>
    <?php elseif ($status === 'voting' && setting('mulai') && date('Y-m-d\TH:i') < setting('mulai')): ?>
        <p class="muted">Pemungutan suara dibuka <?= e(date('d M Y, H:i', strtotime(setting('mulai')))) ?> WIB.</p>
    <?php endif; ?>
    <?php if (setting('pengumuman')): ?>
        <div class="pengumuman"><?= nl2br(e(setting('pengumuman'))) ?></div>
    <?php endif; ?>
</section>

<section class="grid-4 stats">
    <div class="stat"><span class="stat-angka"><?= number_format($total, 0, ',', '.') ?></span><span class="stat-label">Alumni terdaftar (DPT)</span></div>
    <div class="stat"><span class="stat-angka"><?= $jml_angkatan ?></span><span class="stat-label">Angkatan</span></div>
    <div class="stat"><span class="stat-angka"><?= $jml_kandidat ?: $jml_bakal ?></span><span class="stat-label"><?= $jml_kandidat ? 'Kandidat ketua' : 'Bakal calon' ?></span></div>
    <div class="stat"><span class="stat-angka"><?= $total ? round(($status === 'penjaringan' ? $t1 : $t2) / $total * 100) : 0 ?>%</span><span class="stat-label">Partisipasi <?= $status === 'penjaringan' ? 'tahap 1' : 'tahap 2' ?></span></div>
</section>

<section class="kartu">
    <h2>Alur Pemilihan</h2>
    <ol class="alur">
        <?php
        $langkah = [
            'persiapan' => ['Persiapan', 'Panitia menyusun Daftar Pemilih Tetap (DPT) berisi seluruh alumni, lalu setiap alumni mendapat token pribadi berlabel angkatan lewat koordinator angkatannya.'],
            'penjaringan' => ['Tahap 1: Penjaringan', 'Seluruh alumni ikut memilih, masing-masing memilih bakal calon dari angkatannya sendiri. Setiap angkatan menghasilkan satu wakil.'],
            'jeda' => ['Penetapan Kandidat', 'Peraih suara terbanyak tiap angkatan ditetapkan sebagai kandidat ketua dan mendapat nomor urut.'],
            'voting' => ['Tahap 2: Pemilihan Umum', 'Seluruh alumni dari semua angkatan (bukan perwakilan) memilih satu ketua dari para kandidat.'],
            'selesai' => ['Pengumuman', 'Hasil akhir, rantai bukti suara, dan jejak aktivitas panitia dibuka untuk diperiksa siapa saja.'],
        ];
        foreach ($langkah as $k => [$judul, $isi]):
            $i = array_search($k, $urutan, true);
            $cls = $i < $posisi ? 'lewat' : ($i === $posisi ? 'sekarang' : '');
        ?>
            <li class="<?= $cls ?>"><strong><?= e($judul) ?></strong><span><?= e($isi) ?></span></li>
        <?php endforeach; ?>
    </ol>
</section>

<section class="grid-2">
    <div class="kartu">
        <h2>Cara Memberi Suara</h2>
        <ol class="daftar">
            <li>Setiap alumni mendapat <strong>token pribadi</strong> berlabel angkatan (contoh: <code>07-K7QX-M2PA</code>) dari koordinator angkatannya. Semua alumni memilih sendiri-sendiri, bukan diwakilkan.</li>
            <li>Buka menu <a href="pilih.php">Beri Suara</a>, masukkan token, lalu pastikan nama dan angkatan Anda benar.</li>
            <li>Pilih satu kandidat, konfirmasi, selesai. Token hanya bisa dipakai sekali per tahap.</li>
            <li>Simpan <strong>kode bukti</strong> yang muncul. Lewat menu <a href="cek.php">Cek Bukti</a> Anda bisa memastikan suara Anda ikut dihitung.</li>
        </ol>
    </div>
    <div class="kartu">
        <h2>Kenapa Bisa Dipercaya?</h2>
        <ul class="daftar">
            <li><strong>Rahasia:</strong> kotak suara tidak menyimpan identitas maupun waktu memilih, jadi panitia pun tidak tahu siapa memilih siapa.</li>
            <li><strong>Satu orang satu suara:</strong> setiap token terikat ke satu nama di DPT dan terkunci begitu dipakai.</li>
            <li><strong>Anti manipulasi:</strong> setiap suara dirantai dengan kode hash. Kalau ada satu suara saja yang diubah atau dihapus, rantainya putus dan langsung ketahuan.</li>
            <li><strong>Terbuka:</strong> perolehan suara, partisipasi per angkatan, dan semua aktivitas panitia bisa dilihat di <a href="hasil.php">Hasil &amp; Transparansi</a>.</li>
        </ul>
    </div>
</section>
<?php footer_html();
