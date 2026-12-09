# Skenario dan Hasil Pengujian Backend

Lingkungan: XAMPP (MySQL), PHP built-in server, database laundria2 dengan schema commit 4df3978.
Akun uji lokal: owner@laundria.id (owner) dan siti@laundria.id (karyawan).

## Hasil pengujian

| Kode | Skenario | Hasil aktual | Status |
|---|---|---|---|
| T-01 | Login owner dengan akun uji | Masuk ke dashboard | Lulus |
| T-02 | Login dengan kata sandi salah | Muncul pesan "Email atau kata sandi salah." | Lulus |
| T-03 | Input order oleh karyawan | Data tersimpan di tabel orders | Lulus |
| T-04 | Ubah status order di Daftar Nota | (isi setelah diuji) | |
| T-05 | Laporan owner sesuai order yang dibuat | (isi setelah diuji) | |
| A-01 | Karyawan membuka halaman owner | (isi setelah diuji) | |
| A-02 | Halaman owner, karyawan, dan AI dibuka tanpa login | Keempat halaman (karyawan/index.php, owner/reports.php, owner/employees.php, ai/ai.php) dialihkan 302 ke auth/login.php | Lulus |
| AI-01 | Halaman Analisis dan AI | (isi setelah diuji) | |

## Temuan

1. Dengan schema commit 0f75d17 (12 tabel bahasa Indonesia), login gagal karena auth/login.php membaca kolom password, active, dan name, sedangkan tabel users memakai password_hash, aktif, dan nama.
2. Dengan schema yang sama, dashboard karyawan error: Table 'laundria2.orders' doesn't exist (karyawan/index.php baris 6). Kode memakai 13 tabel bahasa Inggris, schema 0f75d17 memakai 12 tabel bahasa Indonesia.
3. Data awal tabel users di schema 0f75d17 berisi hash palsu (REPLACE_DENGAN_HASH_DARI_password_hash), sehingga login tidak mungkin berhasil.
4. Setelah memakai schema commit 4df3978, login, input order, dan halaman laporan berjalan.