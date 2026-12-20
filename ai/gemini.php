<?php
// Pemanggilan Gemini (paket gratis). Kunci API dibaca dari config/ai_config.php (tidak masuk Git)
// atau dari variabel lingkungan GEMINI_API_KEY.

function gemini_config(): array {
    $cfg = ['api_key' => '', 'model' => '', 'timeout' => 15];
    $file = dirname(__DIR__) . '/config/ai_config.php';
    if (is_file($file)) {
        $loaded = require $file;
        if (is_array($loaded)) { $cfg = array_merge($cfg, $loaded); }
    }
    $env = getenv('GEMINI_API_KEY');
    if ($env) { $cfg['api_key'] = $env; }
    return $cfg;
}

function gemini_tersedia(): bool {
    $c = gemini_config();
    return $c['api_key'] !== '' && strpos($c['api_key'], 'ISI_') !== 0
        && $c['model'] !== '' && strpos($c['model'], 'ISI_') !== 0
        && function_exists('curl_init');
}

// Hasil: ['ok' => bool, 'teks' => string, 'pesan' => string, 'kode' => int]
function gemini_tanya(string $prompt): array {
    $gagal = fn(string $pesan, int $kode = 0) => ['ok' => false, 'teks' => '', 'pesan' => $pesan, 'kode' => $kode];
    if (!gemini_tersedia()) { return $gagal('Gemini belum dikonfigurasi (isi config/ai_config.php).'); }
    $c = gemini_config();

    $url  = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($c['model']) . ':generateContent';
    $body = json_encode([
        'contents'         => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
        'generationConfig' => ['temperature' => 0.6, 'maxOutputTokens' => 2048],
    ]);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'x-goog-api-key: ' . $c['api_key']],
        CURLOPT_POSTFIELDS     => $body,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => (int)$c['timeout'],
        CURLOPT_CONNECTTIMEOUT => 8,
    ]);
    $resp = curl_exec($ch);
    $kode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    if ($resp === false) { return $gagal('Tidak bisa terhubung ke Gemini: ' . $err); }
    $data = json_decode($resp, true);

    if ($kode === 429) { return $gagal('Batas pemakaian paket gratis tercapai. Coba lagi nanti.', $kode); }
    if ($kode === 400 || $kode === 403) { return $gagal('Kunci API atau nama model tidak valid (kode ' . $kode . ').', $kode); }
    if ($kode === 404) { return $gagal('Nama model tidak ditemukan. Periksa nama model di AI Studio.', $kode); }
    if ($kode < 200 || $kode >= 300) {
        $m = is_array($data) ? (string)($data['error']['message'] ?? '') : '';
        return $gagal('Gemini mengembalikan kode ' . $kode . ($m !== '' ? ': ' . mb_substr($m, 0, 120) : ''), $kode);
    }

    $teks = '';
    if (is_array($data)) {
        foreach (($data['candidates'][0]['content']['parts'] ?? []) as $bagian) {
            if (isset($bagian['text']) && empty($bagian['thought'])) { $teks .= $bagian['text']; }
        }
    }
    $selesai = is_array($data) ? (string)($data['candidates'][0]['finishReason'] ?? '') : '';
    $blokir  = is_array($data) ? (string)($data['promptFeedback']['blockReason'] ?? '') : '';
    if (trim($teks) === '') { return $gagal('Gemini tidak mengembalikan teks' . ($blokir !== '' ? ' (diblokir: ' . $blokir . ')' : ($selesai !== '' ? ' (alasan selesai: ' . $selesai . ')' : '')) . '.', $kode); }
    return ['ok' => true, 'teks' => trim($teks), 'pesan' => '', 'kode' => $kode];
}