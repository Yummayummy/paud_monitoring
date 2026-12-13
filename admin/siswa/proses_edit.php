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

$id_siswa = filter_input(INPUT_POST, 'id_siswa', FILTER_VALIDATE_INT);

if (!$id_siswa || $id_siswa <= 0) {
    header('Location: index.php?msg=gagal');
    exit;
}

/* =========================
   VALIDASI CSRF
========================= */

$token = $_POST['csrf_token'] ?? '';

if (
    empty($_SESSION['csrf_siswa']) ||
    !hash_equals($_SESSION['csrf_siswa'], $token)
) {
    header('Location: edit.php?id=' . $id_siswa . '&error=csrf');
    exit;
}

/* =========================
   AMBIL INPUT
========================= */

$nama_siswa    = trim($_POST['nama_siswa'] ?? '');
$nis           = trim($_POST['nis'] ?? '');
$tempat_lahir  = trim($_POST['tempat_lahir'] ?? '');
$tanggal_lahir = trim($_POST['tanggal_lahir'] ?? '');
$jenis_kelamin = trim($_POST['jenis_kelamin'] ?? '');

function gagalEdit($id, $kode)
{
    header('Location: edit.php?id=' . (int)$id . '&error=' . urlencode($kode));
    exit;
}

/* =========================
   VALIDASI INPUT
========================= */

if (
    $nama_siswa === '' ||
    $nis === '' ||
    !in_array($jenis_kelamin, ['Laki-laki', 'Perempuan'], true)
) {
    gagalEdit($id_siswa, 'kosong');
}

if (strlen($nama_siswa) > 100 || strlen($nis) > 20) {
    gagalEdit($id_siswa, 'gagal');
}

/* =========================
   VALIDASI TANGGAL LAHIR
========================= */

if ($tanggal_lahir === '') {

    $tanggal_lahir = null;

} else {

    $tanggal = DateTime::createFromFormat('!Y-m-d', $tanggal_lahir);

    if (
        !$tanggal ||
        $tanggal->format('Y-m-d') !== $tanggal_lahir
    ) {
        gagalEdit($id_siswa, 'gagal');
    }
}

/* =========================
   SIMPAN PERUBAHAN
========================= */

try {

    // Pastikan siswa masih tersedia
    $cekSiswa = mysqli_prepare(
        $conn,
        "SELECT id_siswa FROM siswa WHERE id_siswa = ? LIMIT 1"
    );

    mysqli_stmt_bind_param($cekSiswa, 'i', $id_siswa);
    mysqli_stmt_execute($cekSiswa);

    $siswaAda = mysqli_stmt_get_result($cekSiswa)->num_rows > 0;

    mysqli_stmt_close($cekSiswa);

    if (!$siswaAda) {
        header('Location: index.php?msg=tidak_ditemukan');
        exit;
    }

    // Periksa NIS duplikat
    $cek = mysqli_prepare(
        $conn,
        "SELECT id_siswa
         FROM siswa
         WHERE nis = ?
         AND id_siswa <> ?
         LIMIT 1"
    );

    mysqli_stmt_bind_param($cek, 'si', $nis, $id_siswa);
    mysqli_stmt_execute($cek);

    $nisDipakai = mysqli_stmt_get_result($cek)->num_rows > 0;

    mysqli_stmt_close($cek);

    if ($nisDipakai) {
        gagalEdit($id_siswa, 'nis');
    }

    // Update hanya kolom yang benar-benar tersedia
    $upd = mysqli_prepare($conn, "
        UPDATE siswa
        SET
            nama_siswa = ?,
            nis = ?,
            tempat_lahir = ?,
            tanggal_lahir = ?,
            jenis_kelamin = ?
        WHERE id_siswa = ?
    ");

    mysqli_stmt_bind_param(
        $upd,
        'sssssi',
        $nama_siswa,
        $nis,
        $tempat_lahir,
        $tanggal_lahir,
        $jenis_kelamin,
        $id_siswa
    );

    mysqli_stmt_execute($upd);
    mysqli_stmt_close($upd);

    header('Location: index.php?msg=diubah');
    exit;

} catch (mysqli_sql_exception $e) {

    error_log('Gagal mengubah siswa: ' . $e->getMessage());

    gagalEdit($id_siswa, 'gagal');
}
