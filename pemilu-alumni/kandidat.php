<?php
require __DIR__ . '/lib/app.php';

$ada_lolos = (int)db()->query('SELECT COUNT(*) FROM kandidat WHERE lolos = 1')->fetchColumn() > 0;
$tampil_lolos = $ada_lolos && setting('status') !== 'penjaringan';

header_html('Kandidat', 'kandidat.php');

if ($tampil_lolos):
    $kandidat = db()->query('SELECT * FROM kandidat WHERE lolos = 1 ORDER BY nomor_urut, id')->fetchAll();
?>
    <h1>Kandidat Ketua Ikatan Keluarga</h1>
    <p class="lead">Setiap kandidat adalah wakil angkatannya, dipilih oleh seluruh alumni angkatan tersebut di Tahap 1. Sekarang seluruh alumni dari semua angkatan memilih satu ketua.</p>
    <div class="grid-kandidat">
        <?php foreach ($kandidat as $k): ?>
            <article class="kandidat">
                <div class="nomor"><?= (int)$k['nomor_urut'] ?></div>
                <?= foto_kandidat($k) ?>
                <h3><?= e($k['nama']) ?></h3>
                <p class="angkatan">Angkatan <?= e($k['angkatan']) ?></p>
                <?php if ($k['visi']): ?><h4>Visi</h4><p><?= nl2br(e($k['visi'])) ?></p><?php endif; ?>
                <?php if ($k['misi']): ?><h4>Misi</h4><p><?= nl2br(e($k['misi'])) ?></p><?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
<?php else:
    $rows = db()->query('SELECT * FROM kandidat ORDER BY angkatan, id')->fetchAll();
    $per = [];
    foreach ($rows as $r) $per[$r['angkatan']][] = $r;
    uksort($per, 'strnatcmp');
?>
    <h1>Bakal Calon per Angkatan</h1>
    <p class="lead">Pada Tahap 1, <strong>seluruh alumni</strong> memilih wakil dari angkatannya sendiri. Peraih suara terbanyak tiap angkatan menjadi kandidat ketua, lalu dipilih oleh seluruh alumni di Tahap 2.</p>
    <?php if (!$per): ?>
        <div class="kartu muted">Belum ada bakal calon yang didaftarkan panitia.</div>
    <?php endif; ?>
    <?php foreach ($per as $angkatan => $list): ?>
        <section class="kartu">
            <h2>Angkatan <?= e($angkatan) ?> <span class="muted kecil">(<?= count($list) ?> bakal calon)</span></h2>
            <div class="grid-kandidat kecil">
                <?php foreach ($list as $k): ?>
                    <article class="kandidat">
                        <?= foto_kandidat($k) ?>
                        <h3><?= e($k['nama']) ?></h3>
                        <?php if ($k['visi']): ?><p><?= nl2br(e($k['visi'])) ?></p><?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
<?php endif;
footer_html();
