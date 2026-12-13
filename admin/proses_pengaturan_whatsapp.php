
<?php
include '../config/auth.php';
include '../config/database.php';

date_default_timezone_set('Asia/Jakarta');
mysqli_set_charset($conn, 'utf8mb4');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: riwayat_whatsapp.php');
    exit;
}

$jamKirim = trim($_POST['jam_kirim'] ?? '');
$statusAktif = isset($_POST['status_aktif'])
    ? (int)$_POST['status_aktif']
    : -1;

// Validasi jam dan status.
if (
    !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $jamKirim) ||
    !in_array($statusAktif, [0, 1], true)
) {
    header('Location: riwayat_whatsapp.php?gagal=1');
    exit;
}

// Perbarui pengaturan terakhir.
$stmt = $conn->prepare("
    UPDATE pengaturan_whatsapp
    SET jam_kirim = ?, status_aktif = ?
    WHERE id = (
        SELECT id FROM (
            SELECT id
            FROM pengaturan_whatsapp
            ORDER BY id DESC
            LIMIT 1
        ) AS data_terakhir
    )
");

if (!$stmt) {
    header('Location: riwayat_whatsapp.php?gagal=1');
    exit;
}

$jamDatabase = $jamKirim . ':00';

$stmt->bind_param('si', $jamDatabase, $statusAktif);
$berhasil = $stmt->execute();

$stmt->close();

if ($berhasil) {
    header('Location: riwayat_whatsapp.php?sukses=1');
    exit;
}

header('Location: riwayat_whatsapp.php?gagal=1');
exit;
