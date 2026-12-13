<?php

include '../config/auth.php';
include '../config/database.php';

date_default_timezone_set('Asia/Jakarta');

mysqli_set_charset($conn, 'utf8mb4');

// Hanya menerima permintaan POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: riwayat_whatsapp.php');
    exit;
}

// Ambil ID orang tua
$idOrtu = (int)($_POST['id_ortu'] ?? 0);

if ($idOrtu <= 0) {
    header('Location: riwayat_whatsapp.php?uji=gagal');
    exit;
}

// Ambil data orang tua dari database
$stmt = $conn->prepare("
    SELECT id_ortu, nama_ortu, no_hp
    FROM orang_tua
    WHERE id_ortu = ?
    LIMIT 1
");

$stmt->bind_param('i', $idOrtu);
$stmt->execute();

$ortu = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$ortu || empty($ortu['no_hp'])) {
    header('Location: riwayat_whatsapp.php?uji=nomor');
    exit;
}

// Normalisasi nomor WhatsApp
$nomor = preg_replace('/\D+/', '', $ortu['no_hp']);

if (str_starts_with($nomor, '0')) {
    $nomor = '62' . substr($nomor, 1);
} elseif (str_starts_with($nomor, '8')) {
    $nomor = '62' . $nomor;
}

if (!preg_match('/^62[0-9]{9,13}$/', $nomor)) {
    header('Location: riwayat_whatsapp.php?uji=nomor');
    exit;
}

// Ambil konfigurasi Fonnte
$config = require '../config/fonnte.php';

if (empty($config['token'])) {
    header('Location: riwayat_whatsapp.php?uji=konfigurasi');
    exit;
}

$endpoint = $config['endpoint'] ?? 'https://api.fonnte.com/send';

// Simpan riwayat pengujian
$stmtLog = $conn->prepare("
    INSERT INTO log_uji_whatsapp
        (id_ortu, nomor_tujuan, status)
    VALUES (?, ?, 'pending')
");

$stmtLog->bind_param('is', $idOrtu, $nomor);
$stmtLog->execute();

$idLog = $conn->insert_id;
$stmtLog->close();

// Susun pesan pengujian
$namaOrtu = trim($ortu['nama_ortu'] ?? '');

if ($namaOrtu === '') {
    $namaOrtu = 'Bapak/Ibu';
}

$pesan =
    "PESAN UJI COBA PAUD MONITORING\n\n" .
    "Assalamu'alaikum {$namaOrtu}.\n\n" .
    "Pesan ini merupakan pengujian koneksi WhatsApp " .
    "PAUD Monitoring melalui Fonnte.\n\n" .
    "Jika pesan ini diterima, pengiriman WhatsApp berhasil dipanggil.\n\n" .
    "Terima kasih.\nPAUD Monitoring";

try {

    if (!function_exists('curl_init')) {
        throw new RuntimeException('Ekstensi PHP cURL belum aktif.');
    }

    $curl = curl_init();

    curl_setopt_array($curl, [
        CURLOPT_URL => $endpoint,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => [
            'target' => $nomor,
            'message' => $pesan
        ],
        CURLOPT_HTTPHEADER => [
            'Authorization: ' . $config['token']
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT => 30
    ]);

    $response = curl_exec($curl);
    $curlError = curl_error($curl);
    $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);

    curl_close($curl);

    if ($response === false) {
        throw new RuntimeException('Koneksi Fonnte gagal: ' . $curlError);
    }

    $hasil = json_decode($response, true);

    if ($httpCode < 200 || $httpCode >= 300) {
        throw new RuntimeException('HTTP ' . $httpCode . ': ' . $response);
    }

    if (!is_array($hasil) || empty($hasil['status'])) {
        throw new RuntimeException('Fonnte menolak pengiriman: ' . $response);
    }

    // Catat permintaan yang diterima API
    $status = 'terkirim';
    $error = null;
    $waktu = date('Y-m-d H:i:s');

    $stmtUpdate = $conn->prepare("
        UPDATE log_uji_whatsapp
        SET status = ?, pesan_error = ?, waktu_kirim = ?
        WHERE id = ?
    ");

    $stmtUpdate->bind_param('sssi', $status, $error, $waktu, $idLog);
    $stmtUpdate->execute();
    $stmtUpdate->close();

    header('Location: riwayat_whatsapp.php?uji=berhasil');
    exit;

} catch (Throwable $e) {

    $status = 'gagal';
    $error = $e->getMessage();
    $waktu = null;

    $stmtUpdate = $conn->prepare("
        UPDATE log_uji_whatsapp
        SET status = ?, pesan_error = ?, waktu_kirim = ?
        WHERE id = ?
    ");

    $stmtUpdate->bind_param('sssi', $status, $error, $waktu, $idLog);
    $stmtUpdate->execute();
    $stmtUpdate->close();

    header('Location: riwayat_whatsapp.php?uji=gagal');
    exit;
}
