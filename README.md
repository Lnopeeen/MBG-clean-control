# MBG Clean Control — Forward Chaining Expert System

Sistem Pakar berbasis **Forward Chaining** untuk analisis sanitasi dan kebersihan fasilitas MBG, dengan tampilan **Denah 3D Isometrik** (kiri) + **Daftar Ruangan 01–18** (kanan) bertema **putih bersih (`#FFFFFF`)**.

---

## Cara Paling Mudah Menjalankan Website (Untuk Dosen Pembimbing / Demo)

### Opsi 1 — Klik 2x `START_WEBSITE.bat` (Paling Praktis, Tanpa Setting!)
1. Buka folder proyek ini di Windows Explorer.
2. Klik dua kali file **`START_WEBSITE.bat`**.
3. Server lokal PHP otomatis menyala (mendeteksi PHP dari PATH, Laragon, atau XAMPP) dan browser otomatis membuka `http://127.0.0.1:8081/index.php?page=denah`.
4. **Tidak perlu menyalakan MySQL / phpMyAdmin** karena database menggunakan **SQLite** yang otomatis siap pakai!
5. Pertama kali, pilih **Siapkan akun admin pertama** dari halaman Login. Admin kemudian mendaftarkan user melalui menu **Kelola Data**.

### Opsi 2 — Langsung via Laragon
1. Jalankan Laragon (`Start All`).
2. Buka browser ke: `http://localhost/Website-Forward%20Chaining/index.php?page=denah`

### Halaman Cek Kesiapan Sistem
Buka `cek_sistem.php` (menu **Cek Sistem** di navbar) untuk melihat status otomatis versi PHP, ekstensi SQLite, jumlah ruangan, filter indikator per ruangan, session/CSRF, dan smoke-test Forward Chaining.

## Hak Akses Admin dan User

- **User** membuka denah yang tertutup, memilih ruangan, membuat laporan kondisi, dan melihat riwayat serta status penanganan laporannya sendiri.
- **Admin** membuka denah yang tertutup untuk melihat laporan user pada setiap ruangan, memperbarui status laporan dari **Menunggu** menjadi **Sedang Dikerjakan** atau **Selesai**, melihat rekap semua laporan dan estimasi kerugian, serta mengelola indikator, aturan, dan akun melalui menu **Kelola Data**. Data ruangan/denah tidak dibuat atau diedit dari menu tersebut.
- Dashboard mendukung filter rentang tanggal dan unduh laporan PDF.
- Status laporan tersimpan sebagai **Pending**, **In Progress**, atau **Resolved**. Akun atau indikator yang masih terkait laporan/aturan tidak dapat dihapus agar riwayat tetap utuh.
- Akun admin pertama disiapkan satu kali dari komputer lokal. Admin membuat akun user melalui menu **Kelola Data**; user menghubungi Admin untuk pendaftaran.
- Login, sesi, password hash, CSRF, pemeriksaan role di server, `htmlspecialchars`, dan prepared statements dipakai untuk membatasi akses.

---

## Arsitektur & Teknologi (Ringkasan untuk Presentasi)

| Lapisan | Teknologi | Peran di Sistem |
|---|---|---|
| **Frontend (UI/UX)** | HTML5, Pure CSS3 (`assets/app.css`), Google Fonts (*Plus Jakarta Sans*) | Tema global putih `#FFFFFF`, ringan tanpa compiler CSS runtime sehingga halaman responsif & lancar (tidak patah-patah). |
| **Visualisasi 3D** | Vanilla JavaScript ES6+ & **Three.js (WebGL)** (`assets/mbg-3d.js`) | Denah 3D isometrik 18 blok ruangan dengan pewarnaan status real-time, optimasi tanpa layout thrashing, auto-pause saat modal dibuka, plus **fallback 2D interaktif otomatis** jika dibuka offline/tanpa WebGL. |
| **Visualisasi Grafik** | **Chart.js** (`dashboard.php`) | Grafik batang kerugian per ruangan, doughnut distribusi status, dan distribusi confidence (dengan **fallback batang CSS otomatis** jika offline). |
| **Backend (Server & Logic)** | **PHP 8** (`strict_types=1`) | Pemisahan layer: View (`index.php`, `dashboard.php`, `rules.php`, `cek_sistem.php`), Inference Engine (`forward_chaining.php`), API JSON (`includes/*.php`), dan Data Layer (`db.php`). |
| **Inference Engine** | **Forward Chaining (DB-Driven)** (`forward_chaining.php`) | Membaca fakta (indikator aktif + bobot 1–3) ke Working Memory → mencocokkan aturan IF–THEN dari tabel `rules` → menghitung status, confidence (%), estimasi kerugian (Rp/hari/minggu/bulan), dan rekomendasi solusi (< 5 ms). |
| **Database** | **SQLite 3** via **PHP PDO** (`database/mbg_sanitasi.db`) | Database file-based portabel dengan `PRAGMA foreign_keys = ON`, Prepared Statements (anti SQL Injection), transaksi atomik (`BEGIN/COMMIT/ROLLBACK`), dan auto-bootstrap schema otomatis. |
| **Keamanan** | Login role-based, password hash, session, CSRF, `htmlspecialchars`, Prepared Statements | Membatasi data laporan user dan akses CRUD admin di server. |

---

## Filter Indikator per Ruangan

Seluruh **20 indikator audit sanitasi** telah disaring dan dipetakan **sesuai fungsi masing-masing ruangan** (6–12 indikator relevan per ruangan) dengan pernyataan masalah yang jelas dan spesifik, sehingga tidak ada lagi indikator yang tidak nyambung (misalnya *Cuci alat 3 bak* hanya muncul di *Area Cuci Kotor (Ompreng)*, tidak muncul di *Area CCTV*, *Parkir*, atau *Toilet*).

---

## Reset Database (Opsional)

Jika ingin mengosongkan laporan demo dan memuat ulang seed awal:
```powershell
php seed.php
```
atau:
```powershell
python create_db.py --reset
```
