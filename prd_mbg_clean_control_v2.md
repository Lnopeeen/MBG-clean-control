# PRD — MBG Clean Control: Forward Chaining Expert System (Complete v2)

| Field | Value |
|---|---|
| Nama Proyek | MBG Clean Control |
| Versi | 2.0 (Complete Forward Chaining) |
| Tanggal | 21 November 2026 |
| Status | Implemented |
| Owner | Developer (Qlinic Team) |
| Basis | `Website-Forward Chaining/` (PHP + SQLite) |
| Tujuan | Sistem pakar forward chaining: jawab 20 indikator → sistem output masalah + confidence + kerugian rupiah + solusi |
| Tampilan | Website white background, 3D denah kiri + daftar ruangan kanan (01–18) |

---

## Ringkasan Implementasi v2

- **20 Indikator Audit Standar per Ruangan** (`database/schema.sql`, `includes/get_indicators.php`): checkbox Ya/Tidak + bobot `1` (Rendah), `2` (Sedang), `3` (Tinggi) + catatan opsional (`notes`).
- **Inference Engine DB-Driven** (`forward_chaining.php`): `cek_aturan()` membaca tabel `rules` di SQLite dan mengembalikan `{ status, problems, confidence_pct, confidence_level, confidence_action, kerugian_rp, kerugian_minggu_rp, kerugian_bulan_rp, solusi, severity, matched_rules, detail, inference_ms }`.
- **Simpan & Hapus Laporan Transaksional** (`includes/save_report.php`, `includes/delete_report.php`): transaksi atomik `reports` + `report_details` dengan validasi CSRF.
- **Dashboard Analitik** (`dashboard.php`): total laporan, total kerugian rupiah, rata-rata confidence, 3 grafik Chart.js (kerugian per ruangan, distribusi status, distribusi confidence), dan tabel 50 laporan terbaru dengan aksi Hapus.
- **Manajemen Aturan Minimal** (`rules.php`): daftar seluruh aturan IF–THEN dari DB + hapus aturan dengan konfirmasi JS & CSRF.
- **Tema Global Putih (`#FFFFFF`)** (`assets/app.css`, `assets/mbg-3d.js`): seluruh halaman dan canvas 3D menggunakan background putih bersih dengan font **Plus Jakarta Sans**.

