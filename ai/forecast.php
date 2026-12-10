<?php
// Prediksi omzet 30 hari ke depan dengan regresi linear sederhana (kuadrat terkecil).
// Pembanding: rata-rata bergerak 7 hari terakhir.
const FORECAST_RENTANG_HARI   = 60; // data yang dipakai: 60 hari terakhir
const FORECAST_MIN_HARI       = 14; // rentang data minimum (hari)
const FORECAST_MIN_HARI_AKTIF = 7;  // minimal jumlah hari yang punya transaksi

function forecast_omzet(mysqli $conn): array {
    $hasil = ['ok' => false, 'pesan' => '', 'jumlah_hari' => 0, 'tren' => 'stabil',
              'prediksi_30_hari' => 0, 'rata_bergerak_30_hari' => 0, 'kemiringan' => 0];
    $rentang = (int)FORECAST_RENTANG_HARI;
    $hariIni = $conn->query("SELECT CURDATE() AS t")->fetch_assoc()['t'];
    $res = $conn->query("SELECT DATE(created_at) AS d, COALESCE(SUM(amount),0) AS total FROM orders WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL $rentang DAY) GROUP BY DATE(created_at) ORDER BY d");
    $perHari = [];
    while ($r = $res->fetch_assoc()) { $perHari[$r['d']] = (float)$r['total']; }

    if (count($perHari) < FORECAST_MIN_HARI_AKTIF) {
        $hasil['pesan'] = 'Data belum memadai: baru ' . count($perHari) . ' hari yang punya transaksi, minimal ' . FORECAST_MIN_HARI_AKTIF . ' hari.';
        return $hasil;
    }

    $utc   = new DateTimeZone('UTC');
    $awal  = new DateTime(array_key_first($perHari), $utc);
    $akhir = new DateTime($hariIni, $utc);
    $n     = (int)$awal->diff($akhir)->days + 1;
    if ($n < FORECAST_MIN_HARI) {
        $hasil['pesan'] = 'Data belum memadai: rentang data baru ' . $n . ' hari, minimal ' . FORECAST_MIN_HARI . ' hari.';
        return $hasil;
    }

    // Deret omzet harian (hari tanpa transaksi dihitung 0)
    $y = [];
    for ($i = 0; $i < $n; $i++) {
        $tgl = (clone $awal)->modify("+$i day")->format('Y-m-d');
        $y[] = $perHari[$tgl] ?? 0.0;
    }

    // Regresi linear: y = a + b*x, x = nomor hari
    $sx = $sy = $sxy = $sxx = 0.0;
    foreach ($y as $i => $v) { $sx += $i; $sy += $v; $sxy += $i * $v; $sxx += $i * $i; }
    $den   = $n * $sxx - $sx * $sx;
    $b     = $den != 0 ? ($n * $sxy - $sx * $sy) / $den : 0.0;
    $a     = ($sy - $b * $sx) / $n;
    $total = 0.0;
    for ($k = 0; $k < 30; $k++) { $total += max(0.0, $a + $b * ($n + $k)); }

    $rata  = $sy / $n;
    $tren  = 'stabil';
    if ($rata > 0 && abs($b) >= 0.01 * $rata) { $tren = $b > 0 ? 'naik' : 'turun'; }

    $ma7 = array_sum(array_slice($y, -7)) / min(7, $n);

    $hasil['ok']                    = true;
    $hasil['jumlah_hari']           = $n;
    $hasil['tren']                  = $tren;
    $hasil['kemiringan']            = round($b);
    $hasil['prediksi_30_hari']      = (int)round($total);
    $hasil['rata_bergerak_30_hari'] = (int)round($ma7 * 30);
    return $hasil;
}

function simpan_prediksi(mysqli $conn, array $fc): string {
    if (empty($fc['ok'])) { return 'Prediksi belum bisa disimpan: ' . $fc['pesan']; }
    $judul = 'Prediksi Omzet 30 Hari (Regresi Linear)';
    $isi   = 'Perkiraan omzet 30 hari ke depan Rp ' . number_format($fc['prediksi_30_hari'], 0, ',', '.')
           . ' (tren ' . $fc['tren'] . ', dihitung dari ' . $fc['jumlah_hari'] . ' hari data). '
           . 'Pembanding rata-rata bergerak 7 hari: Rp ' . number_format($fc['rata_bergerak_30_hari'], 0, ',', '.') . '.';
    try {
        $stmt = $conn->prepare("INSERT INTO ai_insight (tipe, judul, isi) VALUES ('prediksi', ?, ?)");
        $stmt->bind_param('ss', $judul, $isi);
        $stmt->execute();
        return 'Prediksi disimpan ke riwayat insight.';
    } catch (mysqli_sql_exception $e) {
        return 'Prediksi gagal disimpan ke ai_insight. Periksa tipe kolom tipe.';
    }
}