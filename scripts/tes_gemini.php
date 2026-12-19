<?php
// Tes sambungan Gemini dari terminal: php scripts\tes_gemini.php
require_once dirname(__DIR__) . '/ai/gemini.php';
if (!gemini_tersedia()) { exit("Belum dikonfigurasi: isi config/ai_config.php (api_key dan model).\n"); }
$r = gemini_tanya('Balas satu kalimat pendek dalam bahasa Indonesia: halo dari Laundria.');
if ($r['ok']) { echo "BERHASIL (kode " . $r['kode'] . "): " . mb_substr($r['teks'], 0, 200) . "\n"; }
else { echo "GAGAL: " . $r['pesan'] . "\n"; }