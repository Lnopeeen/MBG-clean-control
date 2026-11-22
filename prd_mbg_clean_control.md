# PRD — MBG Clean Control: Expert System Forward Chaining (Website Edition)

| Field | Value |
|---|---|
| Nama Proyek | MBG Clean Control |
| Versi | 1.0 |
| Tanggal | 21 November 2026 |
| Status | Implemented |
| Owner | Developer (Qlinic Team) |
| Tujuan | Sistem analisis kondisi kebersihan MBG pakai Forward Chaining, tampilan sebagai dashboard "Denah Area MBG" (3D floor plan + daftar ruangan) |
| Basis | `Website-Forward Chaining/` (PHP + SQLite) |
| Tampilan | Website HTML/CSS/JS, backend PHP, DB SQLite |

---

## 1. Problem Statement

Layanan sanitasi MBG (area mandi, gawat darurat, dan area umum) belum punya sistem otomatis yang mampu:
- Membaca indikator kondisi kebersihan dari tiap ruangan
- Menentukan tingkat bahaya secara otomatis dari indikator yang dilaporkan
- Memberikan rekomendasi perawatan spesifik (action)
- Menyimpan riwayat laporan per ruangan secara real-time

---

## 2. Objectives

1. Dashboard "MBG Clean Control" dalam bentuk **3D floor plan** (isometric) di sisi kiri dan **daftar ruangan ternomori (01–18)** di sisi kanan.
2. User memilih ruangan → muncul form indikator → eksekusi rule engine (Forward Chaining DB-driven) → tampil status + action + severity.
3. Simpan laporan ke SQLite DB dengan transaksi atomik.
4. Tampilkan dashboard hasil laporan (Chart.js bar & doughnut + tabel).
5. Setup **background putih (`#FFFFFF`)** untuk semua halaman.

---

## 3. Deliverables & Implementation Map

| # | Deliverable | File |
|---|---|---|
| 1 | Rule engine (FC, DB-driven) | `forward_chaining.php` |
| 2 | DB schema + seed | `database/schema.sql`, `create_db.py`, `db.php`, `seed.php` |
| 3 | Dashboard | `dashboard.php` |
| 4 | 3D denah + report modal | `index.php`, `assets/mbg-3d.js`, `assets/app.js` |
| 5 | Report save + indicator/room fetch | `includes/save_report.php`, `includes/get_indicators.php`, `includes/get_room_info.php` |
| 6 | White background adaptation | `assets/app.css` (`#FFFFFF`, Plus Jakarta Sans) |
| 7 | Rule CRUD UI | `rules.php` |
| 8 | PRD | `prd_mbg_clean_control.md` |

