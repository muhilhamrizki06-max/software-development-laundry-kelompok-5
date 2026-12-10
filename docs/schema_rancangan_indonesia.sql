DROP DATABASE IF EXISTS laundry_ai;
CREATE DATABASE laundry_ai CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE laundry_ai;

-- ---------------------------------------------------------------------
-- 1. users (owner, karyawan, admin)
--    owner  : owner_id = NULL
--    karyawan: owner_id = id owner-nya
--    admin  : owner_id = NULL
-- ---------------------------------------------------------------------
CREATE TABLE users (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    owner_id      INT NULL,
    nama          VARCHAR(100) NOT NULL,
    email         VARCHAR(100) NOT NULL UNIQUE,      
    password_hash VARCHAR(255) NOT NULL,
    role          ENUM('owner','karyawan','admin') NOT NULL,
    aktif         TINYINT(1) NOT NULL DEFAULT 1,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 2. lisensi
-- ---------------------------------------------------------------------
CREATE TABLE lisensi (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    owner_id     INT NOT NULL,
    kode_lisensi VARCHAR(100) NOT NULL UNIQUE,
    paket        ENUM('gratis','premium') NOT NULL DEFAULT 'gratis',
    mulai        DATE NOT NULL,
    berakhir     DATE NULL,
    aktif        TINYINT(1) NOT NULL DEFAULT 1,
    FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 3. pelanggan
--    consent_promo = checkbox "Pelanggan menyetujui info/promo WhatsApp"
-- ---------------------------------------------------------------------
CREATE TABLE pelanggan (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    owner_id      INT NOT NULL,
    nama          VARCHAR(100) NOT NULL,
    no_hp         VARCHAR(20),
    alamat        TEXT,
    consent_promo TINYINT(1) NOT NULL DEFAULT 0,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_pelanggan_owner (owner_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 4. layanan  (UI memakai nama, price, unit)
-- ---------------------------------------------------------------------
CREATE TABLE layanan (
    id        INT AUTO_INCREMENT PRIMARY KEY,
    owner_id  INT NOT NULL,
    nama      VARCHAR(100) NOT NULL,
    satuan    VARCHAR(20) NOT NULL DEFAULT 'kg',
    harga     DECIMAL(12,2) NOT NULL,
    aktif     TINYINT(1) NOT NULL DEFAULT 1,
    FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_layanan_owner (owner_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 5. transaksi (satu baris = satu nota)
--    Status mengikuti UI: Menunggu, Diproses, Siap Diambil, Selesai
--    Padanan dengan proposal: baru=menunggu, selesai=siap_diambil,
--    diambil=selesai
-- ---------------------------------------------------------------------
CREATE TABLE transaksi (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    owner_id      INT NOT NULL,
    kode_order    VARCHAR(20) NOT NULL UNIQUE,      -- contoh: ORD-1A2B3C4D
    pelanggan_id  INT NOT NULL,
    karyawan_id   INT NULL,
    tgl_masuk     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    tgl_estimasi  DATE NOT NULL,
    tgl_selesai   DATETIME NULL,
    tgl_diambil   DATETIME NULL,
    total         DECIMAL(12,2) NOT NULL DEFAULT 0,
    jumlah_bayar  DECIMAL(12,2) NOT NULL DEFAULT 0,
    metode_bayar  VARCHAR(30) NOT NULL DEFAULT 'Bayar saat ambil',
    status        ENUM('menunggu','diproses','siap_diambil','selesai') NOT NULL DEFAULT 'menunggu',
    status_bayar  ENUM('belum','lunas') NOT NULL DEFAULT 'belum',
    catatan       TEXT,
    FOREIGN KEY (owner_id)     REFERENCES users(id)     ON DELETE CASCADE,
    FOREIGN KEY (pelanggan_id) REFERENCES pelanggan(id),
    FOREIGN KEY (karyawan_id)  REFERENCES users(id),
    INDEX idx_transaksi_owner_tgl (owner_id, tgl_masuk),
    INDEX idx_transaksi_status (owner_id, status)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 6. transaksi_detail
--    qty menggantikan "berat" (UI: input Jumlah, desimal)
--    harga_satuan = salinan harga saat transaksi
-- ---------------------------------------------------------------------
CREATE TABLE transaksi_detail (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    transaksi_id  INT NOT NULL,
    layanan_id    INT NOT NULL,
    qty           DECIMAL(10,2) NOT NULL,
    harga_satuan  DECIMAL(12,2) NOT NULL,
    subtotal      DECIMAL(12,2) NOT NULL,
    FOREIGN KEY (transaksi_id) REFERENCES transaksi(id) ON DELETE CASCADE,
    FOREIGN KEY (layanan_id)   REFERENCES layanan(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 7. pengeluaran
-- ---------------------------------------------------------------------
CREATE TABLE pengeluaran (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    owner_id    INT NOT NULL,
    tanggal     DATE NOT NULL,
    kategori    VARCHAR(50) NOT NULL,               -- deterjen, listrik, gaji, dll.
    keterangan  VARCHAR(255),
    jumlah      DECIMAL(12,2) NOT NULL,
    dibuat_oleh INT NULL,
    FOREIGN KEY (owner_id)    REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (dibuat_oleh) REFERENCES users(id),
    INDEX idx_pengeluaran_owner_tgl (owner_id, tanggal)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 8. ai_insight
-- ---------------------------------------------------------------------
CREATE TABLE ai_insight (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    owner_id    INT NOT NULL,
    tipe        ENUM('peringatan','saran','prediksi','broadcast') NOT NULL,
    judul       VARCHAR(150) NOT NULL,
    isi         TEXT NOT NULL,
    dibaca      TINYINT(1) NOT NULL DEFAULT 0,
    dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_insight_owner (owner_id, dibuat_pada)
) ENGINE=InnoDB;

-- cash_shifts (halaman Kasir)
CREATE TABLE shift_kas (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    owner_id        INT NOT NULL,
    dibuka_oleh     INT NOT NULL,
    dibuka_pada     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    modal_awal      DECIMAL(12,2) NOT NULL DEFAULT 0,
    ditutup_pada    DATETIME NULL,
    kas_seharusnya  DECIMAL(12,2) NULL,
    kas_dihitung    DECIMAL(12,2) NULL,
    selisih         DECIMAL(12,2) NULL,
    catatan_tutup   TEXT,
    FOREIGN KEY (owner_id)    REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (dibuka_oleh) REFERENCES users(id)
) ENGINE=InnoDB;

-- cash_movements
CREATE TABLE mutasi_kas (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    shift_id   INT NOT NULL,
    tipe       ENUM('masuk','keluar') NOT NULL,
    jumlah     DECIMAL(12,2) NOT NULL,
    kategori   VARCHAR(50),
    catatan    VARCHAR(255),
    dibuat_oleh INT NOT NULL,
    dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (shift_id)    REFERENCES shift_kas(id) ON DELETE CASCADE,
    FOREIGN KEY (dibuat_oleh) REFERENCES users(id)
) ENGINE=InnoDB;

-- inventory_items (halaman Persediaan)
CREATE TABLE barang_stok (
    id        INT AUTO_INCREMENT PRIMARY KEY,
    owner_id  INT NOT NULL,
    nama      VARCHAR(100) NOT NULL,
    kategori  VARCHAR(50),
    satuan    VARCHAR(20) NOT NULL,
    jumlah    DECIMAL(12,2) NOT NULL DEFAULT 0,
    minimum   DECIMAL(12,2) NOT NULL DEFAULT 0,
    FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- stock_movements
CREATE TABLE mutasi_stok (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    barang_id   INT NOT NULL,
    tipe        ENUM('masuk','keluar') NOT NULL,
    jumlah      DECIMAL(12,2) NOT NULL,
    sebelum     DECIMAL(12,2) NOT NULL,
    sesudah     DECIMAL(12,2) NOT NULL,
    catatan     VARCHAR(255),
    dibuat_oleh INT NOT NULL,
    dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (barang_id)   REFERENCES barang_stok(id) ON DELETE CASCADE,
    FOREIGN KEY (dibuat_oleh) REFERENCES users(id)
) ENGINE=InnoDB;

INSERT INTO users (id, owner_id, nama, email, password_hash, role) VALUES
 (1, NULL, 'Admin Sistem',   'sistem@laundria.id', '$2y$10$REPLACE_DENGAN_HASH_DARI_password_hash', 'admin'),
 (2, NULL, 'Owner Demo',     'admin@laundria.id',  '$2y$10$REPLACE_DENGAN_HASH_DARI_password_hash', 'owner'),
 (3, 2,    'Karyawan Demo',  'karyawan@laundria.id','$2y$10$REPLACE_DENGAN_HASH_DARI_password_hash', 'karyawan');

INSERT INTO lisensi (owner_id, kode_lisensi, paket, mulai, berakhir) VALUES
 (2, 'LIC-DEMO-0001', 'gratis', CURDATE(), NULL);

INSERT INTO layanan (owner_id, nama, satuan, harga) VALUES
 (2, 'Cuci Kiloan',        'kg',   7000),
 (2, 'Cuci + Setrika',     'kg',   9000),
 (2, 'Setrika Saja',       'kg',   5000),
 (2, 'Bed Cover',          'pcs', 25000);
