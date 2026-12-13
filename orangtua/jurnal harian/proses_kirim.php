<?php

include '../../config/auth.php';
include '../../config/database.php';

// Pastikan waktu kirim tercatat dalam WIB
date_default_timezone_set('Asia/Jakarta');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// Pastikan orang tua sudah login
if (!isset($_SESSION['id_user'])) {
    header('Location: ../../login.php');
    exit;
}

$id_user = (int) $_SESSION['id_user'];
$id_jurnal = (int) ($_GET['id_jurnal'] ?? 0);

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

    mysqli_stmt_bind_param(
        $stmtCek,
        "ii",
        $id_jurnal,
        $id_ortu
    );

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

    // Cegah pengiriman ulang jurnal
    if ($jurnal['status'] === 'terkirim') {
        echo "<script>
            alert('Jurnal ini sudah pernah dikirim!');
            window.location='index.php?id_siswa=" .
            (int) $jurnal['id_siswa'] . "';
        </script>";
        exit;
    }

    // Ubah status draft menjadi terkirim dan catat waktu kirim
    $waktu_kirim = date('Y-m-d H:i:s');

    $stmtKirim = mysqli_prepare($conn, "
        UPDATE jurnal_harian
        SET status = 'terkirim',
            waktu_kirim = ?
        WHERE id_jurnal = ?
          AND (status IS NULL OR status <> 'terkirim')
    ");

    mysqli_stmt_bind_param(
        $stmtKirim,
        "si",
        $waktu_kirim,
        $id_jurnal
    );

    mysqli_stmt_execute($stmtKirim);

    if (mysqli_stmt_affected_rows($stmtKirim) > 0) {

        echo "<script>
            alert('Jurnal berhasil dikirim kepada guru!');
            window.location='index.php?id_siswa=" .
            (int) $jurnal['id_siswa'] . "';
        </script>";

    } else {

        echo "<script>
            alert('Jurnal gagal dikirim atau statusnya sudah berubah.');
            window.location='index.php?id_siswa=" .
            (int) $jurnal['id_siswa'] . "';
        </script>";
    }

    exit;

} catch (mysqli_sql_exception $ex) {

    error_log('Gagal mengirim jurnal: ' . $ex->getMessage());

    echo "<script>
        alert('Terjadi kesalahan saat mengirim jurnal.');
        window.location='index.php';
    </script>";

    exit;
}