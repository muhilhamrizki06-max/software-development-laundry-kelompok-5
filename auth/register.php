<?php
require_once dirname(__DIR__) . '/config/koneksi.php';

// Kebijakan pendaftaran (ubah di sini bila PM menginginkan aturan lain)
const OWNER_BEBAS_DAFTAR         = true; // false = pendaftaran owner ditutup
const KARYAWAN_BUTUH_PERSETUJUAN = true; // true = akun karyawan baru nonaktif sampai diaktifkan owner

if (!empty($_SESSION['user'])) {
    header('Location: ../karyawan/index.php');
    exit;
}

function reg_h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

$err = '';
$pesanSukses = '';
$old = ['name' => '', 'email' => '', 'phone' => '', 'role' => 'owner'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['name']  = trim($_POST['name'] ?? '');
    $old['email'] = trim($_POST['email'] ?? '');
    $old['phone'] = trim($_POST['phone'] ?? '');
    $old['role']  = (($_POST['role'] ?? '') === 'employee') ? 'employee' : 'owner';
    $pass  = (string)($_POST['password'] ?? '');
    $pass2 = (string)($_POST['password2'] ?? '');
    $digits = preg_replace('/\D/', '', $old['phone']);
    $phoneSimpan = substr(preg_replace('/[^0-9+]/', '', $old['phone']), 0, 20);

    if (!verify_csrf()) {
        $err = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.';
    } elseif (mb_strlen($old['name']) < 2 || mb_strlen($old['name']) > 100) {
        $err = 'Nama harus 2 sampai 100 karakter.';
    } elseif (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || strlen($old['email']) > 100) {
        $err = 'Format email tidak valid.';
    } elseif (strlen($digits) < 8 || strlen($digits) > 15) {
        $err = 'Nomor HP harus berisi 8 sampai 15 angka.';
    } elseif (strlen($pass) < 8) {
        $err = 'Kata sandi minimal 8 karakter.';
    } elseif ($pass !== $pass2) {
        $err = 'Konfirmasi kata sandi tidak sama.';
    } elseif ($old['role'] === 'owner' && !OWNER_BEBAS_DAFTAR) {
        $err = 'Pendaftaran owner sedang ditutup.';
    } else {
        try {
            $cek = $conn->prepare('SELECT id FROM users WHERE email = ?');
            $cek->bind_param('s', $old['email']);
            $cek->execute();
            if ($cek->get_result()->num_rows > 0) {
                $err = 'Email sudah terdaftar. Silakan masuk.';
            } else {
                $hash   = password_hash($pass, PASSWORD_DEFAULT);
                $role   = $old['role'];
                $posisi = ($role === 'owner') ? 'Owner' : 'Karyawan';
                $aktif  = ($role === 'employee' && KARYAWAN_BUTUH_PERSETUJUAN) ? 0 : 1;
                $stmt = $conn->prepare('INSERT INTO users (name, email, phone, password, role, position, active) VALUES (?, ?, ?, ?, ?, ?, ?)');
                $stmt->bind_param('ssssssi', $old['name'], $old['email'], $phoneSimpan, $hash, $role, $posisi, $aktif);
                $stmt->execute();
                $pesanSukses = $aktif
                    ? 'Pendaftaran berhasil. Silakan masuk dengan email dan kata sandi Anda.'
                    : 'Pendaftaran berhasil. Akun karyawan menunggu diaktifkan oleh Owner di menu Karyawan.';
                $old = ['name' => '', 'email' => '', 'phone' => '', 'role' => 'owner'];
            }
        } catch (mysqli_sql_exception $e) {
            if ((int)$e->getCode() === 1062) {
                $err = 'Email sudah terdaftar. Silakan masuk.';
            } elseif ((int)$e->getCode() === 1054) {
                $err = 'Kolom phone belum ada di database. Jalankan database/migrasi_001_phone.sql.';
            } else {
                error_log('Registrasi gagal: ' . $e->getMessage());
                $err = 'Pendaftaran gagal. Coba lagi nanti.';
            }
        }
    }
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Daftar — Laundria</title>
  <link rel="stylesheet" href="../public/assets/css/style.css">
</head>
<body style="background:#f1f6f3; min-height:100vh; display:flex; align-items:center; justify-content:center; padding:24px;">
  <main style="width:100%; max-width:440px; background:#fff; border-radius:20px; padding:32px; box-shadow:0 10px 40px rgba(0,0,0,.06);">
    <h1 style="font-size:24px; font-weight:800; color:#0b3d2e; margin-bottom:6px;">Daftar akun Laundria</h1>
    <p style="font-size:12px; color:#83988e; margin-bottom:20px;">Isi data Anda dan buat kata sandi sendiri.</p>

    <?php if ($err): ?><div class="alert alert-danger" style="margin-bottom:14px;"><?= reg_h($err) ?></div><?php endif; ?>
    <?php if ($pesanSukses): ?><div class="alert alert-success" style="margin-bottom:14px;"><?= reg_h($pesanSukses) ?> <a href="login.php" style="text-decoration:underline;">Ke halaman masuk</a></div><?php endif; ?>

    <form method="POST" autocomplete="off">
      <?= csrf_field() ?>
      <div class="form-group">
        <label class="form-label">Nama lengkap</label>
        <input type="text" name="name" class="form-input" maxlength="100" value="<?= reg_h($old['name']) ?>" required>
      </div>
      <div class="form-group">
        <label class="form-label">Email</label>
        <input type="email" name="email" class="form-input" maxlength="100" value="<?= reg_h($old['email']) ?>" required>
      </div>
      <div class="form-group">
        <label class="form-label">Nomor HP</label>
        <input type="tel" name="phone" class="form-input" maxlength="20" placeholder="08xxxxxxxxxx" value="<?= reg_h($old['phone']) ?>" required>
      </div>
      <div class="form-group">
        <label class="form-label">Daftar sebagai</label>
        <select name="role" class="form-input">
          <option value="owner" <?= $old['role'] === 'owner' ? 'selected' : '' ?>>Owner (pemilik laundry)</option>
          <option value="employee" <?= $old['role'] === 'employee' ? 'selected' : '' ?>>Karyawan</option>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label">Kata sandi (minimal 8 karakter)</label>
        <input type="password" name="password" class="form-input" minlength="8" autocomplete="new-password" required>
      </div>
      <div class="form-group">
        <label class="form-label">Ulangi kata sandi</label>
        <input type="password" name="password2" class="form-input" minlength="8" autocomplete="new-password" required>
      </div>
      <button type="submit" class="btn-primary btn-block" style="height:44px; font-size:13px;">Daftar</button>
    </form>
    <p style="font-size:12px; color:#7c9288; margin-top:16px; text-align:center;">Sudah punya akun? <a href="login.php" style="color:#25755a; font-weight:700;">Masuk</a></p>
  </main>
</body>
</html>