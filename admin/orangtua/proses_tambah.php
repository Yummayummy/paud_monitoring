<?php

include '../../config/auth.php';
include '../../config/database.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

// Ambil data orang tua
$nama_ortu     = trim($_POST['nama_ortu'] ?? '');
$jenis_kelamin = trim($_POST['jenis_kelamin'] ?? '');
$nik           = trim($_POST['nik'] ?? '');
$pekerjaan     = trim($_POST['pekerjaan'] ?? '');
$no_hp         = trim($_POST['no_hp'] ?? '');
$alamat        = trim($_POST['alamat'] ?? '');

// Ambil siswa yang dipilih
$anak = array_values(array_unique(array_filter(
    array_map('intval', (array) ($_POST['id_siswa'] ?? [])),
    fn($v) => $v > 0
)));

function kembali($kode)
{
    header('Location: tambah.php?error=' . urlencode($kode));
    exit;
}

// Validasi nama dan NIK
if ($nama_ortu === '' || $nik === '') {
    kembali('kosong');
}

// Validasi jenis kelamin (hanya L atau P)
if (!in_array($jenis_kelamin, ['L', 'P'], true)) {
    kembali('jk');
}

// Validasi NIK harus 16 digit
if (!preg_match('/^[0-9]{16}$/', $nik)) {
    kembali('nik');
}

// Validasi nomor HP
if ($no_hp !== '' && !preg_match('/^[0-9+\-\s]{8,20}$/', $no_hp)) {
    kembali('hp');
}

// Minimal satu siswa dipilih
if (empty($anak)) {
    kembali('anak');
}

$transaksi = false;

try {

    mysqli_begin_transaction($conn);
    $transaksi = true;

    // 1. Periksa NIK duplikat
    $st = mysqli_prepare($conn, "
        SELECT id_ortu
        FROM orang_tua
        WHERE nik = ?
        LIMIT 1
    ");

    mysqli_stmt_bind_param($st, 's', $nik);
    mysqli_stmt_execute($st);

    $ada = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
    mysqli_stmt_close($st);

    if ($ada) {
        throw new Exception('nik_ada');
    }

    // 2. Pastikan semua siswa belum memiliki orang tua
    $cek = mysqli_prepare($conn, "
        SELECT id_siswa
        FROM siswa
        WHERE id_siswa = ?
          AND (id_ortu IS NULL OR id_ortu = 0)
        FOR UPDATE
    ");

    foreach ($anak as $id_siswa) {

        mysqli_stmt_bind_param($cek, 'i', $id_siswa);
        mysqli_stmt_execute($cek);

        $tersedia = mysqli_fetch_assoc(
            mysqli_stmt_get_result($cek)
        );

        if (!$tersedia) {
            throw new Exception('siswa');
        }
    }

    mysqli_stmt_close($cek);

    // 3. Simpan profil orang tua tanpa akun login
    $st = mysqli_prepare($conn, "
        INSERT INTO orang_tua
            (nama_ortu, jenis_kelamin, nik, pekerjaan, alamat, no_hp)
        VALUES (?, ?, ?, ?, ?, ?)
    ");

    mysqli_stmt_bind_param(
        $st,
        'ssssss',
        $nama_ortu,
        $jenis_kelamin,
        $nik,
        $pekerjaan,
        $alamat,
        $no_hp
    );

    mysqli_stmt_execute($st);

    $id_ortu = mysqli_insert_id($conn);
    mysqli_stmt_close($st);

    // 4. Hubungkan siswa dengan orang tua
    $update = mysqli_prepare($conn, "
        UPDATE siswa
        SET id_ortu = ?
        WHERE id_siswa = ?
          AND (id_ortu IS NULL OR id_ortu = 0)
    ");

    foreach ($anak as $id_siswa) {

        mysqli_stmt_bind_param(
            $update,
            'ii',
            $id_ortu,
            $id_siswa
        );

        mysqli_stmt_execute($update);

        if (mysqli_stmt_affected_rows($update) !== 1) {
            throw new Exception('siswa');
        }
    }

    mysqli_stmt_close($update);

    // 5. Simpan transaksi
    mysqli_commit($conn);
    $transaksi = false;

    header('Location: index.php?msg=ditambah');
    exit;

} catch (Throwable $ex) {

    if ($transaksi) {
        mysqli_rollback($conn);
    }

    error_log('Gagal tambah orang tua: ' . $ex->getMessage());

    $kode = $ex->getMessage();

    if (in_array($kode, ['nik_ada', 'siswa'], true)) {
        kembali($kode);
    }

    kembali('gagal');
}