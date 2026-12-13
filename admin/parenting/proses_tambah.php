<?php

include '../../config/auth.php';
include '../../config/database.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: tambah.php');
    exit;
}

// Validasi CSRF
if (
    empty($_SESSION['csrf_parenting']) ||
    !hash_equals($_SESSION['csrf_parenting'], $_POST['csrf_token'] ?? '')
) {
    $_SESSION['flash'] = [
        'type' => 'danger',
        'msg'  => 'Sesi formulir tidak valid. Silakan muat ulang halaman.'
    ];

    header('Location: tambah.php');
    exit;
}

// Ambil data
$judul        = trim($_POST['judul'] ?? '');
$deskripsi    = trim($_POST['deskripsi'] ?? '');
$nama_penulis = trim($_POST['nama_penulis'] ?? '');
$kategori     = trim($_POST['kategori'] ?? '');
$sumber_link  = trim($_POST['sumber_link'] ?? '');
$tanggal_post = trim($_POST['tanggal_post'] ?? '');
$status       = $_POST['status'] ?? 'draft';

$foto = '';
$fileTujuan = null;

// Validasi input
if ($judul === '' || $deskripsi === '' || $nama_penulis === '' || $tanggal_post === '') {
    $_SESSION['flash'] = [
        'type' => 'danger',
        'msg'  => 'Judul, isi, nama penulis, dan tanggal posting wajib diisi.'
    ];

    header('Location: tambah.php');
    exit;
}

if (!in_array($status, ['draft', 'published', 'archived'], true)) {
    $_SESSION['flash'] = [
        'type' => 'danger',
        'msg'  => 'Status Parenting tidak valid.'
    ];

    header('Location: tambah.php');
    exit;
}

if ($sumber_link !== '' && !filter_var($sumber_link, FILTER_VALIDATE_URL)) {
    $_SESSION['flash'] = [
        'type' => 'danger',
        'msg'  => 'Format sumber link tidak valid.'
    ];

    header('Location: tambah.php');
    exit;
}

$tanggal = DateTime::createFromFormat('Y-m-d', $tanggal_post);

if (!$tanggal || $tanggal->format('Y-m-d') !== $tanggal_post) {
    $_SESSION['flash'] = [
        'type' => 'danger',
        'msg'  => 'Tanggal posting tidak valid.'
    ];

    header('Location: tambah.php');
    exit;
}

// Proses upload gambar jika ada
if (isset($_FILES['foto']) && $_FILES['foto']['error'] !== UPLOAD_ERR_NO_FILE) {

    if ($_FILES['foto']['error'] !== UPLOAD_ERR_OK) {
        $_SESSION['flash'] = [
            'type' => 'danger',
            'msg'  => 'Upload gambar gagal.'
        ];

        header('Location: tambah.php');
        exit;
    }

    if ($_FILES['foto']['size'] > 2 * 1024 * 1024) {
        $_SESSION['flash'] = [
            'type' => 'danger',
            'msg'  => 'Ukuran gambar maksimal 2 MB.'
        ];

        header('Location: tambah.php');
        exit;
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($_FILES['foto']['tmp_name']);

    $formatDiizinkan = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp'
    ];

    if (!isset($formatDiizinkan[$mime])) {
        $_SESSION['flash'] = [
            'type' => 'danger',
            'msg'  => 'Format gambar harus JPG, PNG, atau WEBP.'
        ];

        header('Location: tambah.php');
        exit;
    }

    $folder = '../../uploads/parenting/';

    if (!is_dir($folder) && !mkdir($folder, 0755, true)) {
        $_SESSION['flash'] = [
            'type' => 'danger',
            'msg'  => 'Folder upload gambar tidak dapat dibuat.'
        ];

        header('Location: tambah.php');
        exit;
    }

    $foto = bin2hex(random_bytes(16)) . '.' . $formatDiizinkan[$mime];
    $fileTujuan = $folder . $foto;

    if (!move_uploaded_file($_FILES['foto']['tmp_name'], $fileTujuan)) {
        $_SESSION['flash'] = [
            'type' => 'danger',
            'msg'  => 'Gagal menyimpan gambar.'
        ];

        header('Location: tambah.php');
        exit;
    }
}

// Simpan ke database
try {
    $stmt = mysqli_prepare($conn, "
        INSERT INTO parenting
        (
            judul,
            deskripsi,
            nama_penulis,
            kategori,
            sumber_link,
            tanggal_post,
            foto,
            status
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");

    mysqli_stmt_bind_param(
        $stmt,
        'ssssssss',
        $judul,
        $deskripsi,
        $nama_penulis,
        $kategori,
        $sumber_link,
        $tanggal_post,
        $foto,
        $status
    );

    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    $_SESSION['flash'] = [
        'type' => 'success',
        'msg'  => 'Data Parenting berhasil ditambahkan.'
    ];

    header('Location: index.php');
    exit;

} catch (Throwable $e) {

    // Hapus file jika database gagal menyimpan
    if ($fileTujuan && is_file($fileTujuan)) {
        unlink($fileTujuan);
    }

    $_SESSION['flash'] = [
        'type' => 'danger',
        'msg'  => 'Gagal menyimpan Data Parenting.'
    ];

    header('Location: tambah.php');
    exit;
}
