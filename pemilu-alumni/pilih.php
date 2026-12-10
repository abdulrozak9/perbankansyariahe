<?php
require __DIR__ . '/lib/app.php';

$tahap = tahap_aktif();
$kolom = $tahap === 1 ? 'sudah_tahap1' : 'sudah_tahap2';
$pesan = '';
$langkah = 'token';
$pemilih = null;
$kandidat = [];
$terpilih = null;
$bukti = null;

function ambil_pemilih(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM pemilih WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function kandidat_untuk(int $tahap, array $p): array
{
    if ($tahap === 1) {
        $st = db()->prepare('SELECT * FROM kandidat WHERE angkatan = ? ORDER BY id');
        $st->execute([$p['angkatan']]);
        return $st->fetchAll();
    }
    return db()->query('SELECT * FROM kandidat WHERE lolos = 1 ORDER BY nomor_urut, id')->fetchAll();
}

if ($tahap && $_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'token') {
        if (terblokir()) {
            $pesan = 'Terlalu banyak percobaan token yang salah. Coba lagi dalam ' . BLOKIR_MENIT . ' menit.';
        } else {
            $st = db()->prepare('SELECT * FROM pemilih WHERE token = ?');
            [$label, $inti] = urai_token($_POST['token'] ?? '');
            $st->execute([$inti]);
            $p = $st->fetch();
            // Jika label angkatan ikut diketik, harus cocok dengan angkatan pemilik token.
            if ($p && $label !== '' && $label !== kode_angkatan($p['angkatan'])) $p = false;
            if (!$p) {
                catat_gagal();
                $pesan = 'Token tidak ditemukan. Periksa kembali, atau hubungi koordinator angkatan Anda.';
            } elseif ($p[$kolom]) {
                $pesan = 'Token ini sudah dipakai untuk memberi suara pada tahap ini. Jika Anda merasa belum memilih, segera lapor ke panitia.';
            } else {
                session_regenerate_id(true);
                $_SESSION['pemilih_id'] = (int)$p['id'];
                $_SESSION['pemilih_tahap'] = $tahap;
                $pemilih = $p;
                $langkah = 'surat';
            }
        }
    } elseif (in_array($aksi, ['pilih', 'konfirmasi', 'batal'], true) && !empty($_SESSION['pemilih_id'])
        && ($_SESSION['pemilih_tahap'] ?? 0) === $tahap) {
        $pemilih = ambil_pemilih((int)$_SESSION['pemilih_id']);
        $kandidat = $pemilih ? kandidat_untuk($tahap, $pemilih) : [];
        $ids = array_column($kandidat, null, 'id');
        $kid = (int)($_POST['kandidat_id'] ?? 0);

        if (!$pemilih || $pemilih[$kolom]) {
            unset($_SESSION['pemilih_id']);
            $pesan = 'Token ini sudah dipakai untuk memberi suara pada tahap ini.';
            $pemilih = null;
        } elseif ($aksi === 'batal') {
            $langkah = 'surat';
        } elseif (!isset($ids[$kid])) {
            $pesan = 'Silakan pilih salah satu kandidat.';
            $langkah = 'surat';
        } elseif ($aksi === 'pilih') {
            $terpilih = $ids[$kid];
            $langkah = 'konfirmasi';
        } else {
            // Simpan suara secara atomik: kunci token dulu, baru masukkan suara.
            $pdo = db();
            trx_mulai();
            try {
                $up = $pdo->prepare("UPDATE pemilih SET $kolom = 1 WHERE id = ? AND $kolom = 0");
                $up->execute([$pemilih['id']]);
                if ($up->rowCount() !== 1) throw new RuntimeException('sudah');

                do {
                    $kode = kode_acak(10);
                    $cek = $pdo->prepare('SELECT 1 FROM suara WHERE kode_bukti = ?');
                    $cek->execute([$kode]);
                } while ($cek->fetchColumn());

                // Tahap 2 tidak menyimpan angkatan pemilih agar tetap rahasia.
                $angk = $tahap === 1 ? (string)$pemilih['angkatan'] : '';
                $sebelum = hash_terakhir();
                $hash = hash_suara($sebelum, $tahap, $angk, $kid, $kode);
                $pdo->prepare('INSERT INTO suara (tahap, angkatan, kandidat_id, kode_bukti, hash_sebelum, hash) VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([$tahap, $angk, $kid, $kode, $sebelum, $hash]);
                trx_selesai();
                $bukti = ['kode' => $kode, 'hash' => $hash];
                $langkah = 'selesai';
            } catch (Throwable $ex) {
                trx_batal();
                $pesan = $ex->getMessage() === 'sudah'
                    ? 'Token ini sudah dipakai untuk memberi suara pada tahap ini.'
                    : 'Terjadi gangguan saat menyimpan suara. Suara Anda BELUM tercatat, silakan coba lagi.';
                $langkah = $ex->getMessage() === 'sudah' ? 'token' : 'surat';
            }
            if ($langkah !== 'surat') {
                unset($_SESSION['pemilih_id'], $_SESSION['pemilih_tahap']);
                $pemilih = $langkah === 'selesai' ? $pemilih : null;
            }
        }
    }
}

if ($pemilih && !$kandidat) $kandidat = kandidat_untuk($tahap, $pemilih);

header_html('Beri Suara', 'pilih.php');
?>
<div class="sempit">
<?php if (!$tahap): ?>
    <div class="kartu tengah">
        <h1>Pemungutan Suara Belum Dibuka</h1>
        <p class="lead">Status saat ini: <strong><?= e(STATUS_LABEL[setting('status')] ?? '') ?></strong>.</p>
        <?php if (setting('status') === 'voting' && setting('mulai')): ?>
            <p>Jadwal: <?= e(date('d M Y H:i', strtotime(setting('mulai')))) ?>
            <?php if (setting('selesai')): ?> s.d. <?= e(date('d M Y H:i', strtotime(setting('selesai')))) ?><?php endif; ?> WIB</p>
        <?php endif; ?>
        <p><a class="btn" href="hasil.php">Lihat Hasil &amp; Transparansi</a></p>
    </div>

<?php elseif ($langkah === 'token'): ?>
    <div class="kartu">
        <p class="eyebrow"><?= $tahap === 1 ? 'Tahap 1: Penjaringan per Angkatan' : 'Tahap 2: Pemilihan Umum' ?></p>
        <h1>Masukkan Token Pribadi</h1>
        <p class="muted">Setiap alumni punya token pribadi sendiri yang dibagikan lewat koordinator angkatan. Jangan berikan token Anda ke orang lain.</p>
        <?php if ($pesan): ?><div class="alert"><?= e($pesan) ?></div><?php endif; ?>
        <form method="post" autocomplete="off">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="token">
            <label for="token">Token</label>
            <input class="input-token" id="token" name="token" placeholder="07-XXXX-XXXX" maxlength="24" required autofocus>
            <p class="kecil muted">Contoh: <code>07-K7QX-M2PA</code>. Angka di depan adalah kode angkatan Anda.</p>
            <button class="btn btn-utama btn-penuh">Lanjut</button>
        </form>
    </div>

<?php elseif ($langkah === 'surat'): ?>
    <div class="kartu">
        <p class="eyebrow">Surat Suara &middot; <?= $tahap === 1 ? 'Tahap 1' : 'Tahap 2' ?></p>
        <h1>Assalamu'alaikum, <?= e($pemilih['nama']) ?></h1>
        <p class="muted">Angkatan <?= e($pemilih['angkatan']) ?>. Bukan Anda? <a href="pilih.php">Keluar</a> dan laporkan ke panitia.</p>
        <?php if ($pesan): ?><div class="alert"><?= e($pesan) ?></div><?php endif; ?>
        <?php if (!$kandidat): ?>
            <div class="alert">Belum ada <?= $tahap === 1 ? 'bakal calon untuk angkatan Anda' : 'kandidat' ?>. Hubungi panitia.</div>
        <?php else: ?>
            <p><?= $tahap === 1
                ? 'Pilih <strong>satu</strong> wakil angkatan Anda untuk maju sebagai kandidat ketua.'
                : 'Pilih <strong>satu</strong> kandidat Ketua Ikatan Keluarga.' ?></p>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="pilih">
                <div class="surat-suara">
                    <?php foreach ($kandidat as $k): ?>
                        <label class="opsi">
                            <input type="radio" name="kandidat_id" value="<?= (int)$k['id'] ?>" required>
                            <span class="opsi-isi">
                                <?php if ($tahap === 2): ?><span class="nomor"><?= (int)$k['nomor_urut'] ?></span><?php endif; ?>
                                <?= foto_kandidat($k, 'foto-kecil') ?>
                                <span><strong><?= e($k['nama']) ?></strong>
                                <small>Angkatan <?= e($k['angkatan']) ?></small></span>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <button class="btn btn-utama btn-penuh">Lanjut ke Konfirmasi</button>
            </form>
            <p class="kecil muted tengah"><a href="kandidat.php" target="_blank">Lihat profil, visi &amp; misi kandidat</a></p>
        <?php endif; ?>
    </div>

<?php elseif ($langkah === 'konfirmasi'): ?>
    <div class="kartu tengah">
        <p class="eyebrow">Konfirmasi Pilihan</p>
        <h1>Yakin dengan pilihan Anda?</h1>
        <div class="konfirmasi">
            <?= foto_kandidat($terpilih) ?>
            <?php if ($tahap === 2): ?><div class="nomor besar"><?= (int)$terpilih['nomor_urut'] ?></div><?php endif; ?>
            <h2><?= e($terpilih['nama']) ?></h2>
            <p class="muted">Angkatan <?= e($terpilih['angkatan']) ?></p>
        </div>
        <p class="muted">Setelah dikirim, pilihan tidak bisa diubah.</p>
        <form method="post" class="baris-tombol">
            <?= csrf_field() ?>
            <input type="hidden" name="kandidat_id" value="<?= (int)$terpilih['id'] ?>">
            <button class="btn" name="aksi" value="batal">Ganti Pilihan</button>
            <button class="btn btn-utama" name="aksi" value="konfirmasi">Ya, Kirim Suara</button>
        </form>
    </div>

<?php elseif ($langkah === 'selesai'): ?>
    <div class="kartu tengah">
        <div class="centang">&#10003;</div>
        <h1>Jazakumullah khairan, suara Anda sudah tercatat</h1>
        <p>Simpan <strong>kode bukti</strong> di bawah ini (screenshot atau catat). Dengan kode ini Anda bisa memastikan suara Anda ikut dihitung lewat menu <a href="cek.php">Cek Bukti</a>.</p>
        <div class="kode-bukti"><?= e(substr($bukti['kode'], 0, 5) . '-' . substr($bukti['kode'], 5)) ?></div>
        <p class="kecil muted">Kode bukti tidak menunjukkan nama Anda. Panitia tidak bisa mengetahui siapa pemilik kode ini.</p>
        <p class="kecil muted hash">Hash suara: <?= e($bukti['hash']) ?></p>
        <p><a class="btn" href="hasil.php">Lihat Hasil &amp; Transparansi</a></p>
    </div>
<?php endif; ?>
</div>
<?php footer_html();
