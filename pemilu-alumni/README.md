# Sistem Pemilihan Ketua Ikatan Keluarga Pondok Pesantren Madinatunnajah

Aplikasi web untuk memilih ketua ikatan alumni dalam dua tahap. Dirancang untuk sekitar 25 angkatan dan 1.000+ alumni. Bisa dibuka dari HP, suara rahasia, hasilnya terbuka untuk semua.

## Cara Kerja (ringkas)

```
PERSIAPAN ──► TAHAP 1: PENJARINGAN ──► PENETAPAN ──► TAHAP 2: PEMILIHAN UMUM ──► SELESAI
 DPT + token    SELURUH alumni pilih     1 wakil per     SELURUH alumni pilih       hasil +
 per alumni     wakil angkatannya        angkatan jadi   1 dari ±25 kandidat        audit publik
                                         kandidat ketua
```

1. **Persiapan.** Panitia mengunggah DPT (nama, angkatan, no. WA) dari Excel atau Google Sheets. Sistem membuat **token pribadi berlabel angkatan** untuk setiap alumni (contoh `07-K7QX-M2PA`: `07` = kode angkatan, sisanya kode acak pribadi). Semua 1.000+ alumni memilih sendiri-sendiri, bukan diwakilkan. Daftar token diunduh per angkatan dan diserahkan ke koordinator angkatan, yang mengirimkannya lewat WhatsApp. File unduhan sudah berisi link WA siap kirim.
2. **Tahap 1: penjaringan per angkatan.** Panitia mendaftarkan bakal calon dari tiap angkatan. **Seluruh alumni** masuk dengan token pribadinya masing-masing dan memilih bakal calon dari angkatannya sendiri. Kalau sebuah angkatan sudah sepakat lewat musyawarah dan cuma punya 1 calon, cukup daftarkan 1 orang.
3. **Penetapan.** Klik "Tetapkan otomatis": peraih suara terbanyak di tiap angkatan menjadi kandidat ketua. Kalau suaranya seri, sistem tidak memilihkan. Panitia menetapkan manual setelah musyawarah angkatan. Nomor urut bisa diurutkan per angkatan atau diundi acak (sebaiknya disaksikan para kandidat).
4. **Tahap 2: pemilihan umum.** Token yang sama dipakai lagi. Semua alumni dari semua angkatan memilih 1 dari para kandidat. Jadwal buka dan tutup bisa diatur supaya berjalan otomatis.
5. **Selesai.** Hasil akhir, isi kotak suara (CSV), dan jejak aktivitas panitia terbuka di halaman **Hasil & Transparansi**.

## Kenapa Bisa Dipercaya

| Jaminan | Cara sistem menjaganya |
|---|---|
| **Satu orang satu suara** | Token terikat ke satu nama di DPT dan langsung terkunci begitu dipakai (per tahap). Penguncian dan pencatatan suara terjadi dalam satu transaksi database, jadi tidak bisa dobel walaupun tombol diklik berkali-kali. |
| **Rahasia** | Tabel kotak suara **tidak punya kolom pemilih dan tidak menyimpan waktu memilih**. Di Tahap 2 angkatan pemilih juga tidak disimpan. Panitia yang memegang database pun tidak bisa tahu siapa memilih siapa. |
| **Bisa dicek sendiri** | Setelah memilih, alumni mendapat **kode bukti** acak. Lewat menu *Cek Bukti* dia bisa memastikan suaranya ada di kotak suara dan dihitung untuk kandidat yang benar. |
| **Anti manipulasi** | Setiap suara dirantai dengan hash SHA-256 suara sebelumnya. Kalau satu suara saja diubah, disisipkan, atau dihapus langsung di database, halaman Hasil akan menampilkan **RUSAK** beserta nomor suaranya. Saksi bisa memotret "hash terakhir" secara berkala sebagai pembanding. |
| **Bisa dihitung ulang** | Setelah hasil dibuka, siapa pun bisa mengunduh isi kotak suara (CSV) dan menghitung ulang sendiri di Excel. |
| **Panitia diawasi** | Setiap tindakan panitia (impor DPT, tambah atau hapus calon, ganti token, ubah status, unduh token, reset uji coba) tercatat di **Jejak Aktivitas** yang tampil di halaman publik. |
| **Cocok jumlahnya** | Halaman Hasil membandingkan "token terpakai" dengan "suara masuk" di setiap tahap. Angkanya harus selalu sama. |
| **Anti tebak token** | Token 8 karakter (±850 miliar kombinasi). IP yang 10 kali salah memasukkan token diblokir 15 menit. |

> **Catatan tentang kode bukti:** karena kode bukti menunjukkan kandidat yang dipilih, secara teori pemilih bisa menunjukkannya ke orang lain. Ini kompromi demi transparansi. Ingatkan alumni bahwa kode bukti itu pribadi.

## Halaman

| Halaman | Untuk siapa | Isi |
|---|---|---|
| `index.php` | Semua alumni | Status, alur, cara memilih |
| `kandidat.php` | Semua alumni | Profil, visi & misi kandidat |
| `pilih.php` | Pemilih | Masukkan token, pilih, konfirmasi, kode bukti |
| `hasil.php` | Semua alumni | Perolehan suara, partisipasi per angkatan, integritas, jejak aktivitas |
| `cek.php` | Pemilih | Cek kode bukti |
| `admin.php` | Panitia | Status tahap, kandidat, DPT & token, pengaturan |

## Cara Online-kan (± 15 menit)

Kebutuhan: hosting PHP 8+. Bawaannya memakai SQLite (`pdo_sqlite`), jadi tidak perlu membuat database. Hampir semua shared hosting Indonesia sudah mendukungnya. Jika hosting tidak mendukung SQLite, ganti `DB_DRIVER` menjadi `mysql` di `config.php` (lihat bagian InfinityFree di bawah).

1. Buka `config.php`, lalu ganti `ADMIN_PASSWORD` dengan password panitia yang kuat.
2. Upload seluruh isi folder `pemilu-alumni/` ke hosting (misalnya ke `public_html/pemilu/`).
3. Pastikan folder `data/` bisa ditulis oleh server (permission 755 atau 775). Database `data/pemilu.sqlite` dibuat otomatis saat halaman pertama kali dibuka.
4. **Aktifkan HTTPS** (SSL gratis Let's Encrypt biasanya tersedia di cPanel).
5. Buka `https://domainanda/pemilu/admin.php`, login, lalu ikuti *Daftar Periksa* di panel.
6. Pastikan `https://domainanda/pemilu/data/pemilu.sqlite` **tidak bisa** diunduh (harus muncul 403). Di server Nginx yang tidak membaca `.htaccess`, blokir folder `data/` dan `lib/` di konfigurasi server.

Coba di komputer sendiri: `php -S localhost:8000 -t pemilu-alumni`, lalu buka http://localhost:8000.

### Versi gratis: InfinityFree

Cocok untuk uji coba bersama panitia. Gratis, dapat subdomain (misalnya `pemilualumni.infinityfreeapp.com`) dan HTTPS. Batasnya sekitar 50.000 kunjungan per hari, cukup untuk 1.000 alumni.

1. Daftar di https://www.infinityfree.com, lalu klik **Create Account** dan pilih subdomain gratis.
2. Di **Control Panel**, buka **MySQL Databases** dan buat database baru. Catat 4 data yang muncul: *MySQL Host Name*, *Database Name*, *User Name*, dan *Password* (password ada di menu **Account → Show Password**).
3. Buka `config.php` di komputer, lalu isi:
   ```php
   define('ADMIN_PASSWORD', 'password-panitia-anda');
   define('DB_DRIVER', 'mysql');
   define('MYSQL_HOST', 'sqlXXX.infinityfree.com');   // MySQL Host Name
   define('MYSQL_NAME', 'if0_XXXXXXX_pemilu');        // Database Name
   define('MYSQL_USER', 'if0_XXXXXXX');               // User Name
   define('MYSQL_PASS', 'password-akun-hosting');     // Password
   ```
4. Buka **Online File Manager**, masuk ke folder **`htdocs`**, lalu upload seluruh isi folder `pemilu-alumni/`, termasuk folder `assets`, `lib`, `data`, `contoh`, dan file `.htaccess`. Upload lewat FileZilla (FTP) biasanya lebih lancar untuk banyak file sekaligus; data FTP-nya ada di menu **FTP Details**.
5. Di Control Panel, buka **SSL Certificates** dan pasang SSL gratis untuk subdomain Anda.
6. Buka `https://subdomain-anda.infinityfreeapp.com/admin.php`. Tabel database dibuat otomatis saat pertama dibuka.

Catatan: hosting gratis tidak punya jaminan uptime. Untuk hari H pemilihan sebaiknya pakai hosting berbayar murah.

## SOP yang Disarankan

**H-14: Persiapan**
- Kumpulkan data alumni per angkatan lewat koordinator angkatan (format: `nama, angkatan, kontak`, lihat `contoh/dpt-contoh.csv`).
- Umumkan DPT sementara ke grup angkatan untuk dikoreksi, lalu impor.
- **Simulasi:** buka Tahap 1 dan Tahap 2 dengan beberapa token panitia, cek hasilnya, lalu *Reset Uji Coba* di Pengaturan (hanya bisa saat status Persiapan, dan tercatat di log publik).

**H-10: Tahap 1 (misalnya 3–5 hari)**
- Daftarkan bakal calon tiap angkatan (boleh lebih dari 1).
- Unduh token per angkatan, kirim ke korlap. Korlap mengirim ke alumni lewat link WA di file.
- Ubah status ke *Tahap 1: Penjaringan*.

**H-5: Penetapan**
- Ubah status ke *Penetapan Kandidat*, lalu klik *Tetapkan otomatis*. Selesaikan yang seri lewat musyawarah.
- Lengkapi foto, visi, dan misi kandidat. Undi nomor urut (bisa sambil live di Zoom atau IG).

**Hari H: Tahap 2 (misalnya 1–3 hari)**
- Atur jadwal buka dan tutup di Pengaturan, lalu ubah status ke *Tahap 2: Pemilihan Umum*.
- Putuskan apakah hitung cepat ditampilkan live atau baru dibuka setelah selesai (opsi di Pengaturan).
- Saksi dari tiap kandidat memotret "hash terakhir" di halaman Hasil secara berkala.

**Selesai**
- Ubah status ke *Selesai*. Hasil dan CSV kotak suara terbuka untuk publik.
- Cadangkan file `data/pemilu.sqlite`.

**Masalah umum**
- *Token hilang atau belum diterima:* panitia mencari namanya di DPT & Token, klik **Token baru** (token lama otomatis tidak berlaku), lalu kirim ulang lewat WA.
- *"Token sudah dipakai" padahal merasa belum memilih:* kemungkinan token bocor. Catat dan laporkan ke saksi. Sistem tidak bisa membatalkan suara yang sudah masuk, karena suara memang tidak terhubung ke orangnya.
- *Alumni belum masuk DPT:* tambahkan lewat *Tambah Satu Pemilih*. Tindakan ini tercatat di log publik.

## Struktur File

```
pemilu-alumni/
├── config.php          # password panitia & pengaturan dasar
├── index.php           # beranda
├── kandidat.php        # profil kandidat
├── pilih.php           # bilik suara
├── hasil.php           # hasil, partisipasi, integritas, log
├── cek.php             # cek kode bukti
├── admin.php           # panel panitia
├── lib/app.php         # database, skema, fungsi bantu
├── assets/style.css
├── contoh/dpt-contoh.csv
└── data/               # database SQLite (dilindungi .htaccess)
```
