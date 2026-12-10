<?php
require __DIR__ . '/lib/app.php';

$hal = $_GET['hal'] ?? 'ringkasan';
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

function kembali(string $pesan, string $hal, string $tipe = 'ok', string $extra = ''): void
{
    $_SESSION['flash'] = [$tipe, $pesan];
    header('Location: admin.php?hal=' . urlencode($hal) . $extra);
    exit;
}

function token_unik(): string
{
    $st = db()->prepare('SELECT 1 FROM pemilih WHERE token = ?');
    do {
        $t = kode_acak(8);
        $st->execute([$t]);
    } while ($st->fetchColumn());
    return $t;
}

function no_wa(?string $kontak): ?string
{
    $n = preg_replace('/\D/', '', (string)$kontak);
    if (strlen($n) < 9) return null;
    if (str_starts_with($n, '0')) $n = '62' . substr($n, 1);
    elseif (str_starts_with($n, '8')) $n = '62' . $n;
    return $n;
}

function pesan_wa(array $p): string
{
    $url = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https://' : 'http://')
        . ($_SERVER['HTTP_HOST'] ?? 'localhost') . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\') . '/pilih.php';
    return "Assalamu'alaikum {$p['nama']} (Angkatan {$p['angkatan']}).\n\n"
        . "Berikut token pribadi Anda untuk " . setting('nama_pemilihan') . ":\n\n"
        . "*" . format_token($p['token'], $p['angkatan']) . "*\n\n"
        . "Beri suara di: $url\n\n"
        . "Token ini rahasia dan hanya bisa dipakai sekali per tahap. Jangan dibagikan ke orang lain.";
}

/* ---------- LOGIN ---------- */
if (($_POST['aksi'] ?? '') === 'login') {
    cek_csrf();
    if (terblokir()) {
        $flash = ['err', 'Terlalu banyak percobaan. Coba lagi nanti.'];
    } elseif (hash_equals(ADMIN_PASSWORD, (string)($_POST['password'] ?? ''))) {
        session_regenerate_id(true);
        $_SESSION['admin'] = true;
        catat_log('Panitia masuk ke panel.');
        header('Location: admin.php');
        exit;
    } else {
        catat_gagal();
        $flash = ['err', 'Password salah.'];
    }
}
if (($_GET['aksi'] ?? '') === 'logout') {
    unset($_SESSION['admin']);
    header('Location: admin.php');
    exit;
}

if (!is_admin()) {
    header_html('Panel Panitia');
    $default = ADMIN_PASSWORD === 'ganti-password-panitia';
    ?>
    <div class="sempit"><div class="kartu">
        <h1>Panel Panitia</h1>
        <?php if ($default): ?><div class="alert">Password masih bawaan. Ubah <code>ADMIN_PASSWORD</code> di <code>config.php</code> sebelum dipakai.</div><?php endif; ?>
        <?php if ($flash): ?><div class="alert"><?= e($flash[1]) ?></div><?php endif; ?>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="login">
            <label for="password">Password panitia</label>
            <input type="password" id="password" name="password" required autofocus>
            <button class="btn btn-utama btn-penuh">Masuk</button>
        </form>
    </div></div>
    <?php
    footer_html();
    exit;
}

/* ---------- EKSPOR TOKEN ---------- */
if (($_GET['aksi'] ?? '') === 'ekspor') {
    $angk = $_GET['angkatan'] ?? '';
    $sql = 'SELECT * FROM pemilih' . ($angk !== '' ? ' WHERE angkatan = ?' : '') . ' ORDER BY angkatan, nama';
    $st = db()->prepare($sql);
    $st->execute($angk !== '' ? [$angk] : []);
    $rows = $st->fetchAll();
    usort($rows, fn($a, $b) => strnatcmp($a['angkatan'], $b['angkatan']) ?: strcmp($a['nama'], $b['nama']));
    catat_log('Panitia mengunduh daftar token' . ($angk !== '' ? " angkatan $angk" : ' semua angkatan') . ' (' . count($rows) . ' pemilih).');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="token-' . ($angk !== '' ? 'angkatan-' . preg_replace('/\W/', '', $angk) : 'semua') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['nama', 'angkatan', 'kontak', 'token', 'link_wa']);
    foreach ($rows as $r) {
        $wa = no_wa($r['kontak']);
        fputcsv($out, [$r['nama'], $r['angkatan'], $r['kontak'], format_token($r['token'], $r['angkatan']),
            $wa ? 'https://wa.me/' . $wa . '?text=' . rawurlencode(pesan_wa($r)) : '']);
    }
    exit;
}

/* ---------- AKSI POST ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();
    $aksi = $_POST['aksi'] ?? '';
    $status = setting('status');
    $pdo = db();

    switch ($aksi) {
        case 'pengaturan':
            $lama_live = setting('hasil_live');
            foreach (['nama_pemilihan', 'periode', 'pengumuman', 'mulai', 'selesai'] as $k) {
                set_setting($k, trim((string)($_POST[$k] ?? '')));
            }
            $live = isset($_POST['hasil_live']) ? '1' : '0';
            set_setting('hasil_live', $live);
            catat_log('Panitia memperbarui pengaturan (jadwal Tahap 2: ' . (trim($_POST['mulai'] ?? '') ?: '-') . ' s.d. ' . (trim($_POST['selesai'] ?? '') ?: '-')
                . '; hasil sementara ' . ($live === '1' ? 'ditampilkan' : 'disembunyikan') . ').');
            kembali('Pengaturan disimpan.', 'pengaturan');

        case 'status':
            $baru = $_POST['status'] ?? '';
            if (!isset(STATUS_LABEL[$baru])) kembali('Status tidak dikenal.', 'ringkasan', 'err');
            if ($baru === 'voting' && !(int)$pdo->query('SELECT COUNT(*) FROM kandidat WHERE lolos = 1')->fetchColumn()) {
                kembali('Tetapkan kandidat ketua (minimal 1) sebelum membuka Tahap 2.', 'kandidat', 'err');
            }
            set_setting('status', $baru);
            catat_log('Status pemilihan diubah: ' . (STATUS_LABEL[$status] ?? $status) . ' -> ' . STATUS_LABEL[$baru] . '.');
            kembali('Status diubah menjadi ' . STATUS_LABEL[$baru] . '.', 'ringkasan');

        case 'simpan_kandidat':
            $id = (int)($_POST['id'] ?? 0);
            $data = [
                trim($_POST['nama'] ?? ''), trim($_POST['angkatan'] ?? ''),
                trim($_POST['visi'] ?? ''), trim($_POST['misi'] ?? ''), trim($_POST['foto_url'] ?? ''),
            ];
            if ($data[0] === '' || $data[1] === '') kembali('Nama dan angkatan wajib diisi.', 'kandidat', 'err');
            if ($data[4] !== '' && !preg_match('~^https?://~i', $data[4])) kembali('URL foto harus diawali http:// atau https://', 'kandidat', 'err');
            if ($id) {
                $pdo->prepare('UPDATE kandidat SET nama = ?, angkatan = ?, visi = ?, misi = ?, foto_url = ? WHERE id = ?')->execute([...$data, $id]);
                catat_log("Data kandidat #$id ({$data[0]}, angkatan {$data[1]}) diperbarui.");
            } else {
                $pdo->prepare('INSERT INTO kandidat (nama, angkatan, visi, misi, foto_url) VALUES (?, ?, ?, ?, ?)')->execute($data);
                catat_log("Bakal calon ditambahkan: {$data[0]} (angkatan {$data[1]}).");
            }
            kembali('Kandidat disimpan.', 'kandidat');

        case 'hapus_kandidat':
            $id = (int)$_POST['id'];
            $st = $pdo->prepare('SELECT COUNT(*) FROM suara WHERE kandidat_id = ?');
            $st->execute([$id]);
            if ($st->fetchColumn()) kembali('Kandidat yang sudah memiliki suara tidak bisa dihapus.', 'kandidat', 'err');
            $st = $pdo->prepare('SELECT nama, angkatan FROM kandidat WHERE id = ?');
            $st->execute([$id]);
            $k = $st->fetch();
            $pdo->prepare('DELETE FROM kandidat WHERE id = ?')->execute([$id]);
            if ($k) catat_log("Bakal calon dihapus: {$k['nama']} (angkatan {$k['angkatan']}).");
            kembali('Kandidat dihapus.', 'kandidat');

        case 'lolos':
            if (in_array($status, ['voting', 'selesai'], true)) kembali('Kandidat tidak bisa diubah setelah Tahap 2 dibuka.', 'kandidat', 'err');
            $id = (int)$_POST['id'];
            $nilai = (int)$_POST['nilai'] ? 1 : 0;
            $st = $pdo->prepare('SELECT * FROM kandidat WHERE id = ?');
            $st->execute([$id]);
            $k = $st->fetch();
            if (!$k) kembali('Kandidat tidak ditemukan.', 'kandidat', 'err');
            if ($nilai) {
                $pdo->prepare('UPDATE kandidat SET lolos = 0 WHERE angkatan = ?')->execute([$k['angkatan']]);
            }
            $pdo->prepare('UPDATE kandidat SET lolos = ? WHERE id = ?')->execute([$nilai, $id]);
            catat_log(($nilai ? 'Ditetapkan sebagai kandidat ketua: ' : 'Penetapan kandidat dibatalkan: ') . "{$k['nama']} (angkatan {$k['angkatan']}).");
            kembali('Penetapan kandidat diperbarui. Jangan lupa atur nomor urut.', 'kandidat');

        case 'tetapkan_otomatis':
            if (in_array($status, ['voting', 'selesai'], true)) kembali('Kandidat tidak bisa diubah setelah Tahap 2 dibuka.', 'kandidat', 'err');
            $rows = $pdo->query('SELECT k.*, (SELECT COUNT(*) FROM suara s WHERE s.tahap = 1 AND s.kandidat_id = k.id) suara FROM kandidat k ORDER BY angkatan, suara DESC')->fetchAll();
            $per = [];
            foreach ($rows as $r) $per[$r['angkatan']][] = $r;
            $ok = [];
            $seri = [];
            foreach ($per as $angk => $list) {
                if (count($list) > 1 && $list[0]['suara'] === $list[1]['suara']) {
                    $seri[] = $angk;
                    continue;
                }
                $pdo->prepare('UPDATE kandidat SET lolos = 0 WHERE angkatan = ?')->execute([$angk]);
                $pdo->prepare('UPDATE kandidat SET lolos = 1 WHERE id = ?')->execute([$list[0]['id']]);
                $ok[] = "{$list[0]['nama']} ({$angk})";
            }
            catat_log('Penetapan otomatis peraih suara terbanyak Tahap 1: ' . ($ok ? implode(', ', $ok) : '-') . '.'
                . ($seri ? ' Suara seri, perlu musyawarah: angkatan ' . implode(', ', $seri) . '.' : ''));
            kembali(count($ok) . ' kandidat ditetapkan.' . ($seri ? ' Suara seri di angkatan ' . implode(', ', $seri) . ', tetapkan manual setelah musyawarah.' : ''), 'kandidat', $seri ? 'err' : 'ok');

        case 'nomor_urut':
            if (in_array($status, ['voting', 'selesai'], true)) kembali('Nomor urut tidak bisa diubah setelah Tahap 2 dibuka.', 'kandidat', 'err');
            $cara = $_POST['cara'] ?? 'angkatan';
            $list = $pdo->query('SELECT id, angkatan, nama FROM kandidat WHERE lolos = 1')->fetchAll();
            if ($cara === 'acak') {
                shuffle($list);
            } else {
                usort($list, fn($a, $b) => strnatcmp($a['angkatan'], $b['angkatan']));
            }
            $catatan = [];
            foreach ($list as $i => $k) {
                $pdo->prepare('UPDATE kandidat SET nomor_urut = ? WHERE id = ?')->execute([$i + 1, $k['id']]);
                $catatan[] = ($i + 1) . '. ' . $k['nama'];
            }
            catat_log('Nomor urut kandidat ditetapkan (' . ($cara === 'acak' ? 'diundi acak' : 'urut angkatan') . '): ' . implode('; ', $catatan) . '.');
            kembali('Nomor urut ditetapkan.', 'kandidat');

        case 'impor':
            if (empty($_FILES['csv']['tmp_name']) || !is_uploaded_file($_FILES['csv']['tmp_name'])) kembali('Pilih file CSV terlebih dahulu.', 'pemilih', 'err');
            $isi = file_get_contents($_FILES['csv']['tmp_name']);
            $isi = preg_replace('/^\xEF\xBB\xBF/', '', $isi);
            $baris = preg_split('/\r\n|\r|\n/', $isi);
            $pemisah = substr_count($baris[0] ?? '', ';') > substr_count($baris[0] ?? '', ',') ? ';' : ',';
            $masuk = 0;
            $lewati = 0;
            $cekDup = $pdo->prepare('SELECT 1 FROM pemilih WHERE lower(nama) = lower(?) AND angkatan = ?');
            $ins = $pdo->prepare('INSERT INTO pemilih (nama, angkatan, kontak, token) VALUES (?, ?, ?, ?)');
            trx_mulai();
            foreach ($baris as $i => $b) {
                if (trim($b) === '') continue;
                $kol = array_map('trim', str_getcsv($b, $pemisah));
                if ($i === 0 && strtolower($kol[0] ?? '') === 'nama') continue;
                [$nama, $angk, $kontak] = array_pad($kol, 3, '');
                if ($nama === '' || $angk === '') { $lewati++; continue; }
                $cekDup->execute([$nama, $angk]);
                if ($cekDup->fetchColumn()) { $lewati++; continue; }
                $ins->execute([$nama, $angk, $kontak, token_unik()]);
                $masuk++;
            }
            trx_selesai();
            catat_log("Impor DPT: $masuk pemilih ditambahkan, $lewati baris dilewati (kosong/duplikat).");
            kembali("$masuk pemilih ditambahkan, $lewati baris dilewati (kosong atau duplikat).", 'pemilih');

        case 'tambah_pemilih':
            $nama = trim($_POST['nama'] ?? '');
            $angk = trim($_POST['angkatan'] ?? '');
            if ($nama === '' || $angk === '') kembali('Nama dan angkatan wajib diisi.', 'pemilih', 'err');
            $pdo->prepare('INSERT INTO pemilih (nama, angkatan, kontak, token) VALUES (?, ?, ?, ?)')
                ->execute([$nama, $angk, trim($_POST['kontak'] ?? ''), token_unik()]);
            catat_log("Pemilih ditambahkan ke DPT: $nama (angkatan $angk).");
            kembali('Pemilih ditambahkan.', 'pemilih');

        case 'token_baru':
            $id = (int)$_POST['id'];
            $st = $pdo->prepare('SELECT * FROM pemilih WHERE id = ?');
            $st->execute([$id]);
            $p = $st->fetch();
            if (!$p) kembali('Pemilih tidak ditemukan.', 'pemilih', 'err');
            $pdo->prepare('UPDATE pemilih SET token = ? WHERE id = ?')->execute([token_unik(), $id]);
            catat_log("Token diganti untuk {$p['nama']} (angkatan {$p['angkatan']}), token lama tidak berlaku.");
            kembali("Token baru dibuat untuk {$p['nama']}. Token lama tidak berlaku lagi.", 'pemilih', 'ok', '&q=' . urlencode($p['nama']));

        case 'hapus_pemilih':
            $id = (int)$_POST['id'];
            $st = $pdo->prepare('SELECT * FROM pemilih WHERE id = ?');
            $st->execute([$id]);
            $p = $st->fetch();
            if (!$p) kembali('Pemilih tidak ditemukan.', 'pemilih', 'err');
            if ($p['sudah_tahap1'] || $p['sudah_tahap2']) kembali('Pemilih yang sudah memberi suara tidak bisa dihapus.', 'pemilih', 'err');
            $pdo->prepare('DELETE FROM pemilih WHERE id = ?')->execute([$id]);
            catat_log("Pemilih dihapus dari DPT: {$p['nama']} (angkatan {$p['angkatan']}).");
            kembali('Pemilih dihapus.', 'pemilih');

        case 'reset_suara':
            if ($status !== 'persiapan') kembali('Reset hanya boleh saat status Persiapan (untuk uji coba).', 'pengaturan', 'err');
            if (($_POST['konfirmasi'] ?? '') !== 'RESET') kembali('Ketik RESET untuk konfirmasi.', 'pengaturan', 'err');
            $n = (int)$pdo->query('SELECT COUNT(*) FROM suara')->fetchColumn();
            $pdo->exec('DELETE FROM suara');
            $pdo->exec('UPDATE pemilih SET sudah_tahap1 = 0, sudah_tahap2 = 0');
            $pdo->exec('UPDATE kandidat SET lolos = 0, nomor_urut = NULL');
            $pdo->exec(is_mysql() ? 'ALTER TABLE suara AUTO_INCREMENT = 1' : "DELETE FROM sqlite_sequence WHERE name = 'suara'");
            catat_log("RESET UJI COBA: $n suara dihapus, semua token bisa dipakai lagi.");
            kembali("Uji coba direset: $n suara dihapus.", 'pengaturan');
    }
    kembali('Aksi tidak dikenal.', 'ringkasan', 'err');
}

/* ---------- TAMPILAN ---------- */
$tabs = ['ringkasan' => 'Ringkasan', 'kandidat' => 'Kandidat', 'pemilih' => 'DPT & Token', 'pengaturan' => 'Pengaturan'];
header_html('Panel Panitia');
?>
<div class="admin-head">
    <h1>Panel Panitia</h1>
    <a class="btn btn-kecil" href="admin.php?aksi=logout">Keluar</a>
</div>
<nav class="tabs">
    <?php foreach ($tabs as $k => $v): ?>
        <a href="admin.php?hal=<?= $k ?>" class="<?= $hal === $k ? 'aktif' : '' ?>"><?= e($v) ?></a>
    <?php endforeach; ?>
</nav>
<?php if ($flash): ?><div class="<?= $flash[0] === 'ok' ? 'sukses' : 'alert' ?>"><?= e($flash[1]) ?></div><?php endif; ?>
<?php if (ADMIN_PASSWORD === 'ganti-password-panitia'): ?><div class="alert">Password panitia masih bawaan. Segera ubah di <code>config.php</code>.</div><?php endif; ?>

<?php if ($hal === 'ringkasan'):
    $status = setting('status');
    $dpt = (int)db()->query('SELECT COUNT(*) FROM pemilih')->fetchColumn();
    $bakal = (int)db()->query('SELECT COUNT(*) FROM kandidat')->fetchColumn();
    $lolos = (int)db()->query('SELECT COUNT(*) FROM kandidat WHERE lolos = 1')->fetchColumn();
    $angk = daftar_angkatan();
    $angk_tanpa = db()->query('SELECT DISTINCT p.angkatan FROM pemilih p WHERE NOT EXISTS (SELECT 1 FROM kandidat k WHERE k.angkatan = p.angkatan)')->fetchAll(PDO::FETCH_COLUMN);
?>
    <section class="kartu">
        <h2>Status Pemilihan</h2>
        <p>Sekarang: <span class="status-pill status-<?= e($status) ?>"><?= e(STATUS_LABEL[$status]) ?></span></p>
        <form method="post" class="baris-tombol kiri">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="status">
            <?php foreach (STATUS_LABEL as $k => $v): ?>
                <button class="btn <?= $k === $status ? 'btn-utama' : '' ?>" name="status" value="<?= $k ?>"
                    onclick="return confirm(<?= e(json_encode('Ubah status menjadi: ' . $v . '?')) ?>)"><?= e($v) ?></button>
            <?php endforeach; ?>
        </form>
        <p class="kecil muted">Setiap perubahan status tercatat di jejak aktivitas publik. Tahap 2 juga mengikuti jadwal di Pengaturan (jika diisi).</p>
    </section>
    <section class="grid-4 stats">
        <div class="stat"><span class="stat-angka"><?= $dpt ?></span><span class="stat-label">Pemilih di DPT</span></div>
        <div class="stat"><span class="stat-angka"><?= count($angk) ?></span><span class="stat-label">Angkatan</span></div>
        <div class="stat"><span class="stat-angka"><?= $bakal ?></span><span class="stat-label">Bakal calon</span></div>
        <div class="stat"><span class="stat-angka"><?= $lolos ?></span><span class="stat-label">Kandidat ketua</span></div>
    </section>
    <section class="kartu">
        <h2>Daftar Periksa</h2>
        <ul class="cek-list">
            <li class="<?= ADMIN_PASSWORD !== 'ganti-password-panitia' ? 'ok' : '' ?>">Password panitia sudah diganti</li>
            <li class="<?= $dpt ? 'ok' : '' ?>">DPT sudah diunggah (<?= $dpt ?> alumni)</li>
            <li class="<?= $bakal && !$angk_tanpa ? 'ok' : '' ?>">Setiap angkatan punya bakal calon<?= $angk_tanpa ? ' (belum: ' . e(implode(', ', $angk_tanpa)) . ')' : '' ?></li>
            <li class="<?= $lolos ? 'ok' : '' ?>">Kandidat ketua ditetapkan &amp; diberi nomor urut</li>
            <li class="<?= setting('mulai') ? 'ok' : '' ?>">Jadwal Tahap 2 diatur</li>
        </ul>
    </section>

<?php elseif ($hal === 'kandidat'):
    $edit = null;
    if (isset($_GET['edit'])) {
        $st = db()->prepare('SELECT * FROM kandidat WHERE id = ?');
        $st->execute([(int)$_GET['edit']]);
        $edit = $st->fetch() ?: null;
    }
    $rows = db()->query('SELECT k.*, (SELECT COUNT(*) FROM suara s WHERE s.tahap = 1 AND s.kandidat_id = k.id) s1,
        (SELECT COUNT(*) FROM suara s WHERE s.tahap = 2 AND s.kandidat_id = k.id) s2 FROM kandidat k')->fetchAll();
    usort($rows, fn($a, $b) => strnatcmp($a['angkatan'], $b['angkatan']) ?: $b['s1'] <=> $a['s1']);
    $kunci = in_array(setting('status'), ['voting', 'selesai'], true);
?>
    <section class="grid-2 atas">
        <div class="kartu">
            <h2><?= $edit ? 'Ubah Kandidat' : 'Tambah Bakal Calon' ?></h2>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="simpan_kandidat">
                <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
                <label>Nama lengkap</label><input name="nama" value="<?= e($edit['nama'] ?? '') ?>" required>
                <label>Angkatan</label><input name="angkatan" value="<?= e($edit['angkatan'] ?? '') ?>" list="daftar-angkatan" required placeholder="contoh: 1 atau 1997">
                <datalist id="daftar-angkatan"><?php foreach (daftar_angkatan() as $a): ?><option value="<?= e($a) ?>"><?php endforeach; ?></datalist>
                <label>URL foto (opsional)</label><input name="foto_url" value="<?= e($edit['foto_url'] ?? '') ?>" placeholder="https://...">
                <label>Visi</label><textarea name="visi" rows="3"><?= e($edit['visi'] ?? '') ?></textarea>
                <label>Misi</label><textarea name="misi" rows="4"><?= e($edit['misi'] ?? '') ?></textarea>
                <button class="btn btn-utama">Simpan</button>
                <?php if ($edit): ?><a class="btn" href="admin.php?hal=kandidat">Batal</a><?php endif; ?>
            </form>
        </div>
        <div class="kartu">
            <h2>Penetapan Kandidat Ketua</h2>
            <p class="muted">Setelah Tahap 1 ditutup, tetapkan peraih suara terbanyak tiap angkatan sebagai kandidat ketua. Jika suaranya seri, sistem tidak memilihkan. Tetapkan manual setelah musyawarah angkatan.</p>
            <?php if ($kunci): ?>
                <div class="alert">Tahap 2 sudah dibuka, jadi kandidat dan nomor urut terkunci.</div>
            <?php else: ?>
                <form method="post" onsubmit="return confirm('Tetapkan otomatis peraih suara terbanyak tiap angkatan?')">
                    <?= csrf_field() ?><input type="hidden" name="aksi" value="tetapkan_otomatis">
                    <button class="btn btn-utama btn-penuh">Tetapkan otomatis dari hasil Tahap 1</button>
                </form>
                <form method="post" class="baris-tombol">
                    <?= csrf_field() ?><input type="hidden" name="aksi" value="nomor_urut">
                    <button class="btn" name="cara" value="angkatan">Nomor urut sesuai angkatan</button>
                    <button class="btn" name="cara" value="acak" onclick="return confirm('Undi nomor urut secara acak? Sebaiknya disaksikan para kandidat.')">Undi nomor urut acak</button>
                </form>
            <?php endif; ?>
        </div>
    </section>
    <section class="kartu">
        <h2>Semua Bakal Calon (<?= count($rows) ?>)</h2>
        <div class="tabel-wrap"><table>
            <thead><tr><th>Angkatan</th><th>Nama</th><th class="angka">Suara T1</th><th>Status</th><th class="angka">No. urut</th><th class="angka">Suara T2</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($rows as $k): ?>
                <tr class="<?= $k['lolos'] ? 'baris-lolos' : '' ?>">
                    <td><?= e($k['angkatan']) ?></td>
                    <td><?= e($k['nama']) ?></td>
                    <td class="angka"><?= (int)$k['s1'] ?></td>
                    <td><?= $k['lolos'] ? '<strong>Kandidat ketua</strong>' : 'Bakal calon' ?></td>
                    <td class="angka"><?= $k['nomor_urut'] ? (int)$k['nomor_urut'] : '-' ?></td>
                    <td class="angka"><?= setting('status') === 'selesai' || setting('hasil_live') === '1' ? (int)$k['s2'] : '&bull;&bull;' ?></td>
                    <td class="aksi">
                        <a class="btn btn-kecil" href="admin.php?hal=kandidat&edit=<?= (int)$k['id'] ?>">Ubah</a>
                        <?php if (!$kunci): ?>
                        <form method="post"><?= csrf_field() ?><input type="hidden" name="aksi" value="lolos"><input type="hidden" name="id" value="<?= (int)$k['id'] ?>">
                            <button class="btn btn-kecil" name="nilai" value="<?= $k['lolos'] ? 0 : 1 ?>"><?= $k['lolos'] ? 'Batalkan' : 'Tetapkan' ?></button></form>
                        <?php endif; ?>
                        <?php if (!$k['s1'] && !$k['s2']): ?>
                        <form method="post" onsubmit="return confirm(<?= e(json_encode('Hapus ' . $k['nama'] . '?')) ?>)"><?= csrf_field() ?><input type="hidden" name="aksi" value="hapus_kandidat"><input type="hidden" name="id" value="<?= (int)$k['id'] ?>">
                            <button class="btn btn-kecil btn-bahaya">Hapus</button></form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="7" class="muted">Belum ada bakal calon.</td></tr><?php endif; ?>
            </tbody>
        </table></div>
    </section>

<?php elseif ($hal === 'pemilih'):
    $q = trim($_GET['q'] ?? '');
    $fa = $_GET['angkatan'] ?? '';
    $where = [];
    $args = [];
    if ($q !== '') { $where[] = '(nama LIKE ? OR kontak LIKE ?)'; $args[] = "%$q%"; $args[] = "%$q%"; }
    if ($fa !== '') { $where[] = 'angkatan = ?'; $args[] = $fa; }
    $sql = 'SELECT * FROM pemilih' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY nama LIMIT 300';
    $st = db()->prepare($sql);
    $st->execute($args);
    $rows = $st->fetchAll();
    $cnt = db()->prepare('SELECT COUNT(*) FROM pemilih' . ($where ? ' WHERE ' . implode(' AND ', $where) : ''));
    $cnt->execute($args);
    $total = (int)$cnt->fetchColumn();
    $per_angk = db()->query('SELECT angkatan, COUNT(*) n FROM pemilih GROUP BY angkatan')->fetchAll(PDO::FETCH_KEY_PAIR);
    uksort($per_angk, 'strnatcmp');
?>
    <section class="grid-2 atas">
        <div class="kartu">
            <h2>Impor DPT dari CSV</h2>
            <p class="muted">Kolom: <code>nama, angkatan, kontak</code> (kontak = nomor WhatsApp, opsional). Bisa diekspor dari Excel atau Google Sheets sebagai CSV. Nama yang sama di angkatan yang sama otomatis dilewati. Token dibuat otomatis.</p>
            <form method="post" enctype="multipart/form-data">
                <?= csrf_field() ?><input type="hidden" name="aksi" value="impor">
                <input type="file" name="csv" accept=".csv,text/csv" required>
                <button class="btn btn-utama">Impor</button>
                <a class="btn" href="contoh/dpt-contoh.csv" download>Unduh contoh CSV</a>
            </form>
        </div>
        <div class="kartu">
            <h2>Tambah Satu Pemilih</h2>
            <form method="post" class="form-baris">
                <?= csrf_field() ?><input type="hidden" name="aksi" value="tambah_pemilih">
                <input name="nama" placeholder="Nama lengkap" required>
                <input name="angkatan" placeholder="Angkatan" list="daftar-angkatan" required>
                <input name="kontak" placeholder="No. WhatsApp">
                <button class="btn btn-utama">Tambah</button>
            </form>
            <datalist id="daftar-angkatan"><?php foreach (daftar_angkatan() as $a): ?><option value="<?= e($a) ?>"><?php endforeach; ?></datalist>
        </div>
    </section>

    <section class="kartu">
        <h2>Bagikan Token per Angkatan</h2>
        <p class="muted">Unduh daftar token tiap angkatan lalu kirim ke koordinator angkatannya. File berisi link WhatsApp siap kirim untuk setiap alumni. Setiap unduhan tercatat di jejak aktivitas.</p>
        <div class="chip-list">
            <a class="chip" href="admin.php?aksi=ekspor">Semua angkatan (<?= array_sum($per_angk) ?>)</a>
            <?php foreach ($per_angk as $a => $n): ?>
                <a class="chip" href="admin.php?aksi=ekspor&angkatan=<?= urlencode($a) ?>">Angk. <?= e($a) ?> (<?= $n ?>)</a>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="kartu">
        <h2>Daftar Pemilih Tetap</h2>
        <form method="get" class="form-baris">
            <input type="hidden" name="hal" value="pemilih">
            <input name="q" value="<?= e($q) ?>" placeholder="Cari nama atau nomor">
            <select name="angkatan"><option value="">Semua angkatan</option>
                <?php foreach (array_keys($per_angk) as $a): ?><option value="<?= e($a) ?>" <?= $a === $fa ? 'selected' : '' ?>>Angkatan <?= e($a) ?></option><?php endforeach; ?>
            </select>
            <button class="btn">Cari</button>
        </form>
        <p class="kecil muted">Menampilkan <?= count($rows) ?> dari <?= $total ?> pemilih<?= $total > 300 ? ' (persempit pencarian untuk melihat lainnya)' : '' ?>.</p>
        <div class="tabel-wrap"><table>
            <thead><tr><th>Nama</th><th>Angkatan</th><th>Kontak</th><th>Token</th><th>T1</th><th>T2</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($rows as $p): $wa = no_wa($p['kontak']); ?>
                <tr>
                    <td><?= e($p['nama']) ?></td>
                    <td><?= e($p['angkatan']) ?></td>
                    <td><?= e($p['kontak']) ?></td>
                    <td><code><?= e(format_token($p['token'], $p['angkatan'])) ?></code></td>
                    <td><?= $p['sudah_tahap1'] ? '&#10003;' : '' ?></td>
                    <td><?= $p['sudah_tahap2'] ? '&#10003;' : '' ?></td>
                    <td class="aksi">
                        <?php if ($wa): ?><a class="btn btn-kecil btn-wa" target="_blank" rel="noopener" href="https://wa.me/<?= $wa ?>?text=<?= rawurlencode(pesan_wa($p)) ?>">Kirim WA</a><?php endif; ?>
                        <form method="post" onsubmit="return confirm(<?= e(json_encode('Buat token baru untuk ' . $p['nama'] . '? Token lama langsung tidak berlaku.')) ?>)"><?= csrf_field() ?><input type="hidden" name="aksi" value="token_baru"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="btn btn-kecil">Token baru</button></form>
                        <?php if (!$p['sudah_tahap1'] && !$p['sudah_tahap2']): ?>
                        <form method="post" onsubmit="return confirm(<?= e(json_encode('Hapus ' . $p['nama'] . ' dari DPT?')) ?>)"><?= csrf_field() ?><input type="hidden" name="aksi" value="hapus_pemilih"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="btn btn-kecil btn-bahaya">Hapus</button></form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="7" class="muted">Tidak ada data.</td></tr><?php endif; ?>
            </tbody>
        </table></div>
    </section>

<?php elseif ($hal === 'pengaturan'): ?>
    <section class="grid-2 atas">
        <div class="kartu">
            <h2>Pengaturan Umum</h2>
            <form method="post">
                <?= csrf_field() ?><input type="hidden" name="aksi" value="pengaturan">
                <label>Nama pemilihan</label><input name="nama_pemilihan" value="<?= e(setting('nama_pemilihan')) ?>" required>
                <label>Periode kepengurusan</label><input name="periode" value="<?= e(setting('periode')) ?>">
                <label>Tahap 2 dibuka (opsional)</label><input type="datetime-local" name="mulai" value="<?= e(setting('mulai')) ?>">
                <label>Tahap 2 ditutup otomatis (opsional)</label><input type="datetime-local" name="selesai" value="<?= e(setting('selesai')) ?>">
                <label class="cek"><input type="checkbox" name="hasil_live" <?= setting('hasil_live') === '1' ? 'checked' : '' ?>> Tampilkan perolehan suara sementara ke publik selama pemungutan suara</label>
                <label>Pengumuman di beranda</label><textarea name="pengumuman" rows="3"><?= e(setting('pengumuman')) ?></textarea>
                <button class="btn btn-utama">Simpan</button>
            </form>
        </div>
        <div class="kartu">
            <h2>Reset Uji Coba</h2>
            <p class="muted">Untuk simulasi sebelum hari H: hapus semua suara dan buka kembali semua token. Hanya bisa saat status <strong>Persiapan</strong>, dan tercatat di jejak aktivitas publik.</p>
            <form method="post">
                <?= csrf_field() ?><input type="hidden" name="aksi" value="reset_suara">
                <label>Ketik RESET untuk konfirmasi</label><input name="konfirmasi" autocomplete="off">
                <button class="btn btn-bahaya" <?= setting('status') !== 'persiapan' ? 'disabled' : '' ?>>Hapus semua suara</button>
            </form>
            <h2 class="jarak-atas">Cadangan Data</h2>
            <p class="muted">Seluruh data tersimpan di satu file <code>data/pemilu.sqlite</code>. Unduh file itu lewat File Manager hosting secara berkala sebagai cadangan.</p>
        </div>
    </section>
<?php endif;
footer_html();
