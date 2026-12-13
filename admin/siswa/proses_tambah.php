<?php

include '../../config/auth.php';
include '../../config/database.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// Ubah ke true jika ingin melihat alasan gagal di layar
$DEBUG = false;

const TAHUN_MIN = 2014;
const TAHUN_MAX = 2100;

function berhenti($kode, $alasan = '')
{
    global $DEBUG;

    if ($DEBUG && $alasan !== '') {
        die('<pre style="padding:20px;font-size:16px;">'
            . "KODE   : " . htmlspecialchars($kode) . "\n"
            . "ALASAN : " . htmlspecialchars($alasan) . '</pre>');
    }

    // Kirim alasan gagal ke pop up di tambah.php
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $_SESSION['detail_error'] = $alasan;

    header('Location: tambah.php?error=' . $kode);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: tambah.php');
    exit;
}

// Ambil input
$nama_siswa    = trim($_POST['nama_siswa'] ?? '');
$nis           = trim($_POST['nis'] ?? '');
$tempat_lahir  = trim($_POST['tempat_lahir'] ?? '');
$tanggal_lahir = trim($_POST['tanggal_lahir'] ?? '');
$jenis_kelamin = trim($_POST['jenis_kelamin'] ?? '');
$status_siswa  = trim($_POST['status_siswa'] ?? '');
$tahun_masuk   = filter_input(INPUT_POST, 'tahun_masuk', FILTER_VALIDATE_INT);
$tahun_lulus   = filter_input(INPUT_POST, 'tahun_lulus', FILTER_VALIDATE_INT);
$id_ortu       = filter_input(INPUT_POST, 'id_ortu', FILTER_VALIDATE_INT);
$id_ortu       = ($id_ortu && $id_ortu > 0) ? $id_ortu : null;

// Validasi wajib isi
if (
    $nama_siswa === '' ||
    $nis === '' ||
    !in_array($jenis_kelamin, ['Laki-laki', 'Perempuan'], true) ||
    !in_array($status_siswa, ['Aktif', 'Lulus'], true)
) {
    berhenti('kosong', 'Nama, NIS, jenis kelamin, atau status tidak valid');
}

// Tahun masuk wajib dan harus dalam rentang
if (!$tahun_masuk || $tahun_masuk < TAHUN_MIN || $tahun_masuk > TAHUN_MAX) {
    berhenti('rentang', 'Tahun masuk kosong atau di luar rentang');
}

// Tahun lulus: hanya untuk status Lulus
if ($status_siswa === 'Lulus') {
    if (!$tahun_lulus || $tahun_lulus < TAHUN_MIN || $tahun_lulus > TAHUN_MAX) {
        berhenti('rentang', 'Tahun lulus kosong atau di luar rentang');
    }
    if ($tahun_lulus < $tahun_masuk) {
        berhenti('tahun', 'Tahun lulus lebih kecil dari tahun masuk');
    }
} else {
    $tahun_lulus = null;
}

// Tanggal lahir kosong -> NULL
if ($tanggal_lahir === '') {
    $tanggal_lahir = null;
} else {
    $d = DateTime::createFromFormat('Y-m-d', $tanggal_lahir);
    if (!$d || $d->format('Y-m-d') !== $tanggal_lahir) {
        berhenti('gagal', 'Format tanggal lahir tidak valid');
    }
}

try {

    // Cek NIS duplikat
    $cek = mysqli_prepare($conn, "SELECT id_siswa FROM siswa WHERE nis = ? LIMIT 1");
    mysqli_stmt_bind_param($cek, 's', $nis);
    mysqli_stmt_execute($cek);
    mysqli_stmt_store_result($cek);
    $nisDipakai = mysqli_stmt_num_rows($cek) > 0;
    mysqli_stmt_close($cek);

    if ($nisDipakai) {
        berhenti('nis', 'NIS sudah ada di tabel siswa');
    }

    // Pastikan orang tua yang dipilih memang ada
    if ($id_ortu !== null) {
        $cekOrtu = mysqli_prepare($conn, "SELECT 1 FROM orang_tua WHERE id_ortu = ? LIMIT 1");
        mysqli_stmt_bind_param($cekOrtu, 'i', $id_ortu);
        mysqli_stmt_execute($cekOrtu);
        mysqli_stmt_store_result($cekOrtu);
        $ortuAda = mysqli_stmt_num_rows($cekOrtu) > 0;
        mysqli_stmt_close($cekOrtu);

        if (!$ortuAda) {
            berhenti('ortu', 'id_ortu ' . $id_ortu . ' tidak ada di tabel orang_tua');
        }
    }

    // Simpan
    $ins = mysqli_prepare($conn, "
        INSERT INTO siswa
            (nama_siswa, nis, tempat_lahir, tanggal_lahir, jenis_kelamin,
             tahun_masuk, status_siswa, tahun_lulus, id_ortu)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    mysqli_stmt_bind_param(
        $ins,
        'sssssisii',
        $nama_siswa,
        $nis,
        $tempat_lahir,
        $tanggal_lahir,
        $jenis_kelamin,
        $tahun_masuk,
        $status_siswa,
        $tahun_lulus,
        $id_ortu
    );

    mysqli_stmt_execute($ins);
    mysqli_stmt_close($ins);

    header('Location: index.php?msg=ditambah');
    exit;

} catch (mysqli_sql_exception $e) {

    error_log('Gagal menambah siswa: ' . $e->getMessage());

    berhenti('gagal', 'ERROR DATABASE: ' . $e->getMessage());
}