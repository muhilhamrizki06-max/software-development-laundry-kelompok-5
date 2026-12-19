# Skenario dan Hasil Pengujian Backend

Lingkungan: XAMPP (MySQL), PHP built-in server, database laundria dengan schema commit 4df3978.
Akun uji lokal: owner@laundria.id (owner) dan siti@laundria.id (karyawan).

## Hasil pengujian

| Kode | Skenario | Hasil aktual | Status |
|---|---|---|---|
| T-01 | Login owner dengan akun uji | Masuk ke dashboard | Lulus |
| T-02 | Login dengan kata sandi salah | Muncul pesan "Email atau kata sandi salah." | Lulus |
| T-03 | Input order oleh karyawan | Data tersimpan di tabel orders | Lulus |
| T-04 | Ubah status order di Daftar Nota | Status order ORD-7BDFF09C berubah dari Menunggu menjadi Selesai dan tetap Selesai di daftar nota. Dilakukan oleh akun karyawan | Lulus |
| T-05 | Laporan owner sesuai order yang dibuat | Laporan menampilkan 3 transaksi dengan total Rp 38.500 (10.500 + 7.000 + 21.000) dan rata-rata Rp 12.833. Angka cocok dengan data order | Lulus |
| A-01 | Karyawan membuka halaman owner | Akun karyawan (Siti) membuka owner/reports.php dan ditolak dengan pesan 'Halaman ini khusus untuk Owner.' Tidak ada data laporan yang tampil | Lulus |
| A-02 | Halaman owner, karyawan, dan AI dibuka tanpa login | Keempat halaman (karyawan/index.php, owner/reports.php, owner/employees.php, ai/ai.php) dialihkan 302 ke auth/login.php | Lulus |
| AI-01 | Halaman Analisis dan AI | Halaman terbuka tanpa error. Peringatan tren omzet 7 hari tampil (Rp 38.500, stabil) dan status order sesuai estimasi. Prediksi, saran, dan broadcast terkunci di paket tanpa Premium | Lulus |
| AI-02 | Prediksi regresi linear (Premium, data 22 hari) | Belum diuji | |
| AI-03 | Data kurang dari batas minimum | Dengan 1 hari data transaksi, kotak prediksi menampilkan "Data belum memadai: baru 1 hari yang punya transaksi, minimal 7 hari." | Lulus |
| AI-04 | Simpan prediksi ke riwayat insight | Belum diuji | |

## Temuan

1. Dengan schema commit 0f75d17 (12 tabel bahasa Indonesia), login gagal karena auth/login.php membaca kolom password, active, dan name, sedangkan tabel users memakai password_hash, aktif, dan nama.
2. Dengan schema yang sama, dashboard karyawan error: Table 'laundria.orders' doesn't exist (karyawan/index.php baris 6). Kode memakai 13 tabel bahasa Inggris, schema 0f75d17 memakai 12 tabel bahasa Indonesia.
3. Data awal tabel users di schema 0f75d17 berisi hash palsu (REPLACE_DENGAN_HASH_DARI_password_hash), sehingga login tidak mungkin berhasil.
4. Setelah memakai schema commit 4df3978, login, input order, dan halaman laporan berjalan.
