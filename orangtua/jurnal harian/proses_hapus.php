<?php
/**
 * ========================================================================
 * PORTAL ORANG TUA - JURNAL HARIAN (PROSES HAPUS)
 * ========================================================================
 * - Hanya menerima POST (bukan link biasa) + token CSRF
 * - Jurnal harus milik anak dari orang tua yang login
 * - Jurnal yang sudah terkirim tidak dapat dihapus
 */

include '../../config/auth.php';
include '../../config/database.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// Pastikan orang tua sudah login
if (!isset($_SESSION['id_user'])) {
    header('Location: ../../login.php');
    exit;
}

// Hanya boleh lewat form (POST)
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

// Validasi token CSRF
$tokenSesi = $_SESSION['csrf_token'] ?? '';
$tokenForm = $_POST['csrf_token'] ?? '';

if ($tokenSesi === '' || !hash_equals($tokenSesi, $tokenForm)) {
    echo "<script>
        alert('Permintaan tidak valid. Silakan muat ulang halaman lalu coba lagi.');
        window.location='index.php';
    </script>";
    exit;
}

$id_user = (int) $_SESSION['id_user'];
$id_jurnal = (int) ($_POST['id_jurnal'] ?? 0);

if ($id_jurnal <= 0) {
    header('Location: index.php');
    exit;
}

try {

    // Ambil ID orang tua berdasarkan akun login
    $stmtOrtu = mysqli_prepare($conn, "
        SELECT id_ortu
        FROM orang_tua
        WHERE id_user = ?
        LIMIT 1
    ");

    mysqli_stmt_bind_param($stmtOrtu, "i", $id_user);
    mysqli_stmt_execute($stmtOrtu);

    $ortu = mysqli_fetch_assoc(
        mysqli_stmt_get_result($stmtOrtu)
    );

    if (!$ortu) {
        header('Location: ../dashboard.php');
        exit;
    }

    $id_ortu = (int) $ortu['id_ortu'];

    // Pastikan jurnal milik anak dari orang tua yang login
    $stmtCek = mysqli_prepare($conn, "
        SELECT j.id_jurnal, j.id_siswa, j.status
        FROM jurnal_harian j
        INNER JOIN siswa s ON j.id_siswa = s.id_siswa
        WHERE j.id_jurnal = ?
          AND s.id_ortu = ?
        LIMIT 1
    ");

    mysqli_stmt_bind_param($stmtCek, "ii", $id_jurnal, $id_ortu);
    mysqli_stmt_execute($stmtCek);

    $jurnal = mysqli_fetch_assoc(
        mysqli_stmt_get_result($stmtCek)
    );

    if (!$jurnal) {
        echo "<script>
            alert('Jurnal tidak ditemukan atau bukan milik anak Anda!');
            window.location='index.php';
        </script>";
        exit;
    }

    $id_siswa = (int) $jurnal['id_siswa'];

    // Jurnal yang sudah dikirim ke guru tidak boleh dihapus
    if (($jurnal['status'] ?? '') === 'terkirim') {
        echo "<script>
            alert('Jurnal yang sudah dikirim tidak dapat dihapus!');
            window.location='index.php?id_siswa=" . $id_siswa . "';
        </script>";
        exit;
    }

    // Hapus jurnal (hanya yang belum terkirim)
    $stmtHapus = mysqli_prepare($conn, "
        DELETE FROM jurnal_harian
        WHERE id_jurnal = ?
          AND (status IS NULL OR status <> 'terkirim')
    ");

    mysqli_stmt_bind_param($stmtHapus, "i", $id_jurnal);
    mysqli_stmt_execute($stmtHapus);

    if (mysqli_stmt_affected_rows($stmtHapus) > 0) {

        echo "<script>
            alert('Jurnal berhasil dihapus.');
            window.location='index.php?id_siswa=" . $id_siswa . "';
        </script>";

    } else {

        echo "<script>
            alert('Jurnal gagal dihapus atau statusnya sudah berubah.');
            window.location='index.php?id_siswa=" . $id_siswa . "';
        </script>";
    }

    exit;

} catch (mysqli_sql_exception $ex) {

    error_log('Gagal menghapus jurnal: ' . $ex->getMessage());

    echo "<script>
        alert('Terjadi kesalahan saat menghapus jurnal.');
        window.location='index.php';
    </script>";

    exit;
}