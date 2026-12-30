# Payroll System Cafe UCA

Aplikasi payroll berbasis PHP, MySQL, HTML, CSS, dan JavaScript untuk pengelolaan data karyawan dan penggajian.

## Fitur

- Login dan pengelolaan akun dengan role Manager Operasional dan Penguji
- Data karyawan dan jabatan
- Absensi, cuti, lembur, dan riwayat perubahan
- Kasbon dan cicilan
- Dashboard, laporan, dan slip gaji

## Menjalankan secara lokal

1. Pasang XAMPP dengan PHP 8 dan MySQL/MariaDB.
2. Letakkan folder ini di `C:\xampp\htdocs\payroll`.
3. Buat database `db_payroll_sistem` dan impor struktur database aplikasi melalui phpMyAdmin. Skema SQL belum disertakan dalam salinan ini.
4. Salin `config.example.php` menjadi `config.local.php` dan isi koneksi database lokal.
5. Jalankan Apache dan MySQL, lalu buka `http://localhost/payroll/`.

Gunakan data dan akun fiktif untuk pengujian. File konfigurasi lokal dan cadangan database dikecualikan dari Git.

## Demo

https://payrolluca.infinityfree.me/

Demo menggunakan data contoh. Pendaftaran publik memberikan role Penguji; tinjau pembatasan akses sebelum memakai data nyata.
