
<?php

include '../../config/auth.php';
include '../../config/database.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: tambah.php');
    exit;
}

// Ambil data dari form Tambah User
$role     = trim($_POST['role'] ?? '');
$username = trim($_POST['username'] ?? '');
$email    = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';
$id_ortu  = (int) ($_POST['id_ortu'] ?? 0);

// Redirect berdasarkan status
function kembali($status)
{
    header('Location: tambah.php?status=' . urlencode($status));
    exit;
}

// Validasi input wajib
if (
    $username === '' ||
    $email === '' ||
    $password === '' ||
    !in_array($role, ['admin', 'guru', 'orang_tua'], true)
) {
    kembali('gagal');
}

// Validasi email
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    kembali('gagal');
}

// Validasi password
if (strlen($password) < 6) {
    kembali('gagal');
}

// Validasi pilihan orang tua
if ($role === 'orang_tua' && $id_ortu <= 0) {
    kembali('ortu_tidak_valid');
}

$transaksi = false;

try {

    mysqli_begin_transaction($conn);
    $transaksi = true;

    // 1. Periksa username
    $st = mysqli_prepare($conn, "
        SELECT id_user
        FROM users
        WHERE username = ?
        LIMIT 1
    ");

    mysqli_stmt_bind_param($st, 's', $username);
    mysqli_stmt_execute($st);

    $cekUsername = mysqli_fetch_assoc(
        mysqli_stmt_get_result($st)
    );

    mysqli_stmt_close($st);

    if ($cekUsername) {
        throw new Exception('duplikat');
    }

    // 2. Periksa email
    $st = mysqli_prepare($conn, "
        SELECT id_user
        FROM users
        WHERE email = ?
        LIMIT 1
    ");

    mysqli_stmt_bind_param($st, 's', $email);
    mysqli_stmt_execute($st);

    $cekEmail = mysqli_fetch_assoc(
        mysqli_stmt_get_result($st)
    );

    mysqli_stmt_close($st);

    if ($cekEmail) {
        throw new Exception('duplikat');
    }

    // 3. Jika role orang tua, pastikan profil belum memiliki akun
    if ($role === 'orang_tua') {

        $st = mysqli_prepare($conn, "
            SELECT id_ortu
            FROM orang_tua
            WHERE id_ortu = ?
              AND (id_user IS NULL OR id_user = 0)
            FOR UPDATE
        ");

        mysqli_stmt_bind_param($st, 'i', $id_ortu);
        mysqli_stmt_execute($st);

        $cekOrtu = mysqli_fetch_assoc(
            mysqli_stmt_get_result($st)
        );

        mysqli_stmt_close($st);

        if (!$cekOrtu) {
            throw new Exception('ortu_tidak_valid');
        }
    }

    // 4. Buat password hash
    $hash = password_hash($password, PASSWORD_DEFAULT);

    // 5. Simpan akun ke tabel users
    $st = mysqli_prepare($conn, "
        INSERT INTO users
            (username, email, password, role)
        VALUES (?, ?, ?, ?)
    ");

    mysqli_stmt_bind_param(
        $st,
        'ssss',
        $username,
        $email,
        $hash,
        $role
    );

    mysqli_stmt_execute($st);

    $id_user = mysqli_insert_id($conn);

    mysqli_stmt_close($st);

    // 6. Hubungkan akun dengan profil orang tua
    if ($role === 'orang_tua') {

        $st = mysqli_prepare($conn, "
            UPDATE orang_tua
            SET id_user = ?
            WHERE id_ortu = ?
              AND (id_user IS NULL OR id_user = 0)
        ");

        mysqli_stmt_bind_param(
            $st,
            'ii',
            $id_user,
            $id_ortu
        );

        mysqli_stmt_execute($st);

        if (mysqli_stmt_affected_rows($st) !== 1) {
            throw new Exception('ortu_tidak_valid');
        }

        mysqli_stmt_close($st);
    }

    // 7. Simpan transaksi
    mysqli_commit($conn);
    $transaksi = false;

    header('Location: index.php?status=tambah_berhasil');
    exit;

} catch (Throwable $ex) {

    if ($transaksi) {
        mysqli_rollback($conn);
    }

    error_log('Gagal menambahkan user: ' . $ex->getMessage());

    $kode = $ex->getMessage();

    if (in_array($kode, ['duplikat', 'ortu_tidak_valid'], true)) {
        kembali($kode);
    }

    if ($ex instanceof mysqli_sql_exception && $ex->getCode() == 1062) {
        kembali('duplikat');
    }

    kembali('gagal');
}
