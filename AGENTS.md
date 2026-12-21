# Bank Sampah Sindangheula — Agent Instructions

Panduan ringkas untuk agen lokal maupun Google Antigravity Remote Agents (cloud/HP).

## 1. Arsitektur & Konvensi Sistem

- **Stack:** PHP 8.3+/8.5, Laravel 13, Livewire 4, Filament 5 (panel `/backoffice`), Tailwind CSS v4 (Vite), Pest 4 (`phpunit.xml` memakai SQLite `:memory:`), MySQL 8.0 / MariaDB 10.11.
- **Jumlah tabel basis data:** 67 tabel relasional + 16 trigger keamanan. Hindari perubahan skema destruktif; setiap pembaruan skema harus bersifat *additive* agar tetap kompatibel dengan arsip SQL pengujian lama.
- **Empat peran aktif (RBAC):** `warga`, `petugas`, `bendahara`, `admin` (tanpa `superadmin`). Pembatasan wilayah mengikuti hierarki `dusun → rw → rt → service_area_rt → staff_service_areas` (`is_active`, `active_from`, `active_to`) serta *claim lock* satu pelaksana.
- **Atribut asal kanal (`source_channel`):** Nilai valid `web` atau `telegram` (helper `App\Support\SourceChannel`), bersifat `nullable` di basis data untuk menjaga data historis (`Tidak tercatat` di UI). Pada `sandbox_payouts`, kolom `source_channel` ikut dikunci immutable oleh trigger `sandbox_payouts_identity_update`.
- **Tautan Telegram 1:1:** Masa berlaku bawaan **7 hari** (`config('telegram.link_expiry_days', 7)`) tersimpan pada `telegram_links.authorized_until`, dapat diperpanjang kapan saja via web (`Profil → Telegram`) dengan konfirmasi kata sandi. Tautan kedaluwarsa otomatis menolak interaksi bot dan membatalkan antrean pesan pribadi (`SendTelegramOutbox`).
- **Pencadangan & Pemulihan DRP:** Dijalankan melalui `App\Domain\Operations\Services\BackupExecutionService` (PDO murni tanpa ketergantungan binary `mysqldump`/`mysql`) dari halaman Backoffice `Kontrol Teknis → Cadangan`.

## 2. Pengujian & Verifikasi

- Jalankan uji otomatis penuh sebelum klaim selesai: `php artisan test` (seluruh rangkaian Pest pada SQLite in-memory).
- Jika mengubah file Blade/Tailwind di `resources/views/` atau `resources/css/`, jalankan `npm run build` untuk memperbarui `public/build/`.
- Bedakan dengan tegas antara hasil uji otomatis Pest (SQLite/respons tersimulasi), uji MySQL lokal, dan kondisi server produksi (`sms-sindangheula.id`). Jangan pernah menjalankan transaksi dana nyata atau memodifikasi data produksi tanpa izin eksplisit.

## 3. Preferensi Alur Kerja

- **Browser QA Policy:** Utamakan pemeriksaan kode/konfigurasi statis; jangan meluncurkan browser otomatis kecuali diminta eksplisit oleh pengguna.
- **Edit terfokus (surgical edits):** Pertahankan bagian kode, salinan antarmuka, dan arsitektur yang tidak terdampak.
- **Git commit:** Gunakan pesan commit bahasa Indonesia yang ringkas, **tanpa** baris `Co-Authored-By`.
- **Jangan membuat arsip `.zip`** kecuali diminta secara eksplisit.
