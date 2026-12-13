<?php
/**
 * ========================================================================
 * PORTAL ORANG TUA - JURNAL HARIAN (PROSES EDIT)
 * ========================================================================
 * Menerima data dari edit.php lalu meng-UPDATE tabel jurnal_harian.
 */

include '../../config/auth.php';
include '../../config/database.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// ------------------------------------------------------------------
// Hanya terima request POST
// ------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

// ------------------------------------------------------------------
// Cek login
// ------------------------------------------------------------------
if (!isset($_SESSION['id_user'])) {
    echo "<script>
            alert('Anda harus login terlebih dahulu!');
            window.location='../../login.php';
          </script>";
    exit;
}

$id_user = $_SESSION['id_user'];

// ------------------------------------------------------------------
// Ambil id_ortu dari user yang login
// ------------------------------------------------------------------
$stmtOrtu = mysqli_prepare($conn, "SELECT id_ortu FROM orang_tua WHERE id_user = ?");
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

// ------------------------------------------------------------------
// Ambil & validasi id_jurnal
// ------------------------------------------------------------------
$id_jurnal = isset($_POST['id_jurnal']) ? (int) $_POST['id_jurnal'] : 0;

if ($id_jurnal <= 0) {
    echo "<script>
            alert('Jurnal tidak ditemukan!');
            window.location='index.php';
          </script>";
    exit;
}

// ------------------------------------------------------------------
// PENTING: pastikan jurnal ini milik anak dari orang tua yang login
// ------------------------------------------------------------------
$stmtCek = mysqli_prepare($conn, "
    SELECT j.id_jurnal
    FROM jurnal_harian j
    JOIN siswa s ON s.id_siswa = j.id_siswa
    WHERE j.id_jurnal = ? AND s.id_ortu = ?
");
mysqli_stmt_bind_param($stmtCek, "ii", $id_jurnal, $id_ortu);
mysqli_stmt_execute($stmtCek);
$milikSaya = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtCek));

if (!$milikSaya) {
    echo "<script>
            alert('Jurnal tidak ditemukan atau bukan milik Anda!');
            window.location='index.php';
          </script>";
    exit;
}

// Helper redirect balik ke form edit dengan pesan error
function kembali_dengan_error($id_jurnal, $kode)
{
    header('Location: edit.php?id_jurnal=' . (int) $id_jurnal . '&error=' . urlencode($kode));
    exit;
}

// ------------------------------------------------------------------
// Ambil & bersihkan input
// ------------------------------------------------------------------
$tanggal          = trim($_POST['tanggal'] ?? '');
$kegiatan_belajar = trim($_POST['kegiatan_belajar'] ?? '');
$catatan_ortu     = trim($_POST['catatan_ortu'] ?? '');
$jam_tidur_input  = trim($_POST['jam_tidur'] ?? '');
$jam_bangun_input = trim($_POST['jam_bangun'] ?? '');
$aksi             = $_POST['aksi'] ?? 'draft';

// Validasi tanggal: wajib, format Y-m-d, dan tidak boleh di masa depan
$dt = DateTime::createFromFormat('Y-m-d', $tanggal);
$tanggalValid = $dt && $dt->format('Y-m-d') === $tanggal;

if ($tanggal === '' || !$tanggalValid) {
    kembali_dengan_error($id_jurnal, 'kosong');
}
if ($tanggal > date('Y-m-d')) {
    kembali_dengan_error($id_jurnal, 'gagal');
}

// Jam: format HH:MM -> HH:MM:00, kosong -> NULL
function normalisasi_jam($jam)
{
    if ($jam === '') {
        return null;
    }
    $t = DateTime::createFromFormat('H:i', $jam);
    if (!$t || $t->format('H:i') !== $jam) {
        return null;
    }
    return $t->format('H:i:s');
}

$jam_tidur  = normalisasi_jam($jam_tidur_input);
$jam_bangun = normalisasi_jam($jam_bangun_input);

// Ibadah: hanya terima nilai yang ada di daftar (whitelist), gabung jadi "Subuh, Isya"
$daftarIbadah = ['Subuh', 'Dzuhur', 'Ashar', 'Maghrib', 'Isya'];
$ibadahDipilih = isset($_POST['ibadah']) && is_array($_POST['ibadah']) ? $_POST['ibadah'] : [];
$ibadahValid = array_values(array_intersect($daftarIbadah, $ibadahDipilih)); // urutan tetap sesuai daftar
$ibadah = implode(', ', $ibadahValid);

// Status berdasarkan tombol yang diklik
$status = ($aksi === 'kirim') ? 'terkirim' : 'draft';

// ------------------------------------------------------------------
// UPDATE
// ------------------------------------------------------------------
try {
    $stmtUpdate = mysqli_prepare($conn, "
        UPDATE jurnal_harian
        SET tanggal = ?,
            kegiatan_belajar = ?,
            jam_tidur = ?,
            jam_bangun = ?,
            ibadah = ?,
            catatan_ortu = ?,
            status = ?
        WHERE id_jurnal = ?
    ");
    mysqli_stmt_bind_param(
        $stmtUpdate,
        "sssssssi",
        $tanggal,
        $kegiatan_belajar,
        $jam_tidur,
        $jam_bangun,
        $ibadah,
        $catatan_ortu,
        $status,
        $id_jurnal
    );
    mysqli_stmt_execute($stmtUpdate);
} catch (mysqli_sql_exception $e) {
    error_log('Gagal update jurnal: ' . $e->getMessage());
    kembali_dengan_error($id_jurnal, 'gagal');
}

// ------------------------------------------------------------------
// Sukses
// ------------------------------------------------------------------
$pesan = ($status === 'terkirim')
    ? 'Jurnal berhasil dikirim!'
    : 'Jurnal berhasil disimpan sebagai draft!';

echo "<script>
        alert('" . $pesan . "');
        window.location='index.php';
      </script>";
exit;