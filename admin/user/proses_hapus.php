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

$token = $_POST['csrf_token'] ?? '';

if (
    empty($_SESSION['csrf_user']) ||
    !hash_equals($_SESSION['csrf_user'], $token)
) {
    header('Location: index.php?status=csrf_gagal');
    exit;
}

$idUser = filter_input(INPUT_POST, 'id_user', FILTER_VALIDATE_INT);

if (!$idUser || $idUser <= 0) {
    header('Location: index.php?status=gagal');
    exit;
}

// Lindungi akun yang sedang digunakan
if ((int) ($_SESSION['id_user'] ?? 0) === $idUser) {
    header('Location: index.php?status=akun_sendiri');
    exit;
}

try {
    mysqli_begin_transaction($conn);

    // Pastikan akun tersedia
    $stmt = mysqli_prepare(
        $conn,
        "SELECT id_user FROM users WHERE id_user = ? FOR UPDATE"
    );
    mysqli_stmt_bind_param($stmt, "i", $idUser);
    mysqli_stmt_execute($stmt);

    $user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if (!$user) {
        mysqli_rollback($conn);
        header('Location: index.php?status=tidak_ditemukan');
        exit;
    }

    // Cek apakah profil orang tua masih memiliki siswa
    $stmt = mysqli_prepare($conn, "
        SELECT COUNT(*) AS total
        FROM siswa s
        INNER JOIN orang_tua o ON o.id_ortu = s.id_ortu
        WHERE o.id_user = ?
    ");
    mysqli_stmt_bind_param($stmt, "i", $idUser);
    mysqli_stmt_execute($stmt);

    $jumlahSiswa = (int) mysqli_fetch_assoc(
        mysqli_stmt_get_result($stmt)
    )['total'];

    if ($jumlahSiswa > 0) {
        mysqli_rollback($conn);
        header('Location: index.php?status=masih_memiliki_siswa');
        exit;
    }

    // Cek apakah profil guru masih memiliki kegiatan pembelajaran
    $stmt = mysqli_prepare($conn, "
        SELECT COUNT(*) AS total
        FROM kegiatan_pembelajaran k
        INNER JOIN guru g ON g.id_guru = k.id_guru
        WHERE g.id_user = ?
    ");
    mysqli_stmt_bind_param($stmt, "i", $idUser);
    mysqli_stmt_execute($stmt);

    $jumlahKegiatan = (int) mysqli_fetch_assoc(
        mysqli_stmt_get_result($stmt)
    )['total'];

    if ($jumlahKegiatan > 0) {
        mysqli_rollback($conn);
        header('Location: index.php?status=masih_memiliki_kegiatan');
        exit;
    }

    // Hapus profil terlebih dahulu
    foreach (['admin', 'guru', 'orang_tua'] as $tabel) {
        $stmt = mysqli_prepare(
            $conn,
            "DELETE FROM `$tabel` WHERE id_user = ?"
        );

        mysqli_stmt_bind_param($stmt, "i", $idUser);
        mysqli_stmt_execute($stmt);
    }

    // Hapus akun login
    $stmt = mysqli_prepare(
        $conn,
        "DELETE FROM users WHERE id_user = ?"
    );

    mysqli_stmt_bind_param($stmt, "i", $idUser);
    mysqli_stmt_execute($stmt);

    mysqli_commit($conn);

    $_SESSION['csrf_user'] = bin2hex(random_bytes(32));

    header('Location: index.php?status=hapus_berhasil');
    exit;

} catch (Throwable $e) {

    mysqli_rollback($conn);

    error_log('Gagal menghapus user: ' . $e->getMessage());

    header('Location: index.php?status=hapus_gagal');
    exit;
}
