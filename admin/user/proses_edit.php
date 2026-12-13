<?php

include '../../config/auth.php';
include '../../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

if (!hash_equals($_SESSION['csrf_user'] ?? '', $_POST['csrf_token'] ?? '')) {
    header('Location: index.php?status=csrf_gagal');
    exit;
}

$id       = (int) ($_POST['id_user'] ?? 0);
$nama     = trim($_POST['nama'] ?? '');
$username = trim($_POST['username'] ?? '');
$email    = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';

$back = "edit.php?id=$id";

if ($nama === '' || $username === '' || $email === '') {
    header("Location: $back&error=kosong");
    exit;
}

// Ambil role dari database (bukan dari form)
$st = mysqli_prepare($conn, "SELECT role FROM users WHERE id_user = ?");
mysqli_stmt_bind_param($st, 'i', $id);
mysqli_stmt_execute($st);
$user = mysqli_fetch_assoc(mysqli_stmt_get_result($st));

if (!$user) {
    header('Location: index.php?status=tidak_ditemukan');
    exit;
}

// Tabel profil & kolom nama sesuai role
$profil = [
    'admin'     => ['admin', 'nama_admin'],
    'guru'      => ['guru', 'nama_guru'],
    'orang_tua' => ['orang_tua', 'nama_ortu'],
][$user['role']] ?? null;

// Cek username/email sudah dipakai akun lain
$st = mysqli_prepare($conn, "
    SELECT id_user FROM users
    WHERE (username = ? OR email = ?) AND id_user <> ?
    LIMIT 1
");
mysqli_stmt_bind_param($st, 'ssi', $username, $email, $id);
mysqli_stmt_execute($st);
if (mysqli_fetch_assoc(mysqli_stmt_get_result($st))) {
    header("Location: $back&error=duplikat");
    exit;
}

mysqli_begin_transaction($conn);

try {
    if ($password !== '') {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $st = mysqli_prepare($conn, "
            UPDATE users SET username = ?, email = ?, password = ?
            WHERE id_user = ?
        ");
        mysqli_stmt_bind_param($st, 'sssi', $username, $email, $hash, $id);
    } else {
        $st = mysqli_prepare($conn, "
            UPDATE users SET username = ?, email = ?
            WHERE id_user = ?
        ");
        mysqli_stmt_bind_param($st, 'ssi', $username, $email, $id);
    }
    mysqli_stmt_execute($st);

    if ($profil) {
        [$tabel, $kolom] = $profil;
        // Cek apakah baris profil sudah ada
        $cek = mysqli_prepare($conn, "SELECT 1 FROM `$tabel` WHERE id_user = ? LIMIT 1");
        mysqli_stmt_bind_param($cek, 'i', $id);
        mysqli_stmt_execute($cek);
        $ada = mysqli_fetch_row(mysqli_stmt_get_result($cek));

        if ($ada) {
            $st = mysqli_prepare($conn, "UPDATE `$tabel` SET `$kolom` = ? WHERE id_user = ?");
            mysqli_stmt_bind_param($st, 'si', $nama, $id);
        } else {
            $st = mysqli_prepare($conn, "INSERT INTO `$tabel` (id_user, `$kolom`) VALUES (?, ?)");
            mysqli_stmt_bind_param($st, 'is', $id, $nama);
        }
        mysqli_stmt_execute($st);
    }

    mysqli_commit($conn);
} catch (Throwable $ex) {
    mysqli_rollback($conn);
    header("Location: $back&error=gagal");
    exit;
}

header('Location: index.php?status=edit_berhasil');
exit;