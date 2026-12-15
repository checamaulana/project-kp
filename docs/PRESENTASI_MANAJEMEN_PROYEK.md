---
marp: true
theme: default
paginate: true
header: 'SIM SURAT RSGM UNIMUS - Manajemen Proyek'
footer: 'MK Manajemen Proyek | RSGM UNIMUS 2026'
style: |
  section { font-family: Inter, Arial, sans-serif; }
  h1 { color: #0F766E; }
  h2 { color: #0F766E; border-bottom: 3px solid #0F766E; padding-bottom: 6px; }
  table { font-size: 0.82em; }
---

<!-- Cara pakai: install extension "Marp for VS Code" -> Open Preview. Export: Export Slide Deck -> PPTX/PDF. CLI: npx @marp-team/marp-cli@latest docs/PRESENTASI_MANAJEMEN_PROYEK.md -o presentasi.pptx. Durasi saran 12-15 menit. -->

# SIM SURAT RSGM UNIMUS
## Sistem Informasi Manajemen Surat Terpusat, Real-Time dan Terdokumentasi

**Mata Kuliah: Manajemen Proyek**
Studi kasus: Rumah Sakit Gigi dan Mulut UNIMUS Semarang
Stack: Laravel 12 + Inertia.js 2 + React 18 + TypeScript + MySQL

---

## Agenda Presentasi

1. Latar belakang dan identifikasi masalah
2. Tujuan proyek (SMART) dan Project Charter
3. Stakeholder dan persona pengguna
4. Ruang lingkup (In-Scope / Out-of-Scope)
5. WBS - fitur utama
6. Alur proses bisnis (To-Be)
7. Teknologi yang digunakan
8. Jadwal dan milestone (21 hari)
9. Risiko dan mitigasi
10. Kriteria keberhasilan (KPI) + penutup

> Fokus MK Manajemen Proyek: Scope - Time - Cost - Quality - Risk - Stakeholder

---

## 1. Latar Belakang dan Masalah

**Kondisi saat ini (As-Is):** RSGM masih memakai SIMSURAT lama + semi-manual (buku arsip + kertas disposisi terpisah).

| # | Masalah | Dampak |
|---|---------|--------|
| 1 | Surat sulit dilacak posisinya | Tidak tahu surat di siapa |
| 2 | Disposisi kertas, tidak tercatat | Rawan hilang, tanpa audit trail |
| 3 | Rekap bulanan manual | 30 menit - 2 hari utk rekap ulang |
| 4 | Tanpa notifikasi otomatis | Staf tidak tahu ada surat untuknya |
| 5 | Koordinasi unit-pimpinan tersebar | Approval Rektor lambat (fisik) |

**Kebutuhan:** satu sistem terpusat untuk alur **Surat Masuk -> Disposisi -> Surat Keluar -> Rekap**.

---

## 2. Project Charter Singkat

| Elemen | Isi |
|--------|-----|
| Nama proyek | SIM SURAT RSGM UNIMUS |
| Owner | Mahasiswa KP / Tim Pengembang |
| Sponsor | Rektor, TU, Kepala Unit RSGM |
| Target | Digitalisasi penuh alur surat (MVP 4 minggu) |
| Batasan | Single-tenant, web responsif, on-premise, tanpa integrasi SIMRS/SSO |
| Asumsi | Ubuntu 22.04 + MySQL 8, browser modern, intranet stabil |

**Tujuan SMART:** pencarian 30 mnt -> < 2 mnt; 100% surat punya audit trail; rekap 2 hari -> < 2 jam; approval Rektor terdokumentasi.

---

## 3. Stakeholder dan Persona

| Role | Contoh persona | Strategi |
|------|---------------|----------|
| Superadmin / Rektor | Prof. Budi - final approval | Kuasa+minat tinggi -> kelola erat |
| Admin TU | Siti Aminah (TU) - input harian | Pengguna inti -> libatkan aktif |
| Kepala Unit | dr. Arifah (IT) - ACC dan teruskan | Approver -> jaga puas |
| Staf | Andi (Poli Gigi) - tindak lanjut | Terbanyak -> beri training |
| Admin IT | Deploy dan backup | Pendukung -> informasikan |

**RBAC:** superadmin > admin_tu > kepala_unit > staf. Hanya akun active bisa login. Register publik -> pending -> di-approve superadmin.
