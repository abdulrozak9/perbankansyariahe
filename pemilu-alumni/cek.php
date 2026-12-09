<?php
require __DIR__ . '/lib/app.php';

$hasil = null;
$dicari = false;
if (isset($_GET['kode']) && $_GET['kode'] !== '') {
    $dicari = true;
    if (terblokir()) {
        $hasil = 'blokir';
    } else {
        $st = db()->prepare('SELECT s.*, k.nama, k.angkatan AS k_angkatan, k.nomor_urut FROM suara s JOIN kandidat k ON k.id = s.kandidat_id WHERE s.kode_bukti = ?');
        $st->execute([normalisasi_kode($_GET['kode'])]);
        $hasil = $st->fetch() ?: null;
        if (!$hasil) catat_gagal();
    }
}
[$rantai_ok] = verifikasi_rantai();

header_html('Cek Bukti', 'cek.php');
?>
<div class="sempit">
    <div class="kartu">
        <h1>Cek Kode Bukti</h1>
        <p class="muted">Masukkan kode bukti yang Anda terima setelah memberi suara untuk memastikan suara Anda tersimpan di kotak suara dan ikut dihitung.</p>
        <form method="get">
            <label for="kode">Kode bukti</label>
            <input class="input-token" id="kode" name="kode" placeholder="XXXXX-XXXXX" value="<?= e($_GET['kode'] ?? '') ?>" required>
            <button class="btn btn-utama btn-penuh">Cek</button>
        </form>

        <?php if ($hasil === 'blokir'): ?>
            <div class="alert">Terlalu banyak percobaan. Coba lagi dalam <?= BLOKIR_MENIT ?> menit.</div>
        <?php elseif ($dicari && !$hasil): ?>
            <div class="alert">Kode bukti tidak ditemukan. Periksa penulisan kode. Jika Anda yakin kodenya benar, segera laporkan ke panitia.</div>
        <?php elseif ($hasil): ?>
            <div class="sukses">
                <h2>&#10003; Suara tercatat dan dihitung</h2>
                <dl class="detail">
                    <dt>Tahap</dt><dd><?= $hasil['tahap'] == 1 ? 'Tahap 1 (Penjaringan Angkatan ' . e($hasil['angkatan']) . ')' : 'Tahap 2 (Pemilihan Umum)' ?></dd>
                    <dt>Dihitung untuk</dt><dd><?= $hasil['tahap'] == 2 && $hasil['nomor_urut'] ? 'No. ' . (int)$hasil['nomor_urut'] . ' &middot; ' : '' ?><?= e($hasil['nama']) ?></dd>
                    <dt>Urutan di kotak suara</dt><dd>#<?= (int)$hasil['id'] ?></dd>
                    <dt>Hash</dt><dd class="hash"><?= e($hasil['hash']) ?></dd>
                    <dt>Rantai kotak suara</dt><dd><?= $rantai_ok ? 'Utuh, tidak ada perubahan' : '<strong class="merah">RUSAK, laporkan ke panitia & saksi</strong>' ?></dd>
                </dl>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php footer_html();
