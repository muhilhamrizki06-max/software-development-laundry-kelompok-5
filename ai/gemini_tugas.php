<?php
// Tugas AI berbasis Gemini: saran bisnis, saran stok, draf broadcast.
// Gemini hanya menganalisis dan merekomendasikan. Tidak ada yang mengubah data stok otomatis.
require_once __DIR__ . '/gemini.php';

function gt_bersih(string $s, int $maks = 60): string {
    $s = (string)preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $s);
    return mb_substr(trim($s), 0, $maks);
}

function gt_rapikan(string $t): string {
    $t = str_replace(['**', '__', '`'], '', $t);
    $t = (string)preg_replace('/^[ \t]*[#>]+[ \t]*/m', '', $t);
    $t = (string)preg_replace('/^[ \t]*[*\-][ \t]+/m', '- ', $t);
    return trim($t);
}

// Status tiap barang: aman | menipis | habis, plus perkiraan sisa hari dari pemakaian 30 hari terakhir.
function stok_status(mysqli $conn): array {
    $res = $conn->query("SELECT i.id, i.name, i.unit, i.quantity, i.minimum,
        COALESCE((SELECT SUM(m.quantity) FROM stock_movements m WHERE m.item_id = i.id AND m.type = 'out' AND m.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)), 0) AS keluar_30
        FROM inventory_items i ORDER BY i.name ASC");
    $hasil = [];
    while ($r = $res->fetch_assoc()) {
        $qty = (float)$r['quantity'];
        $min = (float)$r['minimum'];
        $harian = ((float)$r['keluar_30']) / 30;
        $sisa = ($harian > 0) ? (int)floor($qty / $harian) : null;
        $status = ($qty <= 0) ? 'habis' : (($qty <= $min) ? 'menipis' : 'aman');
        if ($status === 'aman' && $sisa !== null && $sisa <= 7) { $status = 'menipis'; }
        $r['status'] = $status;
        $r['sisa_hari'] = $sisa;
        $hasil[] = $r;
    }
    return $hasil;
}

// Tren harga beli (membandingkan dua pembelian terakhir). Kosong sampai kolom stock_movements.unit_price ada.
function stok_tren_harga(mysqli $conn): array {
    $ada = (int)$conn->query("SELECT COUNT(*) c FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'stock_movements' AND column_name = 'unit_price'")->fetch_assoc()['c'];
    if ($ada === 0) { return []; }
    $res = $conn->query("SELECT m.item_id, i.name, m.unit_price FROM stock_movements m JOIN inventory_items i ON i.id = m.item_id WHERE m.type = 'in' AND m.unit_price IS NOT NULL AND m.unit_price > 0 ORDER BY m.item_id ASC, m.created_at DESC, m.id DESC");
    $per = [];
    while ($r = $res->fetch_assoc()) {
        $id = (int)$r['item_id'];
        if (!isset($per[$id])) { $per[$id] = ['name' => $r['name'], 'harga' => []]; }
        if (count($per[$id]['harga']) < 2) { $per[$id]['harga'][] = (float)$r['unit_price']; }
    }
    $hasil = [];
    foreach ($per as $id => $p) {
        if (count($p['harga']) < 2 || $p['harga'][1] <= 0) { continue; }
        $persen = round((($p['harga'][0] - $p['harga'][1]) / $p['harga'][1]) * 100, 1);
        $arah = ($persen >= 2) ? 'naik' : (($persen <= -2) ? 'turun' : 'tetap');
        if ($arah !== 'tetap') {
            $hasil[$id] = ['name' => $p['name'], 'terakhir' => $p['harga'][0], 'sebelumnya' => $p['harga'][1], 'persen' => $persen, 'arah' => $arah];
        }
    }
    return $hasil;
}

// Ringkasan angka untuk Gemini (tanpa data pribadi pelanggan).
function ringkasan_bisnis(mysqli $conn): array {
    $skalar = function (string $sql) use ($conn) { $r = $conn->query($sql)->fetch_assoc(); return $r ? (float)array_values($r)[0] : 0.0; };
    $now  = (int)$skalar("SELECT COALESCE(SUM(amount),0) FROM orders WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)");
    $prev = (int)$skalar("SELECT COALESCE(SUM(amount),0) FROM orders WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 14 DAY) AND created_at < DATE_SUB(CURDATE(), INTERVAL 7 DAY)");
    $top = [];
    $res = $conn->query("SELECT s.name, COUNT(oi.id) AS cnt FROM order_items oi JOIN services s ON oi.service_id = s.id JOIN orders o ON o.id = oi.order_id WHERE o.created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) GROUP BY s.id, s.name ORDER BY cnt DESC LIMIT 3");
    while ($r = $res->fetch_assoc()) { $top[] = gt_bersih($r['name']); }
    $stok = [];
    foreach (stok_status($conn) as $s) {
        $stok[] = ['barang' => gt_bersih($s['name']), 'sisa' => (float)$s['quantity'], 'satuan' => gt_bersih($s['unit'], 20),
                   'minimum' => (float)$s['minimum'], 'status' => $s['status'], 'perkiraan_habis_hari' => $s['sisa_hari']];
    }
    $tren = [];
    foreach (stok_tren_harga($conn) as $t) { $tren[] = ['barang' => gt_bersih($t['name']), 'arah' => $t['arah'], 'persen' => $t['persen']]; }
    return [
        'omzet_7_hari_terakhir'    => $now,
        'omzet_7_hari_sebelumnya'  => $prev,
        'perubahan_persen'         => ($prev > 0) ? round((($now - $prev) / $prev) * 100, 1) : null,
        'order_30_hari_terakhir'   => (int)$skalar("SELECT COUNT(*) FROM orders WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)"),
        'layanan_terlaris'         => $top,
        'stok'                     => $stok,
        'tren_harga_beli'          => $tren,
    ];
}

function saran_bisnis_bawaan(array $d): string {
    $b = [];
    if ($d['perubahan_persen'] !== null && $d['perubahan_persen'] < 0) {
        $b[] = '1. Omzet 7 hari turun ' . abs($d['perubahan_persen']) . '% dibanding minggu lalu. Jalankan promo dan kirim broadcast ke pelanggan lama.';
    } else {
        $b[] = '1. Omzet 7 hari stabil atau naik. Pertahankan kualitas dan ketepatan waktu layanan.';
    }
    if (!empty($d['layanan_terlaris'])) { $b[] = '2. Layanan terlaris: ' . implode(', ', $d['layanan_terlaris']) . '. Jadikan layanan ini unggulan di promo.'; }
    $n = count(array_filter($d['stok'], fn($s) => $s['status'] !== 'aman'));
    if ($n > 0) { $b[] = '3. Ada ' . $n . ' barang stok yang menipis atau habis. Segera belanja ulang.'; }
    return implode("\n", $b);
}

function saran_stok_bawaan(array $d): string {
    $b = [];
    foreach ($d['stok'] as $s) {
        if ($s['status'] === 'aman') { continue; }
        $b[] = '- ' . $s['barang'] . ' ' . $s['status'] . ': sisa ' . $s['sisa'] . ' ' . $s['satuan'] . ' (minimum ' . $s['minimum'] . ').'
             . ($s['perkiraan_habis_hari'] !== null ? ' Perkiraan habis ' . $s['perkiraan_habis_hari'] . ' hari lagi.' : '');
    }
    foreach ($d['tren_harga_beli'] as $t) { $b[] = '- Harga beli ' . $t['barang'] . ' ' . $t['arah'] . ' ' . abs($t['persen']) . '%.'; }
    return $b ? implode("\n", $b) : 'Semua stok masih aman.';
}

function gt_jalankan(string $prompt, string $cadangan): array {
    $r = gemini_tanya($prompt);
    if ($r['ok']) { return ['ok' => true, 'teks' => gt_rapikan($r['teks']), 'pesan' => '', 'sumber' => 'Gemini']; }
    return ['ok' => false, 'teks' => $cadangan, 'pesan' => $r['pesan'], 'sumber' => 'Aturan bawaan'];
}

function gemini_saran_bisnis(mysqli $conn): array {
    $d = ringkasan_bisnis($conn);
    $prompt = "Kamu asisten bisnis untuk pemilik usaha laundry kecil di Indonesia.\n"
        . "Data ringkas (JSON): " . json_encode($d, JSON_UNESCAPED_UNICODE) . "\n"
        . "Tugas: beri 3 saran praktis untuk minggu ini berdasarkan data itu.\n"
        . "Aturan: bahasa Indonesia, poin bernomor, maksimal 120 kata, jangan mengarang angka yang tidak ada di data, jangan menyebut nama pelanggan.";
    return gt_jalankan($prompt, saran_bisnis_bawaan($d));
}

function gemini_saran_stok(mysqli $conn): array {
    $d = ringkasan_bisnis($conn);
    $prompt = "Kamu asisten pengelola stok untuk usaha laundry kecil di Indonesia.\n"
        . "Data stok dan tren harga beli (JSON): " . json_encode(['stok' => $d['stok'], 'tren_harga_beli' => $d['tren_harga_beli']], JSON_UNESCAPED_UNICODE) . "\n"
        . "Tugas: tentukan barang yang perlu dibeli lebih dulu dan jelaskan singkat alasannya. Jika harga beli sedang naik, sarankan membeli lebih awal. Jika turun, sarankan membeli sekarang.\n"
        . "Aturan: bahasa Indonesia, maksimal 100 kata, jangan mengarang harga atau jumlah yang tidak ada di data. Jika semua stok aman, katakan aman.";
    return gt_jalankan($prompt, saran_stok_bawaan($d));
}

// Draf pesan WhatsApp. Harus memuat {nama}; jika tidak, dipakai templat bawaan.
function gemini_draf_broadcast(mysqli $conn, string $audience, string $templat): array {
    $d = ringkasan_bisnis($conn);
    $tujuan = ($audience === 'ready')
        ? 'memberi tahu pelanggan bahwa cucian mereka sudah selesai dan siap diambil'
        : 'mengajak pelanggan lama kembali mencuci dengan promo';
    $prompt = "Tulis satu pesan WhatsApp singkat dalam bahasa Indonesia dari sebuah usaha laundry bernama Laundria untuk " . $tujuan . ".\n"
        . "Data ringkas: layanan terlaris " . json_encode($d['layanan_terlaris'], JSON_UNESCAPED_UNICODE) . ".\n"
        . "Aturan: ramah, maksimal 60 kata, WAJIB memuat tulisan {nama} persis seperti itu sebagai pengganti nama pelanggan, jangan menjanjikan diskon atau harga yang tidak ada di data, jangan menyebut data pelanggan lain. Keluarkan hanya isi pesannya.";
    $r = gemini_tanya($prompt);
    if (!$r['ok']) { return ['ok' => false, 'teks' => $templat, 'pesan' => $r['pesan']]; }
    $t = mb_substr(gt_rapikan($r['teks']), 0, 600);
    if (strpos($t, '{nama}') === false) {
        return ['ok' => false, 'teks' => $templat, 'pesan' => 'Draf Gemini tidak memuat {nama}, memakai templat bawaan.'];
    }
    return ['ok' => true, 'teks' => $t, 'pesan' => ''];
}