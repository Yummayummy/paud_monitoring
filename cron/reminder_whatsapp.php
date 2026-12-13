<?php
/**
 * REMINDER WHATSAPP PAUD MONITORING
 *
 * Jalankan melalui PHP CLI.
 *
 * LIVE:
 * php reminder_whatsapp.php --mode=live
 */

date_default_timezone_set('Asia/Jakarta');

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Akses ditolak. Script hanya boleh dijalankan melalui PHP CLI.\n");
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$config = require __DIR__ . '/../config/fonnte.php';

if (empty($config['token'])) {
    exit("Token Fonnte belum dikonfigurasi.\n");
}

$endpoint = $config['endpoint'] ?? 'https://api.fonnte.com/send';

/**
 * Normalisasi nomor WhatsApp Indonesia.
 */
function normalisasiNomor($nomor)
{
    $nomor = preg_replace('/\D+/', '', $nomor);

    if (str_starts_with($nomor, '0')) {
        $nomor = '62' . substr($nomor, 1);
    } elseif (str_starts_with($nomor, '8')) {
        $nomor = '62' . $nomor;
    }

    return $nomor;
}

/**
 * Mengirim pesan melalui Fonnte.
 *
 * Hasil:
 * - terkirim : API mengonfirmasi sukses.
 * - gagal    : API memberikan penolakan yang jelas.
 * - pending  : hasil pengiriman tidak dapat dipastikan.
 */
function kirimWhatsApp($target, $pesan, $token, $endpoint)
{
    if (!function_exists('curl_init')) {
        return [
            'status' => 'gagal',
            'error' => 'Ekstensi PHP cURL belum aktif.'
        ];
    }

    $curl = curl_init();

    if ($curl === false) {
        return [
            'status' => 'gagal',
            'error' => 'Gagal menginisialisasi PHP cURL.'
        ];
    }

    curl_setopt_array($curl, [
        CURLOPT_URL => $endpoint,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => [
            'target' => $target,
            'message' => $pesan
        ],
        CURLOPT_HTTPHEADER => [
            'Authorization: ' . $token
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT => 30
    ]);

    $response = curl_exec($curl);
    $curlError = curl_error($curl);
    $curlErrno = curl_errno($curl);
    $httpCode = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);

    curl_close($curl);

    // Request tidak mendapatkan respons.
    // Pesan mungkin sudah diproses oleh server.
    if ($response === false) {
        return [
            'status' => 'pending',
            'error' => 'Hasil pengiriman belum dapat dikonfirmasi. ' .
                       'cURL error ' . $curlErrno . ': ' . $curlError
        ];
    }

    $hasil = json_decode($response, true);

    // Penolakan HTTP 4xx.
    if ($httpCode >= 400 && $httpCode < 500) {
        return [
            'status' => 'gagal',
            'error' => 'HTTP ' . $httpCode . ': ' . $response
        ];
    }

    // HTTP 5xx atau respons server tidak normal.
    // Jangan menganggap pesan pasti gagal.
    if ($httpCode < 200 || $httpCode >= 300) {
        return [
            'status' => 'pending',
            'error' => 'Hasil pengiriman belum dapat dikonfirmasi. ' .
                       'HTTP ' . $httpCode . ': ' . $response
        ];
    }

    // Respons bukan JSON yang dapat dibaca.
    if (!is_array($hasil) || !array_key_exists('status', $hasil)) {
        return [
            'status' => 'pending',
            'error' => 'Respons Fonnte tidak dapat dikonfirmasi: ' .
                       substr($response, 0, 1000)
        ];
    }

    // Fonnte memberikan penolakan secara eksplisit.
    if (empty($hasil['status'])) {
        return [
            'status' => 'gagal',
            'error' => 'Fonnte menolak pengiriman: ' .
                       substr($response, 0, 1000)
        ];
    }

    // API mengonfirmasi permintaan diterima.
    return [
        'status' => 'terkirim',
        'error' => null
    ];
}

// ==========================================================
// ARGUMEN CLI
// ==========================================================

$options = getopt('', ['mode:']);
$mode = $options['mode'] ?? '';

if ($mode !== 'live') {
    exit(
        "Mode tidak valid.\n" .
        "Gunakan: php reminder_whatsapp.php --mode=live\n"
    );
}

// ==========================================================
// KONEKSI DATABASE
// ==========================================================

require __DIR__ . '/../config/database.php';

mysqli_set_charset($conn, 'utf8mb4');

// ==========================================================
// PENGATURAN WHATSAPP
// ==========================================================

$resultPengaturan = $conn->query("
    SELECT jam_kirim, status_aktif, tanggal_terakhir_dijalankan
    FROM pengaturan_whatsapp
    ORDER BY id DESC
    LIMIT 1
");

$pengaturan = $resultPengaturan->fetch_assoc();

if (!$pengaturan) {
    exit("Pengaturan WhatsApp belum tersedia.\n");
}

if ((int) $pengaturan['status_aktif'] !== 1) {
    exit("Pengingat WhatsApp sedang nonaktif.\n");
}

$tanggal = date('Y-m-d');
$jamSekarang = date('H:i:s');
$jamKirim = $pengaturan['jam_kirim'];

// ==========================================================
// PENGAMAN TANGGAL
// ==========================================================

if ($pengaturan['tanggal_terakhir_dijalankan'] === $tanggal) {
    exit("Pengingat hari ini sudah dijalankan.\n");
}

if ($jamSekarang < $jamKirim) {
    exit("Belum waktunya mengirim. Jadwal: {$jamKirim}\n");
}

// ==========================================================
// MYSQL ADVISORY LOCK
// ==========================================================

$lockResult = $conn->query("
    SELECT GET_LOCK('paud_monitoring_reminder_live', 0) AS terkunci
");

$lockData = $lockResult->fetch_assoc();

if ((int) ($lockData['terkunci'] ?? 0) !== 1) {
    exit("Proses LIVE sedang berjalan. Pengiriman dibatalkan.\n");
}

register_shutdown_function(function () use ($conn) {
    try {
        $conn->query("
            SELECT RELEASE_LOCK('paud_monitoring_reminder_live')
        ");
    } catch (Throwable $e) {
        // Lock dilepas saat koneksi ditutup.
    }
});

// ==========================================================
// AMBIL ANAK YANG JURNALNYA BELUM TERKIRIM
// ==========================================================

$sql = "
    SELECT
        o.id_ortu,
        o.nama_ortu,
        o.no_hp,
        s.nama_siswa
    FROM siswa s
    INNER JOIN orang_tua o
        ON o.id_ortu = s.id_ortu
    WHERE o.no_hp IS NOT NULL
      AND TRIM(o.no_hp) <> ''
      AND NOT EXISTS (
          SELECT 1
          FROM jurnal_harian j
          WHERE j.id_siswa = s.id_siswa
            AND j.tanggal = ?
            AND j.status = 'terkirim'
      )
    ORDER BY o.id_ortu, s.nama_siswa
";

$stmt = $conn->prepare($sql);
$stmt->bind_param('s', $tanggal);
$stmt->execute();

$result = $stmt->get_result();

// ==========================================================
// KELOMPOKKAN ANAK BERDASARKAN ORANG TUA
// ==========================================================

$daftarOrtu = [];

while ($row = $result->fetch_assoc()) {
    $idOrtu = (int) $row['id_ortu'];

    if (!isset($daftarOrtu[$idOrtu])) {
        $daftarOrtu[$idOrtu] = [
            'nama_ortu' => $row['nama_ortu'],
            'no_hp' => $row['no_hp'],
            'anak' => []
        ];
    }

    $daftarOrtu[$idOrtu]['anak'][] = $row['nama_siswa'];
}

$stmt->close();

echo "Tanggal pemeriksaan: {$tanggal}\n";
echo "Jumlah orang tua: " . count($daftarOrtu) . "\n\n";

// ==========================================================
// STATEMENT LOG
// ==========================================================

$stmtInsert = $conn->prepare("
    INSERT IGNORE INTO log_reminder_whatsapp
        (id_ortu, tanggal, status)
    VALUES (?, ?, 'pending')
");

$stmtStatus = $conn->prepare("
    SELECT status
    FROM log_reminder_whatsapp
    WHERE id_ortu = ? AND tanggal = ?
");

$stmtUpdate = $conn->prepare("
    UPDATE log_reminder_whatsapp
    SET status = ?, pesan_error = ?, waktu_kirim = ?
    WHERE id_ortu = ? AND tanggal = ?
");

// ==========================================================
// PROSES PENGIRIMAN
// ==========================================================

foreach ($daftarOrtu as $idOrtu => $data) {

    $nomor = normalisasiNomor($data['no_hp']);

    if (!preg_match('/^62[0-9]{9,13}$/', $nomor)) {
        echo "SKIP ID orang tua {$idOrtu}: nomor tidak valid.\n";
        continue;
    }

    // Buat log jika belum tersedia.
    $stmtInsert->bind_param('is', $idOrtu, $tanggal);
    $stmtInsert->execute();

    $logBaru = ($stmtInsert->affected_rows === 1);

    // Periksa status log.
    $stmtStatus->bind_param('is', $idOrtu, $tanggal);
    $stmtStatus->execute();

    $statusRow = $stmtStatus->get_result()->fetch_assoc();

    if (!$statusRow) {
        echo "GAGAL ID orang tua {$idOrtu}: log tidak ditemukan.\n";
        continue;
    }

    if ($statusRow['status'] === 'terkirim') {
        echo "SKIP {$data['nama_ortu']}: sudah terkirim.\n";
        continue;
    }

    // Jangan kirim ulang status pending atau gagal.
    // Hasil pengiriman sebelumnya perlu diperiksa terlebih dahulu.
    if (!$logBaru) {
    echo "SKIP {$data['nama_ortu']}: status sebelumnya " .
         "{$statusRow['status']}, perlu pemeriksaan.\n";
    continue;
    }

    $namaAnak = implode(', ', $data['anak']);

    $namaOrtu = trim($data['nama_ortu'] ?? '');

    if ($namaOrtu === '') {
        $namaOrtu = 'Bapak/Ibu';
    }

    $pesan =
        "Assalamu'alaikum {$namaOrtu}.\n\n" .
        "Kami mengingatkan bahwa jurnal harian anak berikut " .
        "belum terkirim untuk hari ini:\n\n" .
        "{$namaAnak}\n\n" .
        "Mohon melengkapi dan mengirim jurnal harian melalui " .
        "aplikasi PAUD Monitoring.\n\n" .
        "Terima kasih atas perhatian dan kerja samanya.\n\n" .
        "PAUD Monitoring";

    // Tandai pending sebelum request dikirim.
    $status = 'pending';
    $error = null;
    $waktu = null;

    $stmtUpdate->bind_param(
        'sssis',
        $status,
        $error,
        $waktu,
        $idOrtu,
        $tanggal
    );

    $stmtUpdate->execute();

    try {

        $hasilKirim = kirimWhatsApp(
            $nomor,
            $pesan,
            $config['token'],
            $endpoint
        );

        $status = $hasilKirim['status'];
        $error = $hasilKirim['error'];

        $waktu = ($status === 'terkirim')
            ? date('Y-m-d H:i:s')
            : null;

        $stmtUpdate->bind_param(
            'sssis',
            $status,
            $error,
            $waktu,
            $idOrtu,
            $tanggal
        );

        $stmtUpdate->execute();

        if ($status === 'terkirim') {
            echo "TERKIRIM: {$namaOrtu} - {$namaAnak}\n";
        } elseif ($status === 'pending') {
            echo "PENDING: {$namaOrtu} - {$error}\n";
        } else {
            echo "GAGAL: {$namaOrtu} - {$error}\n";
        }

    } catch (Throwable $e) {

        // Jika terjadi exception yang tidak terduga,
        // jangan mengasumsikan pesan pasti gagal.
        $status = 'pending';
        $error = 'Hasil pengiriman belum dapat dikonfirmasi: ' .
                 $e->getMessage();
        $waktu = null;

        $stmtUpdate->bind_param(
            'sssis',
            $status,
            $error,
            $waktu,
            $idOrtu,
            $tanggal
        );

        $stmtUpdate->execute();

        echo "PENDING: {$namaOrtu} - {$error}\n";
    }
}

// ==========================================================
// TUTUP STATEMENT
// ==========================================================

$stmtInsert->close();
$stmtStatus->close();
$stmtUpdate->close();

// ==========================================================
// CATAT PROSES HARI INI SUDAH DIJALANKAN
// ==========================================================

$stmtTanggal = $conn->prepare("
    UPDATE pengaturan_whatsapp
    SET tanggal_terakhir_dijalankan = ?
    WHERE id = (
        SELECT id FROM (
            SELECT id
            FROM pengaturan_whatsapp
            ORDER BY id DESC
            LIMIT 1
        ) AS data_terakhir
    )
");

$stmtTanggal->bind_param('s', $tanggal);
$stmtTanggal->execute();
$stmtTanggal->close();

echo "\nPemeriksaan reminder selesai.\n";
