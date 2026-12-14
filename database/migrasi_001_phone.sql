-- Migrasi 001: tambah kolom phone (no HP) pada tabel users.
-- Jalankan sekali pada database yang sudah berjalan:
--   mysql -u root laundria < database\migrasi_001_phone.sql
ALTER TABLE users ADD COLUMN IF NOT EXISTS phone VARCHAR(20) NULL AFTER email;