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
    empty($_SESSION['csrf_hapus']) ||
    !hash_equals($_SESSION['csrf_hapus'], $_POST['csrf_token'] ?? '')
) {
    $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Token tidak valid, silakan coba lagi.'];
    header('Location: index.php');
    exit;
}

$id = (int) ($_POST['id'] ?? 0);

if ($id <= 0) {
    $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'ID orangtua tidak valid.'];
    header('Location: index.php');
    exit;
}

try {
    $stmt = mysqli_prepare($conn, "DELETE FROM orang_tua WHERE id_ortu = ?");
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $terhapus = mysqli_stmt_affected_rows($stmt);
    mysqli_stmt_close($stmt);

    if ($terhapus > 0) {
        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Data orangtua berhasil dihapus.'];
    } else {
        $_SESSION['flash'] = ['type' => 'warning', 'msg' => 'Data orangtua tidak ditemukan.'];
    }
} catch (mysqli_sql_exception $e) {
    // Biasanya karena data masih dipakai tabel lain (foreign key), misalnya data siswa
    $_SESSION['flash'] = [
        'type' => 'danger',
        'msg'  => 'Data orangtua tidak dapat dihapus karena masih terhubung dengan data lain.',
    ];
}

// Ganti token setelah dipakai
$_SESSION['csrf_hapus'] = bin2hex(random_bytes(32));

header('Location: index.php');
exit;