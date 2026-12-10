<?php
/**
 * KONFIGURASI SISTEM PEMILIHAN KETUA IKATAN ALUMNI
 * ------------------------------------------------
 * WAJIB diubah sebelum dipakai:
 *   ADMIN_PASSWORD -> ganti dengan password panitia yang kuat (minimal 12 karakter).
 *
 * Pengaturan lain (nama pemilihan, jadwal, status tahap) diatur dari Panel Panitia.
 */

// Password login Panel Panitia (admin.php).
define('ADMIN_PASSWORD', 'ganti-password-panitia');

// Jenis database: 'sqlite' (paling mudah, tanpa setting) atau 'mysql'.
// Pakai 'mysql' jika hosting tidak mendukung SQLite (misalnya hosting gratis
// seperti InfinityFree), lalu isi 4 baris MYSQL_* di bawah dari panel hosting.
define('DB_DRIVER', 'sqlite');

// SQLite: lokasi file database (folder data/ dilindungi .htaccess).
define('DB_PATH', __DIR__ . '/data/pemilu.sqlite');

// MySQL: salin dari menu "MySQL Databases" di panel hosting.
define('MYSQL_HOST', 'localhost');
define('MYSQL_NAME', 'nama_database');
define('MYSQL_USER', 'user_database');
define('MYSQL_PASS', 'password_database');

// Zona waktu.
date_default_timezone_set('Asia/Jakarta');

// Batas percobaan token salah per IP sebelum diblokir sementara (anti tebak token).
define('MAX_PERCOBAAN_TOKEN', 10);
define('BLOKIR_MENIT', 15);
