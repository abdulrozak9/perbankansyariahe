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

// Lokasi file database (folder data/ dilindungi .htaccess).
define('DB_PATH', __DIR__ . '/data/pemilu.sqlite');

// Zona waktu.
date_default_timezone_set('Asia/Jakarta');

// Batas percobaan token salah per IP sebelum diblokir sementara (anti tebak token).
define('MAX_PERCOBAAN_TOKEN', 10);
define('BLOKIR_MENIT', 15);
