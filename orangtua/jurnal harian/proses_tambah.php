<?php
/**
 * ========================================================================
 * PORTAL ORANG TUA - JURNAL HARIAN (PROSES TAMBAH)
 * ========================================================================
 */

include '../../config/auth.php';
include '../../config/database.php';

// Pastikan waktu kirim tercatat dalam WIB
date_default_timezone_set('Asia/Jakarta');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if (!isset($_SESSION['id_user'])) {
    echo "<script>
        alert('Anda harus login terlebih dahulu!');
        window.location='../../login.php';
    </script>";
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$id_user = (int) $_SESSION['id_user'];

// ============================================================
// 1. Ambil ID orang tua
// ============================================================

$stmtOrtu = mysqli_prepare($conn, "
    SELECT id_ortu
    FROM orang_tua
    WHERE id_user = ?
    LIMIT 1
");

mysqli_stmt_bind_param($stmtOrtu, "i", $id_user);
mysqli_stmt_execute($stmtOrtu);

$ortu = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtOrtu));

if (!$ortu) {
    echo "<script>
        alert('Data orang tua tidak ditemukan!');
        window.location='../dashboard.php';
    </script>";
    exit;
}

$id_ortu = (int) $ortu['id_ortu'];

// ============================================================
// 2. Validasi input dasar
// ============================================================

$id_siswa = (int) ($_POST['id_siswa'] ?? 0);
$tanggal = trim($_POST['tanggal'] ?? '');

if (
    $id_siswa <= 0 ||
    $tanggal === '' ||
    !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) ||
    date('Y-m-d', strtotime($tanggal)) !== $tanggal
) {
    header('Location: tambah.php?id_siswa=' . $id_siswa . '&error=kosong');
    exit;
}

if ($tanggal > date('Y-m-d')) {
    header('Location: tambah.php?id_siswa=' . $id_siswa . '&error=kosong');
    exit;
}

// ============================================================
// 3. Pastikan siswa milik orang tua yang login
// ============================================================

$stmtCekAnak = mysqli_prepare($conn, "
    SELECT id_siswa
    FROM siswa
    WHERE id_siswa = ? AND id_ortu = ?
    LIMIT 1
");

mysqli_stmt_bind_param($stmtCekAnak, "ii", $id_siswa, $id_ortu);
mysqli_stmt_execute($stmtCekAnak);

$anakValid = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtCekAnak));

if (!$anakValid) {
    echo "<script>
        alert('Data anak tidak valid!');
        window.location='index.php';
    </script>";
    exit;
}

// ============================================================
// 4. Cek jurnal pada tanggal yang sama
// ============================================================

$stmtCekJurnal = mysqli_prepare($conn, "
    SELECT id_jurnal
    FROM jurnal_harian
    WHERE id_siswa = ? AND tanggal = ?
    LIMIT 1
");

mysqli_stmt_bind_param($stmtCekJurnal, "is", $id_siswa, $tanggal);
mysqli_stmt_execute($stmtCekJurnal);

$jurnalAda = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtCekJurnal));

if ($jurnalAda) {
    echo "<script>
        alert('Jurnal untuk tanggal ini sudah pernah diisi. Anda akan diarahkan ke halaman edit.');
        window.location='edit.php?id_jurnal=" . (int) $jurnalAda['id_jurnal'] . "';
    </script>";
    exit;
}

// ============================================================
// 5. Ambil input jurnal harian reguler
// ============================================================

$kegiatan_belajar = trim($_POST['kegiatan_belajar'] ?? '');
$jam_tidur = trim($_POST['jam_tidur'] ?? '');
$jam_bangun = trim($_POST['jam_bangun'] ?? '');
$catatan_ortu = trim($_POST['catatan_ortu'] ?? '');

$jam_tidur = $jam_tidur === '' ? null : $jam_tidur;
$jam_bangun = $jam_bangun === '' ? null : $jam_bangun;

// Validasi checklist ibadah
$pilihanIbadahValid = [
    'Subuh',
    'Dzuhur',
    'Ashar',
    'Maghrib',
    'Isya'
];

$ibadahTercentang = $_POST['ibadah'] ?? [];

if (!is_array($ibadahTercentang)) {
    $ibadahTercentang = [];
}

$ibadahTerpilih = array_values(
    array_intersect($pilihanIbadahValid, $ibadahTercentang)
);

$ibadah = implode(', ', $ibadahTerpilih);

// ============================================================
// 6. Tentukan status jurnal dan waktu kirim
// ============================================================

$aksi = $_POST['aksi'] ?? 'draft';

$status = ($aksi === 'kirim') ? 'terkirim' : 'draft';

// Waktu kirim hanya dicatat jika jurnal langsung dikirim
$waktu_kirim = ($status === 'terkirim') ? date('Y-m-d H:i:s') : null;

// ============================================================
// 7. Ambil pengaturan fitur Ramadan
// ============================================================

$stmtRamadan = mysqli_prepare($conn, "
    SELECT status_aktif
    FROM pengaturan_fitur
    WHERE nama_fitur = 'ramadan'
    LIMIT 1
");

mysqli_stmt_execute($stmtRamadan);

$pengaturanRamadan = mysqli_fetch_assoc(
    mysqli_stmt_get_result($stmtRamadan)
);

$ramadanAktif = $pengaturanRamadan &&
    (int) $pengaturanRamadan['status_aktif'] === 1;

// Default NULL jika Ramadan tidak aktif
$status_puasa = null;
$sahur = null;
$tarawih = null;
$baca_quran = null;
$catatan_ramadan = null;

// ============================================================
// 8. Ambil dan validasi aktivitas Ramadan
// ============================================================

if ($ramadanAktif) {

    $status_puasa = trim($_POST['status_puasa'] ?? '');
    $sahur = trim($_POST['sahur'] ?? '');
    $tarawih = trim($_POST['tarawih'] ?? '');
    $baca_quran = trim($_POST['baca_quran'] ?? '');
    $catatan_ramadan = trim($_POST['catatan_ramadan'] ?? '');

    $pilihanPuasaValid = [
        'berpuasa',
        'belajar_berpuasa',
        'tidak_berpuasa'
    ];

    $pilihanSahurValid = ['ya', 'tidak'];
    $pilihanTarawihValid = ['masjid', 'rumah', 'tidak'];

    if ($status_puasa === '') {
        $status_puasa = null;
    } elseif (!in_array($status_puasa, $pilihanPuasaValid, true)) {
        header('Location: tambah.php?id_siswa=' . $id_siswa . '&error=gagal');
        exit;
    }

    if ($sahur === '') {
        $sahur = null;
    } elseif (!in_array($sahur, $pilihanSahurValid, true)) {
        header('Location: tambah.php?id_siswa=' . $id_siswa . '&error=gagal');
        exit;
    }

    if ($tarawih === '') {
        $tarawih = null;
    } elseif (!in_array($tarawih, $pilihanTarawihValid, true)) {
        header('Location: tambah.php?id_siswa=' . $id_siswa . '&error=gagal');
        exit;
    }

    if (strlen($baca_quran) > 255) {
        header('Location: tambah.php?id_siswa=' . $id_siswa . '&error=gagal');
        exit;
    }

    $baca_quran = $baca_quran === '' ? null : $baca_quran;
    $catatan_ramadan = $catatan_ramadan === '' ? null : $catatan_ramadan;
}

// ============================================================
// 9. Simpan seluruh jurnal
// ============================================================

$stmtInsert = mysqli_prepare($conn, "
    INSERT INTO jurnal_harian (
        id_siswa,
        tanggal,
        kegiatan_belajar,
        jam_tidur,
        jam_bangun,
        ibadah,
        catatan_ortu,
        status,
        waktu_kirim,
        status_puasa,
        sahur,
        tarawih,
        baca_quran,
        catatan_ramadan
    )
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
");

// 1 integer (id_siswa) + 13 string
mysqli_stmt_bind_param(
    $stmtInsert,
    "i" . str_repeat("s", 13),
    $id_siswa,
    $tanggal,
    $kegiatan_belajar,
    $jam_tidur,
    $jam_bangun,
    $ibadah,
    $catatan_ortu,
    $status,
    $waktu_kirim,
    $status_puasa,
    $sahur,
    $tarawih,
    $baca_quran,
    $catatan_ramadan
);

mysqli_stmt_execute($stmtInsert);

// ============================================================
// 10. Redirect setelah berhasil
// ============================================================

$pesanSukses = ($status === 'draft')
    ? 'Jurnal berhasil disimpan sebagai draft!'
    : 'Jurnal berhasil dikirim!';

echo "<script>
    alert(" . json_encode($pesanSukses) . ");
    window.location='index.php?id_siswa=" . $id_siswa . "';
</script>";

exit;