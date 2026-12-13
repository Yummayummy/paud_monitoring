<?php

include '../../config/auth.php';
include '../../config/database.php';

if (
    $_SERVER['REQUEST_METHOD'] !== 'POST' ||
    !hash_equals(
        $_SESSION['csrf_laporan_bulanan'] ?? '',
        (string) ($_POST['csrf_token'] ?? '')
    )
) {
    header('Location: index.php');
    exit;
}

// Buat mysqli melempar exception agar transaksi bisa dibatalkan
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$daftarBulan = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
];

$idSiswa     = (int) ($_POST['id_siswa'] ?? 0);
$periodeLama = (string) ($_POST['periode_lama'] ?? '');
$semester    = (string) ($_POST['semester'] ?? '');
$bulan       = (string) ($_POST['bulan'] ?? '');
$tahun       = (int) ($_POST['tahun'] ?? 0);
$capaian     = (array) ($_POST['capaian'] ?? []);
$catatan     = (array) ($_POST['catatan'] ?? []);

$berat  = ($_POST['berat_badan'] ?? '') === '' ? null : (float) $_POST['berat_badan'];
$tinggi = ($_POST['tinggi_badan'] ?? '') === '' ? null : (float) $_POST['tinggi_badan'];

if (
    $idSiswa <= 0 ||
    !preg_match('/^(\d{4})-(\d{2})$/', $periodeLama, $m) ||
    !isset($daftarBulan[(int) $m[2]])
) {
    header('Location: index.php');
    exit;
}

$tahunLama = (int) $m[1];
$bulanLama = $daftarBulan[(int) $m[2]];

function kembali(int $idSiswa, string $periode, string $status): void
{
    header('Location: edit.php?id_siswa=' . $idSiswa . '&bulan=' . urlencode($periode) . '&status=' . $status);
    exit;
}

$noBulan = array_search($bulan, $daftarBulan, true);
$daftarSlug = ['kognitif', 'motorik', 'sosial_emosional', 'agama'];

if (!$noBulan || $tahun < 2000 || !in_array($semester, ['Semester 1', 'Semester 2'], true)) {
    kembali($idSiswa, $periodeLama, 'gagal');
}

foreach ($daftarSlug as $slug) {
    if (!in_array($capaian[$slug] ?? '', ['BSB', 'BSH', 'MB', 'BB'], true)) {
        kembali($idSiswa, $periodeLama, 'gagal');
    }
}

try {
    mysqli_begin_transaction($conn);

    $periodeBaru = sprintf('%04d-%02d', $tahun, $noBulan);
    $bulanBaru   = $periodeBaru . '-01';

    $st = mysqli_prepare($conn, "SELECT aspek_perkembangan FROM laporan_perkembangan WHERE id_siswa = ? AND DATE_FORMAT(bulan, '%Y-%m') = ?");
    mysqli_stmt_bind_param($st, 'is', $idSiswa, $periodeLama);
    mysqli_stmt_execute($st);
    $hasil = mysqli_stmt_get_result($st);

    $aspekAda = [];
    while ($row = mysqli_fetch_assoc($hasil)) {
        $aspekAda[str_replace(' ', '_', strtolower(trim($row['aspek_perkembangan'])))] = $row['aspek_perkembangan'];
    }

    if (!$aspekAda) {
        mysqli_rollback($conn);
        header('Location: index.php');
        exit;
    }

    // Jika periode diganti, pastikan periode tujuan masih kosong
    if ($periodeBaru !== $periodeLama) {
        $st = mysqli_prepare($conn, "SELECT 1 FROM laporan_perkembangan WHERE id_siswa = ? AND DATE_FORMAT(bulan, '%Y-%m') = ? LIMIT 1");
        mysqli_stmt_bind_param($st, 'is', $idSiswa, $periodeBaru);
        mysqli_stmt_execute($st);

        if (mysqli_fetch_row(mysqli_stmt_get_result($st))) {
            mysqli_rollback($conn);
            kembali($idSiswa, $periodeLama, 'bentrok');
        }
    }

    foreach ($daftarSlug as $slug) {
        $cap  = $capaian[$slug];
        $note = trim((string) ($catatan[$slug] ?? ''));

        if (isset($aspekAda[$slug])) {
            $st = mysqli_prepare(
                $conn,
                "UPDATE laporan_perkembangan
                 SET semester = ?, bulan = ?, berat_badan = ?, tinggi_badan = ?, capaian = ?, catatan_guru = ?
                 WHERE id_siswa = ? AND DATE_FORMAT(bulan, '%Y-%m') = ? AND aspek_perkembangan = ?"
            );
            mysqli_stmt_bind_param(
                $st, 'ssddssiss',
                $semester, $bulanBaru, $berat, $tinggi, $cap, $note,
                $idSiswa, $periodeLama, $aspekAda[$slug]
            );
        } else {
            // Aspek yang belum pernah diisi ditambahkan
            $namaAspek = str_replace('_', ' ', $slug);
            $st = mysqli_prepare(
                $conn,
                "INSERT INTO laporan_perkembangan
                 (id_siswa, semester, bulan, berat_badan, tinggi_badan, aspek_perkembangan, capaian, catatan_guru)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
            );
            mysqli_stmt_bind_param(
                $st, 'issddsss',
                $idSiswa, $semester, $bulanBaru, $berat, $tinggi, $namaAspek, $cap, $note
            );
        }

        mysqli_stmt_execute($st);
        mysqli_stmt_close($st);
    }

    mysqli_commit($conn);
} catch (mysqli_sql_exception $e) {
    mysqli_rollback($conn);
    error_log($e->getMessage());
    kembali($idSiswa, $periodeLama, 'gagal');
}

header('Location: index.php?status=edit_sukses&bulan=' . $noBulan . '&tahun=' . $tahun);
exit;