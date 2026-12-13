<?php

include '../../config/auth.php';
include '../../config/database.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

// Validasi CSRF
if (
    empty($_SESSION['csrf_parenting']) ||
    !hash_equals($_SESSION['csrf_parenting'], $_POST['csrf_token'] ?? '')
) {
    $_SESSION['flash'] = [
        'type' => 'danger',
        'msg'  => 'Sesi tidak valid. Silakan coba lagi.'
    ];

    header('Location: index.php');
    exit;
}

$id = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    $_SESSION['flash'] = [
        'type' => 'danger',
        'msg'  => 'ID artikel tidak valid.'
    ];

    header('Location: index.php');
    exit;
}

try {
    // Ambil nama gambar
    $stmt = mysqli_prepare(
        $conn,
        "SELECT foto FROM parenting WHERE id_parenting = ? LIMIT 1"
    );

    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $data = mysqli_fetch_assoc($result);

    mysqli_stmt_close($stmt);

    if (!$data) {
        $_SESSION['flash'] = [
            'type' => 'warning',
            'msg'  => 'Artikel Parenting tidak ditemukan.'
        ];

        header('Location: index.php');
        exit;
    }

    // Hapus data database
    $stmt = mysqli_prepare(
        $conn,
        "DELETE FROM parenting WHERE id_parenting = ?"
    );

    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);

    $terhapus = mysqli_stmt_affected_rows($stmt);

    mysqli_stmt_close($stmt);

    if ($terhapus > 0) {

        // Hapus file gambar setelah data berhasil dihapus
        if (!empty($data['foto'])) {
            $pathFoto = '../../uploads/parenting/' . basename($data['foto']);

            if (is_file($pathFoto)) {
                unlink($pathFoto);
            }
        }

        $_SESSION['flash'] = [
            'type' => 'success',
            'msg'  => 'Artikel Parenting berhasil dihapus.'
        ];

    } else {
        $_SESSION['flash'] = [
            'type' => 'warning',
            'msg'  => 'Artikel Parenting tidak berhasil dihapus.'
        ];
    }

} catch (Throwable $e) {
    $_SESSION['flash'] = [
        'type' => 'danger',
        'msg'  => 'Terjadi kesalahan saat menghapus artikel Parenting.'
    ];
}

// Perbarui token
$_SESSION['csrf_parenting'] = bin2hex(random_bytes(32));

header('Location: index.php');
exit;
