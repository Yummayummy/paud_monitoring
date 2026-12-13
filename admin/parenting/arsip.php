<?php

include '../../config/auth.php';
include '../../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Hanya menerima POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

// Validasi CSRF
if (
    empty($_SESSION['csrf_arsip']) ||
    !hash_equals($_SESSION['csrf_arsip'], $_POST['csrf_token'] ?? '')
) {
    $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Token tidak valid, silakan coba lagi.'];
    header('Location: index.php');
    exit;
}

$id   = (int) ($_POST['id'] ?? 0);
$aksi = $_POST['aksi'] ?? '';

if ($id <= 0 || !in_array($aksi, ['arsip', 'pulihkan'], true)) {
    $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Permintaan tidak valid.'];
    header('Location: index.php');
    exit;
}

// arsip -> archived, pulihkan -> draft (aman, tidak langsung tayang)
$statusBaru = ($aksi === 'arsip') ? 'archived' : 'draft';

try {
    $stmt = mysqli_prepare($conn, "UPDATE parenting SET status = ? WHERE id_parenting = ?");
    mysqli_stmt_bind_param($stmt, 'si', $statusBaru, $id);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    $_SESSION['flash'] = [
        'type' => 'success',
        'msg'  => ($aksi === 'arsip')
            ? 'Artikel berhasil diarsipkan dan tidak lagi ditampilkan di daftar utama.'
            : 'Artikel berhasil dipulihkan sebagai Draft.',
    ];
} catch (mysqli_sql_exception $e) {
    $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Gagal mengubah status artikel.'];
}

header('Location: index.php');
exit;