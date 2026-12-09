<?php
require __DIR__ . '/lib/app.php';

$status = setting('status');
$live = setting('hasil_live') === '1';
$buka_t1 = in_array($status, ['jeda', 'voting', 'selesai'], true) || ($status === 'penjaringan' && $live);
$buka_t2 = $status === 'selesai' || ($status === 'voting' && $live);

// Unduh isi kotak suara (CSV) untuk dihitung ulang secara mandiri oleh siapa pun.
if (isset($_GET['unduh'])) {
    $tahap = (int)$_GET['unduh'];
    if (($tahap === 1 && !$buka_t1) || ($tahap === 2 && !$buka_t2) || !in_array($tahap, [1, 2], true)) {
        http_response_code(403);
        exit('Data belum dibuka.');
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="kotak-suara-tahap' . $tahap . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['urutan', 'tahap', 'angkatan', 'kandidat_id', 'kandidat', 'kode_bukti', 'hash_sebelum', 'hash']);
    $st = db()->prepare('SELECT s.*, k.nama FROM suara s JOIN kandidat k ON k.id = s.kandidat_id WHERE s.tahap = ? ORDER BY s.id');
    $st->execute([$tahap]);
    foreach ($st as $r) {
        fputcsv($out, [$r['id'], $r['tahap'], $r['angkatan'], $r['kandidat_id'], $r['nama'], $r['kode_bukti'], $r['hash_sebelum'], $r['hash']]);
    }
    exit;
}

$dpt = (int)db()->query('SELECT COUNT(*) FROM pemilih')->fetchColumn();
$sudah1 = (int)db()->query('SELECT COUNT(*) FROM pemilih WHERE sudah_tahap1 = 1')->fetchColumn();
$sudah2 = (int)db()->query('SELECT COUNT(*) FROM pemilih WHERE sudah_tahap2 = 1')->fetchColumn();
$suara1 = (int)db()->query('SELECT COUNT(*) FROM suara WHERE tahap = 1')->fetchColumn();
$suara2 = (int)db()->query('SELECT COUNT(*) FROM suara WHERE tahap = 2')->fetchColumn();
[$rantai_ok, $jml_rantai, $rusak_di] = verifikasi_rantai();

$partisipasi = db()->query('SELECT angkatan, COUNT(*) dpt, SUM(sudah_tahap1) t1, SUM(sudah_tahap2) t2 FROM pemilih GROUP BY angkatan')->fetchAll();
usort($partisipasi, fn($a, $b) => strnatcmp($a['angkatan'], $b['angkatan']));

$hasil2 = db()->query('SELECT k.*, (SELECT COUNT(*) FROM suara s WHERE s.tahap = 2 AND s.kandidat_id = k.id) suara
    FROM kandidat k WHERE k.lolos = 1 ORDER BY suara DESC, nomor_urut')->fetchAll();

$rows1 = db()->query('SELECT k.*, (SELECT COUNT(*) FROM suara s WHERE s.tahap = 1 AND s.kandidat_id = k.id) suara
    FROM kandidat k ORDER BY angkatan, suara DESC, id')->fetchAll();
$hasil1 = [];
foreach ($rows1 as $r) $hasil1[$r['angkatan']][] = $r;
uksort($hasil1, 'strnatcmp');

$log = db()->query('SELECT * FROM log ORDER BY id DESC LIMIT 100')->fetchAll();

function persen(int $a, int $b): string
{
    return $b ? number_format($a / $b * 100, 1, ',', '.') . '%' : '0%';
}

header_html('Hasil & Transparansi', 'hasil.php');
?>
<h1>Hasil &amp; Transparansi</h1>
<p class="lead">Halaman ini terbuka untuk semua alumni. Muat ulang untuk melihat angka terbaru. Diperbarui <?= date('d M Y, H:i') ?> WIB.</p>

<section class="grid-4 stats">
    <div class="stat"><span class="stat-angka"><?= number_format($dpt, 0, ',', '.') ?></span><span class="stat-label">DPT</span></div>
    <div class="stat"><span class="stat-angka"><?= number_format($sudah1, 0, ',', '.') ?></span><span class="stat-label">Memilih di Tahap 1 (<?= persen($sudah1, $dpt) ?>)</span></div>
    <div class="stat"><span class="stat-angka"><?= number_format($sudah2, 0, ',', '.') ?></span><span class="stat-label">Memilih di Tahap 2 (<?= persen($sudah2, $dpt) ?>)</span></div>
    <div class="stat <?= $rantai_ok && $suara1 === $sudah1 && $suara2 === $sudah2 ? 'stat-ok' : 'stat-bahaya' ?>">
        <span class="stat-angka"><?= $rantai_ok && $suara1 === $sudah1 && $suara2 === $sudah2 ? 'UTUH' : 'CEK!' ?></span>
        <span class="stat-label">Integritas kotak suara</span>
    </div>
</section>

<section class="kartu">
    <h2>Tahap 2: Perolehan Suara Ketua</h2>
    <?php if (!$hasil2): ?>
        <p class="muted">Kandidat ketua belum ditetapkan.</p>
    <?php elseif (!$buka_t2): ?>
        <p class="muted">Perolehan suara akan dibuka <?= $status === 'voting' ? 'setelah pemungutan suara ditutup' : 'saat Tahap 2 berjalan' ?>. Partisipasi tetap bisa dipantau di bawah.</p>
    <?php else: ?>
        <p class="muted"><?= $status === 'selesai' ? 'Hasil akhir.' : 'Hitung cepat sementara, pemungutan suara masih berjalan.' ?> Total <?= number_format($suara2, 0, ',', '.') ?> suara sah.</p>
        <div class="bars">
            <?php $max = max(1, ...array_map(fn($k) => (int)$k['suara'], $hasil2));
            foreach ($hasil2 as $i => $k): ?>
                <div class="bar-baris <?= $i === 0 && $k['suara'] > 0 ? 'unggul' : '' ?>">
                    <div class="bar-label"><span class="nomor kecil"><?= (int)$k['nomor_urut'] ?></span> <?= e($k['nama']) ?> <small>Angk. <?= e($k['angkatan']) ?></small></div>
                    <div class="bar-track"><div class="bar-isi" style="width: <?= $k['suara'] / $max * 100 ?>%"></div></div>
                    <div class="bar-nilai"><?= number_format((int)$k['suara'], 0, ',', '.') ?> <small><?= persen((int)$k['suara'], $suara2) ?></small></div>
                </div>
            <?php endforeach; ?>
        </div>
        <p><a class="btn btn-kecil" href="hasil.php?unduh=2">Unduh isi kotak suara Tahap 2 (CSV)</a></p>
    <?php endif; ?>
</section>

<section class="kartu">
    <h2>Partisipasi per Angkatan</h2>
    <div class="tabel-wrap">
        <table>
            <thead><tr><th>Angkatan</th><th class="angka">DPT</th><th class="angka">Tahap 1</th><th class="angka">Tahap 2</th><th>Partisipasi Tahap 2</th></tr></thead>
            <tbody>
                <?php foreach ($partisipasi as $p): ?>
                    <tr>
                        <td><?= e($p['angkatan']) ?></td>
                        <td class="angka"><?= (int)$p['dpt'] ?></td>
                        <td class="angka"><?= (int)$p['t1'] ?> <small class="muted"><?= persen((int)$p['t1'], (int)$p['dpt']) ?></small></td>
                        <td class="angka"><?= (int)$p['t2'] ?> <small class="muted"><?= persen((int)$p['t2'], (int)$p['dpt']) ?></small></td>
                        <td><div class="mini-track"><div class="mini-isi" style="width: <?= $p['dpt'] ? $p['t2'] / $p['dpt'] * 100 : 0 ?>%"></div></div></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$partisipasi): ?><tr><td colspan="5" class="muted">DPT belum diunggah.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="kartu">
    <h2>Tahap 1: Hasil Penjaringan per Angkatan</h2>
    <?php if (!$hasil1): ?>
        <p class="muted">Belum ada bakal calon.</p>
    <?php elseif (!$buka_t1): ?>
        <p class="muted">Hasil penjaringan dibuka setelah Tahap 1 ditutup.</p>
    <?php else: ?>
        <div class="grid-3">
            <?php foreach ($hasil1 as $angkatan => $list): $tot = array_sum(array_column($list, 'suara')); ?>
                <div class="mini-kartu">
                    <h3>Angkatan <?= e($angkatan) ?></h3>
                    <?php foreach ($list as $k): ?>
                        <div class="mini-baris <?= $k['lolos'] ? 'lolos' : '' ?>">
                            <span><?= e($k['nama']) ?><?= $k['lolos'] ? ' <em>&#10003; kandidat</em>' : '' ?></span>
                            <span><?= (int)$k['suara'] ?> <small class="muted"><?= persen((int)$k['suara'], $tot) ?></small></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <p><a class="btn btn-kecil" href="hasil.php?unduh=1">Unduh isi kotak suara Tahap 1 (CSV)</a></p>
    <?php endif; ?>
</section>

<section class="kartu">
    <h2>Pemeriksaan Integritas</h2>
    <dl class="detail">
        <dt>Rantai hash kotak suara</dt>
        <dd><?= $rantai_ok ? "&#10003; Utuh ($jml_rantai suara diperiksa ulang)" : "<strong class=\"merah\">RUSAK pada suara #$rusak_di</strong>" ?></dd>
        <dt>Tahap 1: token terpakai vs suara masuk</dt>
        <dd><?= $sudah1 ?> vs <?= $suara1 ?> <?= $sudah1 === $suara1 ? '&#10003; cocok' : '<strong class="merah">tidak cocok</strong>' ?></dd>
        <dt>Tahap 2: token terpakai vs suara masuk</dt>
        <dd><?= $sudah2 ?> vs <?= $suara2 ?> <?= $sudah2 === $suara2 ? '&#10003; cocok' : '<strong class="merah">tidak cocok</strong>' ?></dd>
        <dt>Hash terakhir</dt>
        <dd class="hash"><?= e(hash_terakhir()) ?></dd>
    </dl>
    <p class="kecil muted">Saksi bisa mencatat atau memotret "hash terakhir" secara berkala. Jika di kemudian hari ada suara yang diubah, disisipkan, atau dihapus, hash ini tidak akan cocok lagi.</p>
</section>

<section class="kartu">
    <h2>Jejak Aktivitas Panitia</h2>
    <p class="muted kecil">Setiap perubahan oleh panitia tercatat otomatis di sini dan tidak bisa dihapus dari panel.</p>
    <ul class="log">
        <?php foreach ($log as $l): ?>
            <li><time><?= e(date('d/m/Y H:i', strtotime($l['waktu']))) ?></time> <?= e($l['aksi']) ?></li>
        <?php endforeach; ?>
    </ul>
</section>
<?php footer_html();
