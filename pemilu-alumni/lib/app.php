<?php
/**
 * Inti aplikasi: koneksi database, skema, dan fungsi bantu.
 */
require_once __DIR__ . '/../config.php';

ini_set('session.cookie_httponly', '1');
ini_set('session.use_strict_mode', '1');
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
    ini_set('session.cookie_secure', '1');
}
session_name('pemilu_alumni');
session_start();

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

const HASH_AWAL = '0000000000000000000000000000000000000000000000000000000000000000';

const STATUS_LABEL = [
    'persiapan'   => 'Persiapan',
    'penjaringan' => 'Tahap 1: Penjaringan Kandidat per Angkatan',
    'jeda'        => 'Penetapan Kandidat',
    'voting'      => 'Tahap 2: Pemilihan Umum',
    'selesai'     => 'Selesai',
];

function is_mysql(): bool
{
    return DB_DRIVER === 'mysql';
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;

    $opsi = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ];
    try {
        if (is_mysql()) {
            $pdo = new PDO('mysql:host=' . MYSQL_HOST . ';dbname=' . MYSQL_NAME . ';charset=utf8mb4', MYSQL_USER, MYSQL_PASS, $opsi);
            $pdo->exec("SET time_zone = '+07:00'");
            $baru = !$pdo->query("SHOW TABLES LIKE 'settings'")->fetchColumn();
        } else {
            if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
                throw new RuntimeException('Hosting ini tidak mendukung SQLite. Ubah DB_DRIVER menjadi \'mysql\' di config.php dan isi data MySQL dari panel hosting.');
            }
            $baru = !file_exists(DB_PATH);
            $pdo = new PDO('sqlite:' . DB_PATH, null, null, $opsi);
            $pdo->exec('PRAGMA journal_mode = WAL');
            $pdo->exec('PRAGMA busy_timeout = 5000');
            $pdo->exec('PRAGMA foreign_keys = ON');
        }
    } catch (Throwable $ex) {
        http_response_code(500);
        $pesan = $ex instanceof PDOException
            ? (is_mysql() ? 'Tidak bisa terhubung ke MySQL. Periksa MYSQL_HOST, MYSQL_NAME, MYSQL_USER, dan MYSQL_PASS di config.php.'
                          : 'Database tidak bisa dibuat. Pastikan folder data/ bisa ditulis (permission 755 atau 775).')
            : $ex->getMessage();
        exit('<!DOCTYPE html><meta charset="utf-8"><title>Pengaturan database</title><div style="font-family:system-ui;max-width:560px;margin:60px auto;padding:20px;border:1px solid #f1a9a0;border-radius:12px;background:#fdecea;color:#7a1d14"><h2>Database belum siap</h2><p>' . htmlspecialchars($pesan) . '</p></div>');
    }
    if ($baru) buat_skema($pdo);
    return $pdo;
}

/** Mulai transaksi yang mengunci kotak suara (satu penulis dalam satu waktu). */
function trx_mulai(): void
{
    if (is_mysql()) {
        db()->beginTransaction();
        db()->query("SELECT nilai FROM settings WHERE kunci = 'status' FOR UPDATE")->fetchAll();
    } else {
        db()->exec('BEGIN IMMEDIATE');
    }
}

function trx_selesai(): void
{
    is_mysql() ? db()->commit() : db()->exec('COMMIT');
}

function trx_batal(): void
{
    if (is_mysql()) {
        if (db()->inTransaction()) db()->rollBack();
    } else {
        db()->exec('ROLLBACK');
    }
}

function buat_skema(PDO $pdo): void
{
    if (is_mysql()) {
        $opsi = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
        $tabel = [
            "CREATE TABLE settings (kunci VARCHAR(50) PRIMARY KEY, nilai TEXT)$opsi",
            "CREATE TABLE pemilih (
                id INT AUTO_INCREMENT PRIMARY KEY,
                nama VARCHAR(200) NOT NULL,
                angkatan VARCHAR(50) NOT NULL,
                kontak VARCHAR(50),
                token VARCHAR(16) NOT NULL UNIQUE,
                sudah_tahap1 TINYINT NOT NULL DEFAULT 0,
                sudah_tahap2 TINYINT NOT NULL DEFAULT 0,
                INDEX idx_pemilih_angkatan (angkatan)
            )$opsi",
            "CREATE TABLE kandidat (
                id INT AUTO_INCREMENT PRIMARY KEY,
                angkatan VARCHAR(50) NOT NULL,
                nama VARCHAR(200) NOT NULL,
                visi TEXT, misi TEXT, foto_url VARCHAR(500),
                lolos TINYINT NOT NULL DEFAULT 0,
                nomor_urut INT NULL
            )$opsi",
            "CREATE TABLE suara (
                id INT AUTO_INCREMENT PRIMARY KEY,
                tahap TINYINT NOT NULL,
                angkatan VARCHAR(50),
                kandidat_id INT NOT NULL,
                kode_bukti VARCHAR(16) NOT NULL UNIQUE,
                hash_sebelum CHAR(64) NOT NULL,
                hash CHAR(64) NOT NULL
            )$opsi",
            "CREATE TABLE log (id INT AUTO_INCREMENT PRIMARY KEY, waktu DATETIME NOT NULL, aksi TEXT NOT NULL)$opsi",
            "CREATE TABLE percobaan (ip VARCHAR(45) NOT NULL, waktu INT NOT NULL, INDEX (ip))$opsi",
        ];
        foreach ($tabel as $sql) $pdo->exec($sql);
    } else {
        $pdo->exec("
        CREATE TABLE settings (kunci TEXT PRIMARY KEY, nilai TEXT);

        -- Daftar Pemilih Tetap (DPT). Tidak menyimpan pilihan apa pun.
        CREATE TABLE pemilih (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            nama TEXT NOT NULL,
            angkatan TEXT NOT NULL,
            kontak TEXT,
            token TEXT NOT NULL UNIQUE,
            sudah_tahap1 INTEGER NOT NULL DEFAULT 0,
            sudah_tahap2 INTEGER NOT NULL DEFAULT 0
        );
        CREATE INDEX idx_pemilih_angkatan ON pemilih(angkatan);

        -- Kandidat. Tahap 1: semua bakal calon per angkatan.
        -- Tahap 2: hanya yang lolos = 1 (satu per angkatan).
        CREATE TABLE kandidat (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            angkatan TEXT NOT NULL,
            nama TEXT NOT NULL,
            visi TEXT,
            misi TEXT,
            foto_url TEXT,
            lolos INTEGER NOT NULL DEFAULT 0,
            nomor_urut INTEGER
        );

        -- Kotak suara. SENGAJA tidak ada kolom pemilih_id dan tidak ada waktu,
        -- sehingga suara tidak bisa ditelusuri ke orangnya (rahasia).
        -- Setiap suara dirantai dengan hash suara sebelumnya (anti manipulasi).
        CREATE TABLE suara (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            tahap INTEGER NOT NULL,
            angkatan TEXT,
            kandidat_id INTEGER NOT NULL REFERENCES kandidat(id),
            kode_bukti TEXT NOT NULL UNIQUE,
            hash_sebelum TEXT NOT NULL,
            hash TEXT NOT NULL
        );

        -- Jejak aktivitas panitia & sistem, terbuka untuk publik.
        CREATE TABLE log (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            waktu TEXT NOT NULL,
            aksi TEXT NOT NULL
        );

        CREATE TABLE percobaan (ip TEXT NOT NULL, waktu INTEGER NOT NULL);
        ");
    }

    $default = [
        'nama_pemilihan' => 'Pemilihan Ketua Ikatan Keluarga Pondok Pesantren Madinatunnajah',
        'periode' => '2027 - 2030',
        'status' => 'persiapan',
        'hasil_live' => '1',
        'mulai' => '',
        'selesai' => '',
        'pengumuman' => '',
    ];
    $st = $pdo->prepare('INSERT INTO settings (kunci, nilai) VALUES (?, ?)');
    foreach ($default as $k => $v) $st->execute([$k, $v]);
    $pdo->prepare('INSERT INTO log (waktu, aksi) VALUES (?, ?)')
        ->execute([date('Y-m-d H:i:s'), 'Sistem pemilihan dibuat.']);
}

function setting(string $kunci, ?string $default = ''): ?string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach (db()->query('SELECT kunci, nilai FROM settings') as $r) $cache[$r['kunci']] = $r['nilai'];
    }
    return $cache[$kunci] ?? $default;
}

function set_setting(string $kunci, string $nilai): void
{
    $ada = db()->prepare('SELECT 1 FROM settings WHERE kunci = ?');
    $ada->execute([$kunci]);
    $sql = $ada->fetchColumn()
        ? 'UPDATE settings SET nilai = ? WHERE kunci = ?'
        : 'INSERT INTO settings (nilai, kunci) VALUES (?, ?)';
    db()->prepare($sql)->execute([$nilai, $kunci]);
}

function catat_log(string $aksi): void
{
    db()->prepare('INSERT INTO log (waktu, aksi) VALUES (?, ?)')->execute([date('Y-m-d H:i:s'), $aksi]);
}

function e(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function cek_csrf(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(400);
        exit('Sesi kedaluwarsa. Silakan muat ulang halaman.');
    }
}

/** Kode acak tanpa huruf/angka yang mirip (0/O, 1/I/L). */
function kode_acak(int $panjang): string
{
    $abjad = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    $s = '';
    for ($i = 0; $i < $panjang; $i++) $s .= $abjad[random_int(0, strlen($abjad) - 1)];
    return $s;
}

/**
 * Kode angkatan untuk label token: "7" -> "07", "1997" -> "1997", "Angkatan 12" -> "12".
 * Label ini hanya penanda, keamanan tetap dari 8 karakter acak di belakangnya.
 */
function kode_angkatan(string $angkatan): string
{
    $angka = preg_replace('/\D/', '', $angkatan);
    if ($angka !== '') return str_pad($angka, 2, '0', STR_PAD_LEFT);
    $huruf = strtoupper(preg_replace('/[^A-Za-z]/', '', $angkatan));
    return substr($huruf, 0, 3) ?: 'X';
}

/** Token tampil berlabel angkatan, contoh: 07-K7QX-M2PA. */
function format_token(string $t, ?string $angkatan = null): string
{
    $inti = substr($t, 0, 4) . '-' . substr($t, 4);
    return $angkatan === null ? $inti : kode_angkatan($angkatan) . '-' . $inti;
}

/**
 * Pecah token yang diketik pemilih menjadi [label angkatan, token 8 karakter].
 * Pemilih boleh mengetik lengkap (07-K7QX-M2PA) atau tanpa label (K7QX-M2PA).
 */
function urai_token(string $input): array
{
    $n = normalisasi_kode($input);
    if (strlen($n) < 8) return ['', $n];
    return [substr($n, 0, -8), substr($n, -8)];
}

function normalisasi_kode(string $s): string
{
    return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $s));
}

/** Tahap yang sedang membuka pemungutan suara: 1, 2, atau 0 (tutup). */
function tahap_aktif(): int
{
    $status = setting('status');
    $tahap = $status === 'penjaringan' ? 1 : ($status === 'voting' ? 2 : 0);
    if (!$tahap) return 0;
    $now = date('Y-m-d\TH:i');
    if ($tahap === 2) {
        if (setting('mulai') && $now < setting('mulai')) return 0;
        if (setting('selesai') && $now >= setting('selesai')) return 0;
    }
    return $tahap;
}

function hash_suara(string $sebelum, int $tahap, string $angkatan, int $kandidat_id, string $kode): string
{
    return hash('sha256', implode('|', [$sebelum, $tahap, $angkatan, $kandidat_id, $kode]));
}

function hash_terakhir(): string
{
    return db()->query('SELECT hash FROM suara ORDER BY id DESC LIMIT 1')->fetchColumn() ?: HASH_AWAL;
}

/** Hitung ulang seluruh rantai hash. Mengembalikan [valid, jumlah, id_rusak]. */
function verifikasi_rantai(): array
{
    $sebelum = HASH_AWAL;
    $n = 0;
    foreach (db()->query('SELECT * FROM suara ORDER BY id') as $s) {
        $n++;
        $h = hash_suara($sebelum, (int)$s['tahap'], (string)$s['angkatan'], (int)$s['kandidat_id'], $s['kode_bukti']);
        if ($s['hash_sebelum'] !== $sebelum || $s['hash'] !== $h) return [false, $n, (int)$s['id']];
        $sebelum = $h;
    }
    return [true, $n, null];
}

function daftar_angkatan(): array
{
    $rows = db()->query('SELECT angkatan FROM pemilih UNION SELECT angkatan FROM kandidat')->fetchAll(PDO::FETCH_COLUMN);
    natsort($rows);
    return array_values(array_unique($rows));
}

function is_admin(): bool
{
    return !empty($_SESSION['admin']);
}

function ip_klien(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

function terblokir(): bool
{
    $batas = time() - BLOKIR_MENIT * 60;
    db()->prepare('DELETE FROM percobaan WHERE waktu < ?')->execute([$batas]);
    $st = db()->prepare('SELECT COUNT(*) FROM percobaan WHERE ip = ?');
    $st->execute([ip_klien()]);
    return (int)$st->fetchColumn() >= MAX_PERCOBAAN_TOKEN;
}

function catat_gagal(): void
{
    db()->prepare('INSERT INTO percobaan (ip, waktu) VALUES (?, ?)')->execute([ip_klien(), time()]);
}

function inisial(string $nama): string
{
    $kata = preg_split('/\s+/', trim($nama));
    $s = mb_substr($kata[0] ?? '', 0, 1) . mb_substr($kata[1] ?? '', 0, 1);
    return mb_strtoupper($s ?: '?');
}

function foto_kandidat(array $k, string $kelas = 'foto'): string
{
    if (!empty($k['foto_url'])) {
        return '<img class="' . $kelas . '" src="' . e($k['foto_url']) . '" alt="Foto ' . e($k['nama']) . '" loading="lazy">';
    }
    return '<div class="' . $kelas . ' foto-kosong" aria-hidden="true">' . e(inisial($k['nama'])) . '</div>';
}

function header_html(string $judul, string $aktif = ''): void
{
    $nama = setting('nama_pemilihan');
    $menu = [
        'index.php' => 'Beranda',
        'kandidat.php' => 'Kandidat',
        'pilih.php' => 'Beri Suara',
        'hasil.php' => 'Hasil & Transparansi',
        'cek.php' => 'Cek Bukti',
    ];
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . e($judul) . ' | ' . e($nama) . '</title>';
    echo '<link rel="stylesheet" href="assets/style.css"></head><body>';
    echo '<header class="topbar"><div class="wrap topbar-in">';
    echo '<a class="brand" href="index.php"><span class="brand-mark">IK</span><span>Pemilu Ikatan Keluarga<small>PP Madinatunnajah</small></span></a>';
    echo '<nav>';
    foreach ($menu as $href => $label) {
        $cls = $href === $aktif ? ' class="aktif"' : '';
        echo '<a href="' . $href . '"' . $cls . '>' . e($label) . '</a>';
    }
    echo '</nav></div></header><main class="wrap">';
}

function footer_html(): void
{
    echo '</main><footer class="wrap footer">';
    echo '<p>' . e(setting('nama_pemilihan')) . ' &middot; Periode ' . e(setting('periode')) . '</p>';
    echo '<p><a href="admin.php">Panel Panitia</a></p>';
    echo '</footer></body></html>';
}
