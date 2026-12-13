<?php

include '../config/auth.php';
include '../config/database.php';

/* ==========================================================
   HELPER (mysqli native)
========================================================== */

/* Ambil satu angka "total" dari query COUNT */
function dash_total($conn, $sql, $types = '', $params = [])
{
    $n  = 0;
    $st = @mysqli_prepare($conn, $sql);

    if ($st) {
        if ($types !== '') {
            mysqli_stmt_bind_param($st, $types, ...$params);
        }
        mysqli_stmt_execute($st);
        $res = mysqli_stmt_get_result($st);

        if ($res) {
            $row = mysqli_fetch_assoc($res);
            $n   = (int)($row['total'] ?? 0);
        }
        mysqli_stmt_close($st);
    }
    return $n;
}

/* Ambil banyak baris */
function dash_rows($conn, $sql, $types = '', $params = [])
{
    $rows = [];
    $st   = @mysqli_prepare($conn, $sql);

    if ($st) {
        if ($types !== '') {
            mysqli_stmt_bind_param($st, $types, ...$params);
        }
        mysqli_stmt_execute($st);
        $res = mysqli_stmt_get_result($st);

        if ($res) {
            while ($r = mysqli_fetch_assoc($res)) {
                $rows[] = $r;
            }
        }
        mysqli_stmt_close($st);
    }
    return $rows;
}


/* ==========================================================
   NAMA GURU & TANGGAL
========================================================== */

$nama_guru = $_SESSION['nama'] ?? ($_SESSION['username'] ?? 'Guru');
$nama_tampilan = 'Bu Guru ' . $nama_guru;
$tanggal_pilih = $_GET['tanggal'] ?? date('Y-m-d');

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal_pilih)) {
    $tanggal_pilih = date('Y-m-d');
}

$hariIndonesia = [
    'Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa',
    'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat',
    'Saturday' => 'Sabtu'
];

$bulanIndonesia = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
];

$timestamp  = strtotime($tanggal_pilih);
$namaHari   = $hariIndonesia[date('l', $timestamp)];
$nomorBulan = (int)date('n', $timestamp);
$tahunPilih = (int)date('Y', $timestamp);
$bulanPilih = $bulanIndonesia[$nomorBulan];

$tanggalIndonesia = date('j', $timestamp) . ' ' . $bulanPilih . ' ' . $tahunPilih;


/* ==========================================================
   STATISTIK
========================================================== */

/* Total siswa (tidak terpengaruh tanggal) */
$total_siswa = dash_total($conn, "SELECT COUNT(*) AS total FROM siswa");

/* Total absensi berdasarkan tanggal */
$total_absensi = dash_total(
    $conn,
    "SELECT COUNT(*) AS total FROM absensi WHERE tanggal = ?",
    "s",
    [$tanggal_pilih]
);

/* Siswa yang belum diabsen pada tanggal tersebut */
$belumAbsen = max(0, $total_siswa - $total_absensi);

/* Ringkasan kehadiran */
$hadirHariIni = dash_total(
    $conn,
    "SELECT COUNT(*) AS total FROM absensi WHERE status_kehadiran = 'hadir' AND tanggal = ?",
    "s",
    [$tanggal_pilih]
);

$jumlahIzin = dash_total(
    $conn,
    "SELECT COUNT(*) AS total FROM absensi WHERE status_kehadiran = 'izin' AND tanggal = ?",
    "s",
    [$tanggal_pilih]
);

$jumlahSakit = dash_total(
    $conn,
    "SELECT COUNT(*) AS total FROM absensi WHERE status_kehadiran = 'sakit' AND tanggal = ?",
    "s",
    [$tanggal_pilih]
);

$jumlahAlpa = dash_total(
    $conn,
    "SELECT COUNT(*) AS total FROM absensi WHERE status_kehadiran = 'alpa' AND tanggal = ?",
    "s",
    [$tanggal_pilih]
);


/* ==========================================================
   LAPORAN PERKEMBANGAN BULANAN
   Mendukung kolom "tanggal" atau kolom "bulan"
========================================================== */

$total_laporan         = 0;
$kolomTanggalLaporan   = false;
$kolomBulanLaporan     = false;

$qKolomLaporan = @mysqli_query($conn, "SHOW COLUMNS FROM laporan_perkembangan");

if ($qKolomLaporan) {
    while ($kolom = mysqli_fetch_assoc($qKolomLaporan)) {
        $namaKolom = strtolower($kolom['Field'] ?? '');

        if ($namaKolom === 'tanggal') { $kolomTanggalLaporan = true; }
        if ($namaKolom === 'bulan')   { $kolomBulanLaporan   = true; }
    }
}

if ($kolomTanggalLaporan) {

    $total_laporan = dash_total(
        $conn,
        "SELECT COUNT(*) AS total FROM laporan_perkembangan
         WHERE MONTH(tanggal) = ? AND YEAR(tanggal) = ?",
        "ii",
        [$nomorBulan, $tahunPilih]
    );

} elseif ($kolomBulanLaporan) {

    $total_laporan = dash_total(
        $conn,
        "SELECT COUNT(*) AS total FROM laporan_perkembangan
         WHERE bulan = ? OR LOWER(bulan) = LOWER(?)",
        "is",
        [$nomorBulan, $bulanPilih]
    );
}


/* ==========================================================
   DAFTAR SISWA + STATUS KEHADIRAN (SEARCH & PAGINATION)
========================================================== */

$cari    = trim($_GET['q'] ?? '');
$perPage = 5;
$page    = max(1, (int)($_GET['page'] ?? 1));
$like    = '%' . $cari . '%';

$totalFiltered = dash_total(
    $conn,
    "SELECT COUNT(*) AS total FROM siswa WHERE nama_siswa LIKE ?",
    "s",
    [$like]
);

$totalPages = max(1, (int)ceil($totalFiltered / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

$daftarSiswa = dash_rows(
    $conn,
    "SELECT siswa.*, absensi.status_kehadiran
     FROM siswa
     LEFT JOIN absensi
        ON absensi.id_siswa = siswa.id_siswa
       AND absensi.tanggal = ?
     WHERE siswa.nama_siswa LIKE ?
     ORDER BY siswa.nama_siswa ASC
     LIMIT ? OFFSET ?",
    "ssii",
    [$tanggal_pilih, $like, $perPage, $offset]
);

/* Bangun URL pagination (tanggal & pencarian tetap terbawa) */
function dash_url($tanggal, $cari, $page)
{
    return 'dashboard.php?' . http_build_query([
        'tanggal' => $tanggal,
        'q'       => $cari,
        'page'    => $page
    ]);
}

$dariBaris   = $totalFiltered > 0 ? $offset + 1 : 0;
$sampaiBaris = min($offset + $perPage, $totalFiltered);


/* ==========================================================
   KEGIATAN PEMBELAJARAN (foto + deskripsi)
   Tampil sesuai tanggal yang dipilih. Jika pada tanggal itu belum
   ada kegiatan, tampilkan kegiatan terbaru.
========================================================== */

/* Ambil maksimal 3 kegiatan (dengan nama guru jika kolomnya ada) */
function dash_kegiatan($conn, $where, $types = '', $params = [])
{
    $hasil = [];

    try {
        $hasil = dash_rows($conn, "
            SELECT k.*, g.nama_guru
            FROM kegiatan_pembelajaran k
            LEFT JOIN guru g ON g.id_guru = k.id_guru
            $where
            ORDER BY k.tanggal DESC, k.id_kegiatan DESC
            LIMIT 3
        ", $types, $params);
    } catch (Throwable $e) {
        $hasil = [];
    }

    /* Cadangan: tanpa join guru (jika tabel/kolom guru berbeda) */
    if (count($hasil) === 0) {
        try {
            $hasil = dash_rows($conn, "
                SELECT k.*
                FROM kegiatan_pembelajaran k
                $where
                ORDER BY k.tanggal DESC, k.id_kegiatan DESC
                LIMIT 3
            ", $types, $params);
        } catch (Throwable $e) {
            $hasil = [];
        }
    }

    return $hasil;
}

$kegiatanList    = dash_kegiatan($conn, "WHERE k.tanggal = ?", "s", [$tanggal_pilih]);
$kegiatanTerbaru = false;

if (count($kegiatanList) === 0) {
    $kegiatanList    = dash_kegiatan($conn, "");
    $kegiatanTerbaru = count($kegiatanList) > 0;
}

/* Foto tiap kegiatan (banyak foto), cadangan: kolom foto lama */
foreach ($kegiatanList as $i => $kg) {

    $daftarFoto = [];

    try {
        $baris = dash_rows(
            $conn,
            "SELECT nama_file FROM kegiatan_foto WHERE id_kegiatan = ? ORDER BY id_foto ASC",
            "i",
            [(int)$kg['id_kegiatan']]
        );
        $daftarFoto = array_column($baris, 'nama_file');
    } catch (Throwable $e) {
        $daftarFoto = [];
    }

    if (count($daftarFoto) === 0 && !empty($kg['foto'])) {
        $daftarFoto[] = $kg['foto'];
    }

    $kegiatanList[$i]['daftar_foto'] = $daftarFoto;
}


/* ==========================================================
   JURNAL HARIAN TERBARU
========================================================== */

$pesanJurnal = [];

$qPesanJurnal = mysqli_query($conn, "
    SELECT
        j.id_jurnal,
        j.tanggal,
        j.status,
        j.status_puasa,
        j.baca_quran,
        s.nama_siswa
    FROM jurnal_harian j
    INNER JOIN siswa s ON s.id_siswa = j.id_siswa
    WHERE j.status = 'terkirim'
    ORDER BY j.tanggal DESC, j.id_jurnal DESC
    LIMIT 5
");

while ($row = mysqli_fetch_assoc($qPesanJurnal)) {
    $pesanJurnal[] = $row;
}


/* ==========================================================
   LABEL STATUS KEHADIRAN
========================================================== */

$labelStatus = [
    'hadir' => ['Hadir', 'st-hadir'],
    'izin'  => ['Izin',  'st-izin'],
    'sakit' => ['Sakit', 'st-sakit'],
    'alpa'  => ['Alpa',  'st-alpa'],
];


include '../templates/header.php';

?>

<style>

@import url('https://fonts.googleapis.com/css2?family=Lexend:wght@400;500;600;700&display=swap');

/* ==========================================================
   DASAR
========================================================== */

.content{
    background:#f6f7f9;
    min-height:100vh;
    padding:18px 28px 28px;
    min-width:0;
    font-family:'Lexend','Segoe UI',sans-serif;
    color:#1e2129;
}

.content *{ font-family:inherit; }


/* ==========================================================
   BANNER SELAMAT DATANG
========================================================== */

.welcome-banner{
    position:relative;
    overflow:hidden;
    background:#4d9be6;
    border-radius:20px;
    padding:22px 28px;
    margin-bottom:18px;
    color:#fff;
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:20px;
    flex-wrap:wrap;
}

.welcome-banner::after{
    content:'';
    position:absolute;
    right:70px;
    top:50%;
    width:100px;
    height:100px;
    background:rgba(255,255,255,.12);
    border-radius:26px;
    transform:translateY(-50%) rotate(45deg);
    pointer-events:none;
}

.welcome-text{ position:relative; z-index:1; }

.welcome-text h2{
    margin:0 0 8px;
    font-size:24px;
    font-weight:700;
    color:#fff;
}

.welcome-text .tanggal-dashboard{
    margin:0 0 4px;
    font-size:14px;
    font-weight:600;
    color:#fff;
    opacity:.95;
}

.welcome-text p{
    margin:0;
    font-size:14px;
    line-height:1.5;
    color:rgba(255,255,255,.85);
}

.welcome-text .highlight{
    color:#fff;
    font-weight:700;
}

.welcome-actions{
    position:relative;
    z-index:1;
    display:flex;
    gap:10px;
    flex-wrap:wrap;
}

.btn-banner{
    background:#fff;
    color:#2f7fd3;
    border-radius:999px;
    padding:8px 16px;
    font-weight:600;
    font-size:13px;
    text-decoration:none;
    display:inline-flex;
    align-items:center;
}

.btn-banner:hover{ background:#eef5fd; color:#1f6fc4; }

.btn-banner.ghost{
    background:rgba(255,255,255,.18);
    color:#fff;
}

.btn-banner.ghost:hover{ background:rgba(255,255,255,.28); color:#fff; }


/* ==========================================================
   KARTU STATISTIK
========================================================== */

.stat-grid{
    display:grid;
    grid-template-columns:repeat(4,1fr);
    gap:14px;
    margin-bottom:18px;
}

.stat-card{
    background:#fff;
    border:2px solid #000;
    border-radius:16px;
    padding:14px 18px;
    display:flex;
    align-items:center;
    gap:14px;
}

.stat-icon{
    width:46px;
    height:46px;
    flex-shrink:0;
    border-radius:12px;
    display:flex;
    align-items:center;
    justify-content:center;
    font-size:20px;
}

.stat-icon.biru  { background:#eaf3fd; }
.stat-icon.hijau { background:#e8f8f1; }
.stat-icon.merah { background:#fdecef; }
.stat-icon.ungu  { background:#f3e8ff; }

.stat-label{
    color:#5b6473;
    font-size:13px;
    font-weight:500;
    margin-bottom:0;
}

.stat-value{
    margin:0;
    font-size:24px;
    font-weight:700;
    line-height:1.2;
    color:#12151c;
}

.stat-sub{
    font-size:12px;
    color:#9ca3af;
    margin-top:2px;
}


/* ==========================================================
   KARTU BESAR (TABEL, AKTIVITAS, DLL)
========================================================== */

.panel-card{
    background:#fff;
    border:2px solid #000;
    border-radius:18px;
    overflow:hidden;
    margin-bottom:18px;
}


/* ---------- Header tabel + filter ---------- */

.table-head{
    padding:16px 22px;
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:20px;
    flex-wrap:wrap;
    border-bottom:1px solid #e9ecf1;
}

.table-head h3{
    margin:0 0 4px;
    font-size:18px;
    font-weight:700;
    color:#12151c;
}

.table-head small{
    color:#5b6b8a;
    font-size:13px;
    line-height:1.4;
}

.filter-form{
    display:flex;
    align-items:center;
    gap:12px;
    flex-wrap:wrap;
}

.filter-box{
    background:#f4f6f9;
    border:1.5px solid #000;
    border-radius:14px;
    padding:6px 12px;
    display:flex;
    align-items:center;
    gap:8px;
}

.filter-box .ikon{ font-size:16px; }

.filter-box label{
    display:block;
    margin:0;
    font-size:10px;
    font-weight:600;
    color:#8b93a3;
    letter-spacing:.06em;
    text-transform:uppercase;
}

.filter-box input{
    border:none;
    outline:none;
    background:transparent;
    font-size:14px;
    font-weight:600;
    color:#1e2129;
    padding:0;
}

.filter-box.cari{ min-width:200px; padding:10px 12px; }

.filter-box.cari input{
    font-weight:400;
    width:100%;
    color:#374151;
}

.btn-tampil{
    height:38px;
    border:none;
    border-radius:12px;
    background:#4d9be6;
    color:#fff;
    font-weight:600;
    font-size:14px;
    padding:0 20px;
    cursor:pointer;
}

.btn-tampil:hover{ background:#3a89d6; }

.btn-hari-ini{
    height:38px;
    display:inline-flex;
    align-items:center;
    padding:0 14px;
    border-radius:12px;
    background:#f4f6f9;
    color:#374151;
    font-size:13px;
    font-weight:600;
    text-decoration:none;
}

.btn-hari-ini:hover{ background:#e8ebf0; color:#1e2129; }


/* ---------- Tabel ---------- */

.tabel-siswa{
    width:100%;
    border-collapse:collapse;
}

.tabel-siswa thead th{
    background:#f9fafc;
    padding:10px 22px;
    font-size:11px;
    font-weight:700;
    letter-spacing:.1em;
    text-transform:uppercase;
    color:#5b6b8a;
    border-bottom:1px solid #eef0f4;
    text-align:left;
}

.tabel-siswa thead th:last-child,
.tabel-siswa tbody td:last-child{ text-align:right; }

.tabel-siswa tbody td{
    padding:9px 22px;
    border-bottom:1px solid #eef0f4;
    vertical-align:middle;
    font-size:14px;
    color:#1e2129;
}

.tabel-siswa tbody tr:last-child td{ border-bottom:none; }

.tabel-siswa tbody tr:hover{ background:#fafbfd; }

.siswa-cell{
    display:flex;
    align-items:center;
    gap:12px;
    font-weight:500;
    font-size:15px;
}

.avatar{
    width:36px;
    height:36px;
    border-radius:50%;
    object-fit:cover;
    background:#dbeafe;
    color:#2f7fd3;
    display:flex;
    align-items:center;
    justify-content:center;
    font-weight:700;
    font-size:14px;
    flex-shrink:0;
}

.badge-status{
    display:inline-flex;
    align-items:center;
    gap:8px;
    border-radius:999px;
    padding:4px 11px;
    font-size:12px;
    font-weight:600;
}

.badge-status::before{
    content:'';
    width:7px;
    height:7px;
    border-radius:50%;
    background:currentColor;
}

.st-hadir { background:#e8f8f1; color:#0f9d6a; }
.st-izin  { background:#eaf3fd; color:#2f7fd3; }
.st-sakit { background:#fff4e0; color:#e08a00; }
.st-alpa  { background:#fdecef; color:#d8344f; }
.st-belum { background:#f1f3f6; color:#6b7280; }

.btn-lihat{
    display:inline-block;
    background:#4d9be6;
    color:#fff;
    border-radius:10px;
    padding:6px 14px;
    font-size:13px;
    font-weight:600;
    text-decoration:none;
}

.btn-lihat:hover{ background:#3a89d6; color:#fff; }

.tabel-kosong{
    padding:50px 20px;
    text-align:center;
    color:#9ca3af;
}


/* ---------- Footer / pagination ---------- */

.table-foot{
    padding:10px 22px;
    background:#f9fafc;
    border-top:1px solid #eef0f4;
    display:flex;
    justify-content:space-between;
    align-items:center;
    flex-wrap:wrap;
    gap:12px;
    color:#5b6b8a;
    font-size:14px;
}

.pagination-box{ display:flex; gap:8px; }

.pagination-box a,
.pagination-box span{
    width:32px;
    height:32px;
    display:flex;
    align-items:center;
    justify-content:center;
    border:1px solid #e3e6ec;
    background:#fff;
    border-radius:10px;
    font-size:14px;
    font-weight:600;
    color:#5b6b8a;
    text-decoration:none;
}

.pagination-box a:hover{ background:#eef5fd; }

.pagination-box .aktif{
    background:#4d9be6;
    border-color:#4d9be6;
    color:#fff;
}

.pagination-box .mati{ opacity:.4; }


/* ==========================================================
   RINGKASAN KEHADIRAN
========================================================== */

.ringkasan{ padding:16px 22px; }

.ringkasan-title{
    font-size:15px;
    font-weight:700;
    margin-bottom:12px;
}

.attendance-grid{
    display:grid;
    grid-template-columns:repeat(4,1fr);
    gap:14px;
}

.attendance-item{
    border:1.5px solid #000;
    border-radius:16px;
    padding:10px;
    text-align:center;
}

.attendance-item .number{ font-size:22px; font-weight:700; line-height:1; }
.attendance-item .label { font-size:12px; margin-top:4px; font-weight:600; }

.attendance-hadir{ background:#e8f8f1; color:#0f9d6a; }
.attendance-izin { background:#eaf3fd; color:#2f7fd3; }
.attendance-sakit{ background:#fff4e0; color:#e08a00; }
.attendance-alpa { background:#fdecef; color:#d8344f; }

.see-all-link{
    display:block;
    text-align:center;
    margin-top:10px;
    color:#2f7fd3;
    font-weight:600;
    font-size:14px;
    text-decoration:none;
}


/* ==========================================================
   AKTIVITAS BELAJAR
========================================================== */

.class-head{
    display:flex;
    justify-content:space-between;
    align-items:center;
    padding:12px 22px;
    border-bottom:1px solid #eef0f4;
    font-weight:700;
    font-size:15px;
}

.class-head .time{ font-size:13px; font-weight:600; color:#5b6b8a; }

.class-body{ padding:16px 22px; }

.class-thumb{
    width:100%;
    height:150px;
    object-fit:cover;
    border-radius:12px;
    background:#e5e9f0;
}

.class-category{
    color:#2f7fd3;
    font-weight:700;
    font-size:12px;
    text-transform:uppercase;
    letter-spacing:.06em;
}

.class-title{ font-weight:700; font-size:18px; margin:4px 0 6px; }

.class-desc{ color:#5b6473; font-size:14px; line-height:1.7; }

.class-tag{
    display:inline-block;
    background:#f1f3f6;
    color:#374151;
    font-size:12px;
    font-weight:600;
    padding:6px 14px;
    border-radius:10px;
    margin:10px 8px 0 0;
}

.class-footer{
    padding:10px 22px;
    border-top:1px solid #eef0f4;
    display:flex;
    justify-content:space-between;
    align-items:center;
    flex-wrap:wrap;
    gap:10px;
    font-size:13px;
    color:#5b6473;
}

.class-footer a{ color:#2f7fd3; font-weight:600; text-decoration:none; }

.class-empty{ padding:50px 20px; text-align:center; color:#9ca3af; }


/* ==========================================================
   JURNAL ORANG TUA
========================================================== */

.panel-jurnal{ background:#eaf3fd; border-color:#000; padding:26px 28px; }

.panel-jurnal h5{ font-weight:700; font-size:18px; margin:0 0 18px; }

.jurnal-msg{
    background:#fff;
    border-radius:14px;
    padding:14px 16px;
    margin-bottom:12px;
}

.jurnal-msg .label{ color:#2f7fd3; font-weight:700; font-size:12px; margin-bottom:4px; }
.jurnal-msg .isi  { color:#374151; font-size:14px; margin-bottom:6px; }
.jurnal-msg .from { color:#9ca3af; font-size:11px; text-transform:uppercase; font-weight:700; }

.jurnal-empty{ text-align:center; color:#5b6473; font-size:13px; padding:14px 0; }

.btn-kotak-masuk{
    display:block;
    text-align:center;
    background:#4d9be6;
    color:#fff;
    border-radius:12px;
    padding:12px;
    font-weight:600;
    font-size:14px;
    text-decoration:none;
}

.btn-kotak-masuk:hover{ background:#3a89d6; color:#fff; }


/* ==========================================================
   RESPONSIVE
========================================================== */

/* Kartu statistik yang bisa diklik */
a.stat-link{
    text-decoration:none;
    color:inherit;
    transition:border-color .15s, box-shadow .15s;
}

a.stat-link:hover{
    border-color:#000;
    box-shadow:4px 4px 0 #000;
    color:inherit;
}

/* Link teks kecil di header kartu */
.link-teks{
    display:inline-block;
    margin-top:8px;
    color:#2f7fd3;
    font-weight:600;
    font-size:14px;
    text-decoration:none;
}

.link-teks:hover{ text-decoration:underline; color:#2f7fd3; }

/* Tombol link biru */
.btn-link-biru{
    display:inline-flex;
    align-items:center;
    height:38px;
    padding:0 16px;
    border-radius:10px;
    background:#4d9be6;
    color:#fff;
    font-weight:600;
    font-size:13px;
    text-decoration:none;
}

.btn-link-biru:hover{ background:#3a89d6; color:#fff; }

/* Tabel jurnal */
.jurnal-pesan{
    max-width:360px;
    color:#374151;
    font-size:14px;
    line-height:1.5;
}

/* ==========================================================
   KEGIATAN PEMBELAJARAN
========================================================== */

.kegiatan-grid{
    display:grid;
    grid-template-columns:repeat(3,1fr);
    gap:14px;
    padding:16px 22px 20px;
}

a.kegiatan-item{
    display:flex;
    flex-direction:column;
    background:#fff;
    border:2px solid #000;
    border-radius:16px;
    overflow:hidden;
    text-decoration:none;
    color:inherit;
    transition:box-shadow .15s;
}

a.kegiatan-item:hover{
    box-shadow:4px 4px 0 #000;
    color:inherit;
}

.kegiatan-foto{
    position:relative;
    height:160px;
    background:#e5e9f0;
    border-bottom:2px solid #000;
    display:flex;
    align-items:center;
    justify-content:center;
    font-size:38px;
    color:rgba(0,0,0,.25);
}

.kegiatan-foto img{
    position:absolute;
    inset:0;
    width:100%;
    height:100%;
    object-fit:cover;
}

.kegiatan-jumlah{
    position:absolute;
    right:10px;
    bottom:10px;
    background:rgba(0,0,0,.7);
    color:#fff;
    border-radius:999px;
    padding:3px 11px;
    font-size:12px;
    font-weight:600;
}

.kegiatan-isi{ padding:12px 14px 14px; }

.kegiatan-tgl{
    font-size:12px;
    font-weight:600;
    color:#2f7fd3;
    margin-bottom:4px;
}

.kegiatan-judul{
    font-size:16px;
    font-weight:700;
    color:#12151c;
    margin:0 0 6px;
    line-height:1.3;
}

.kegiatan-desc{
    font-size:13px;
    line-height:1.6;
    color:#5b6473;
    margin:0 0 10px;
    display:-webkit-box;
    -webkit-line-clamp:3;
    -webkit-box-orient:vertical;
    overflow:hidden;
}

.kegiatan-oleh{
    font-size:12px;
    color:#9ca3af;
}

.kegiatan-oleh strong{ color:#374151; }

@media(max-width:1100px){
    .kegiatan-grid{ grid-template-columns:repeat(2,1fr); }
}

@media(max-width:640px){
    .kegiatan-grid{ grid-template-columns:1fr; padding:14px 15px 18px; }
}


/* Ringkasan kehadiran di dalam kotak Daftar Kehadiran */
.ringkasan-strip{
    padding:14px 22px;
    background:#fafbfd;
    border-bottom:1px solid #e9ecf1;
}

@media(max-width:1100px){
    .stat-grid{ grid-template-columns:repeat(2,1fr); }
}

@media(max-width:768px){
    .content{ padding:20px 15px; }
    .welcome-banner{ padding:28px 22px; }
    .welcome-text h2{ font-size:24px; }
    .table-head, .tabel-siswa thead th, .tabel-siswa tbody td,
    .table-foot, .ringkasan, .class-body, .class-head, .class-footer{
        padding-left:18px; padding-right:18px;
    }
    .filter-form{ width:100%; }
    .filter-box{ flex:1; }
    .filter-box.cari{ min-width:100%; }
    .tabel-wrap{ overflow-x:auto; }
    .tabel-siswa{ min-width:620px; }
    .attendance-grid{ grid-template-columns:repeat(2,1fr); }
}

@media(max-width:520px){
    .stat-grid{ grid-template-columns:1fr; }
    .welcome-actions{ width:100%; }
    .welcome-actions a{ flex:1; justify-content:center; }
}

</style>


<?php include '../templates/navbar.php'; ?>


<div class="d-flex">

    <?php include 'sidebar_guru.php'; ?>

    <div class="content flex-grow-1">


        <!-- ==================================================
             BANNER SELAMAT DATANG
        ================================================== -->

        <div class="welcome-banner">

            <div class="welcome-text">

                <h2>Selamat Datang, <?= htmlspecialchars($nama_guru); ?>!</h2>

                <p class="tanggal-dashboard">
                    <?= htmlspecialchars($namaHari); ?>,
                    <?= htmlspecialchars($tanggalIndonesia); ?>
                </p>

                <p>
                    Ada
                    <span class="highlight"><?= (int)$hadirHariIni; ?> siswa</span>
                    yang hadir pada hari ini.
                </p>

            </div>

            <div class="welcome-actions">

                <a href="../guru/absensi/index.php" class="btn-banner">
                    Catat Presensi
                </a>

                <a href="../guru/kegiatan pembelajaran/index.php" class="btn-banner ghost">
                    Catat Kegiatan Pembelajaran
                </a>

            </div>

        </div>


        <!-- ==================================================
             STATISTIK
        ================================================== -->

        <div class="stat-grid">

            <div class="stat-card">
                <div class="stat-icon biru">👥</div>
                <div>
                    <div class="stat-label">Total Siswa</div>
                    <p class="stat-value"><?= (int)$total_siswa; ?></p>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon hijau">✅</div>
                <div>
                    <div class="stat-label">Absensi Masuk</div>
                    <p class="stat-value"><?= (int)$total_absensi; ?></p>
                    <div class="stat-sub"><?= htmlspecialchars($tanggalIndonesia); ?></div>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon merah">📋</div>
                <div>
                    <div class="stat-label">Belum Diabsen</div>
                    <p class="stat-value"><?= (int)$belumAbsen; ?></p>
                    <div class="stat-sub"><?= htmlspecialchars($tanggalIndonesia); ?></div>
                </div>
            </div>

            <a href="../guru/laporan perkembangan bulanan/index.php" class="stat-card stat-link">
                <div class="stat-icon ungu">📄</div>
                <div>
                    <div class="stat-label">Laporan Perkembangan Bulanan</div>
                    <p class="stat-value"><?= (int)$total_laporan; ?></p>
                    <div class="stat-sub">
                        <?= htmlspecialchars($bulanPilih); ?> <?= (int)$tahunPilih; ?>
                        · Buka laporan
                    </div>
                </div>
            </a>

        </div>


        <!-- ==================================================
             KEGIATAN PEMBELAJARAN
        ================================================== -->

        <div class="panel-card">

            <div class="table-head">

                <div>
                    <h3>Kegiatan Pembelajaran</h3>
                    <small>
                        <?php if ($kegiatanTerbaru): ?>
                            Belum ada kegiatan pada <?= htmlspecialchars($tanggalIndonesia); ?>,
                            menampilkan kegiatan terbaru.
                        <?php else: ?>
                            Kegiatan pembelajaran pada tanggal
                            <?= htmlspecialchars($tanggalIndonesia); ?>
                        <?php endif; ?>
                    </small>
                    <br>
                    <a href="../guru/kegiatan pembelajaran/index.php" class="link-teks">
                        Lihat Semua Kegiatan →
                    </a>
                </div>

                <a href="../guru/kegiatan pembelajaran/tambah.php" class="btn-link-biru">
                    + Tambah Kegiatan
                </a>

            </div>

            <?php if (count($kegiatanList) > 0): ?>

                <div class="kegiatan-grid">

                    <?php foreach ($kegiatanList as $kg): ?>

                        <?php
                            $tsKg      = strtotime($kg['tanggal']);
                            $tanggalKg = date('j', $tsKg) . ' ' . $bulanIndonesia[(int)date('n', $tsKg)] . ' ' . date('Y', $tsKg);

                            $fotoUtama  = $kg['daftar_foto'][0] ?? '';
                            $jumlahFoto = count($kg['daftar_foto']);

                            $deskKg = trim(strip_tags($kg['deskripsi'] ?? ''));
                            if (mb_strlen($deskKg) > 140) {
                                $deskKg = mb_substr($deskKg, 0, 140) . '...';
                            }
                        ?>

                        <a href="../guru/kegiatan pembelajaran/index.php" class="kegiatan-item">

                            <div class="kegiatan-foto">

                                <?php if ($fotoUtama !== ''): ?>

                                    <img
                                        src="../uploads/kegiatan/<?= htmlspecialchars($fotoUtama); ?>"
                                        alt="<?= htmlspecialchars($kg['tema'] ?? 'Kegiatan'); ?>"
                                    >

                                    <?php if ($jumlahFoto > 1): ?>
                                        <span class="kegiatan-jumlah">🖼 <?= (int)$jumlahFoto; ?> foto</span>
                                    <?php endif; ?>

                                <?php else: ?>
                                    🖼
                                <?php endif; ?>

                            </div>

                            <div class="kegiatan-isi">

                                <div class="kegiatan-tgl"><?= htmlspecialchars($tanggalKg); ?></div>

                                <h4 class="kegiatan-judul">
                                    <?= htmlspecialchars($kg['tema'] ?? '-'); ?>
                                </h4>

                                <p class="kegiatan-desc">
                                    <?= htmlspecialchars($deskKg); ?>
                                </p>

                                <?php if (!empty($kg['nama_guru'])): ?>
                                    <div class="kegiatan-oleh">
                                        Diposting oleh <strong><?= htmlspecialchars($kg['nama_guru']); ?></strong>
                                    </div>
                                <?php endif; ?>

                            </div>

                        </a>

                    <?php endforeach; ?>

                </div>

            <?php else: ?>

                <div class="class-empty">
                    Belum ada kegiatan pembelajaran yang dicatat.
                    <br>
                    <a href="../guru/kegiatan pembelajaran/tambah.php" class="link-teks">
                        + Tambah Kegiatan Pertama
                    </a>
                </div>

            <?php endif; ?>

        </div>


        <!-- ==================================================
             DAFTAR KEHADIRAN SISWA
        ================================================== -->

        <div class="panel-card">

            <div class="table-head">

                <div>
                    <h3>Daftar Kehadiran</h3>
                    <small>
                        Data kehadiran siswa untuk tanggal
                        <?= htmlspecialchars($tanggalIndonesia); ?>
                    </small>
                    <br>
                    <a href="../guru/absensi/index.php" class="link-teks">
                        Buka Halaman Absensi →
                    </a>
                </div>

                <form method="GET" action="dashboard.php" class="filter-form">

                    <div class="filter-box">
                        <span class="ikon">📅</span>
                        <div>
                            <label for="tanggal">Pilih Tanggal</label>
                            <input
                                type="date"
                                id="tanggal"
                                name="tanggal"
                                value="<?= htmlspecialchars($tanggal_pilih); ?>"
                            >
                        </div>
                    </div>

                    <div class="filter-box cari">
                        <span class="ikon">🔍</span>
                        <input
                            type="text"
                            name="q"
                            placeholder="Cari nama siswa"
                            value="<?= htmlspecialchars($cari); ?>"
                        >
                    </div>

                    <button type="submit" class="btn-tampil">Tampilkan</button>

                    <a href="dashboard.php" class="btn-hari-ini">Hari Ini</a>

                </form>

            </div>


            <!-- RINGKASAN KEHADIRAN (satu kotak dengan daftar) -->
            <div class="ringkasan-strip">

                <div class="attendance-grid">

                    <div class="attendance-item attendance-hadir">
                        <div class="number"><?= (int)$hadirHariIni; ?></div>
                        <div class="label">Hadir</div>
                    </div>

                    <div class="attendance-item attendance-izin">
                        <div class="number"><?= (int)$jumlahIzin; ?></div>
                        <div class="label">Izin</div>
                    </div>

                    <div class="attendance-item attendance-sakit">
                        <div class="number"><?= (int)$jumlahSakit; ?></div>
                        <div class="label">Sakit</div>
                    </div>

                    <div class="attendance-item attendance-alpa">
                        <div class="number"><?= (int)$jumlahAlpa; ?></div>
                        <div class="label">Alpa</div>
                    </div>

                </div>

            </div>


            <div class="tabel-wrap">

                <table class="tabel-siswa">

                    <thead>
                        <tr>
                            <th>Nama Siswa</th>
                            <th>NIS</th>
                            <th>Status Kehadiran</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (count($daftarSiswa) > 0): ?>

                        <?php foreach ($daftarSiswa as $s): ?>

                            <?php
                                $namaSiswa = $s['nama_siswa'] ?? '-';
                                $status    = strtolower($s['status_kehadiran'] ?? '');

                                if (isset($labelStatus[$status])) {
                                    $teksStatus  = $labelStatus[$status][0];
                                    $kelasStatus = $labelStatus[$status][1];
                                } else {
                                    $teksStatus  = 'Belum Diabsen';
                                    $kelasStatus = 'st-belum';
                                }

                                /* Inisial untuk avatar jika tidak ada foto */
                                $inisial = strtoupper(mb_substr($namaSiswa, 0, 1));
                            ?>

                            <tr>

                                <td>
                                    <div class="siswa-cell">

                                        <?php if (!empty($s['foto'])): ?>
                                            <img
                                                src="../uploads/siswa/<?= htmlspecialchars($s['foto']); ?>"
                                                class="avatar"
                                                alt="<?= htmlspecialchars($namaSiswa); ?>"
                                            >
                                        <?php else: ?>
                                            <div class="avatar"><?= htmlspecialchars($inisial); ?></div>
                                        <?php endif; ?>

                                        <?= htmlspecialchars($namaSiswa); ?>

                                    </div>
                                </td>

                                <td><?= htmlspecialchars($s['nis'] ?? '-'); ?></td>

                                <td>
                                    <span class="badge-status <?= $kelasStatus; ?>">
                                        <?= htmlspecialchars($teksStatus); ?>
                                    </span>
                                </td>

                                <td>
                                    <a
                                        href="../guru/absensi/index.php?tanggal=<?= urlencode($tanggal_pilih); ?>&id_siswa=<?= (int)($s['id_siswa'] ?? 0); ?>"
                                        class="btn-lihat"
                                    >
                                        Lihat Absensi
                                    </a>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="4" class="tabel-kosong">
                                Tidak ada siswa yang cocok dengan pencarian.
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>


            <div class="table-foot">

                <span>
                    Menampilkan <?= (int)$dariBaris; ?>–<?= (int)$sampaiBaris; ?>
                    dari <?= (int)$totalFiltered; ?> siswa
                </span>

                <div class="pagination-box">

                    <?php if ($page > 1): ?>
                        <a href="<?= htmlspecialchars(dash_url($tanggal_pilih, $cari, $page - 1)); ?>">‹</a>
                    <?php else: ?>
                        <span class="mati">‹</span>
                    <?php endif; ?>

                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                        <?php if ($i === $page): ?>
                            <span class="aktif"><?= $i; ?></span>
                        <?php else: ?>
                            <a href="<?= htmlspecialchars(dash_url($tanggal_pilih, $cari, $i)); ?>"><?= $i; ?></a>
                        <?php endif; ?>
                    <?php endfor; ?>

                    <?php if ($page < $totalPages): ?>
                        <a href="<?= htmlspecialchars(dash_url($tanggal_pilih, $cari, $page + 1)); ?>">›</a>
                    <?php else: ?>
                        <span class="mati">›</span>
                    <?php endif; ?>

                </div>

            </div>

        </div>


        
<!-- ==================================================
     JURNAL HARIAN TERBARU
================================================== -->

<div class="panel-card">

    <div class="table-head">

        <div>
            <h3>Jurnal Harian Terbaru</h3>
            <small>Jurnal yang sudah dikirim oleh orang tua siswa</small>
            <br>
            <a href="../guru/jurnal harian siswa/index.php" class="link-teks">
                Buka Monitoring Jurnal →
            </a>
        </div>

        <a href="../guru/jurnal harian siswa/index.php" class="btn-link-biru">
            Monitoring Jurnal
        </a>

    </div>

    <div class="tabel-wrap">

        <table class="tabel-siswa">

            <thead>
                <tr>
                    <th>Nama Siswa</th>
                    <th>Tanggal</th>
                    <th>Status Puasa</th>
                    <th>Baca Al-Qur'an</th>
                    <th>Status Jurnal</th>
                </tr>
            </thead>

            <tbody>

            <?php if (count($pesanJurnal) > 0): ?>

                <?php foreach ($pesanJurnal as $pesan): ?>

                    <?php
                        $labelPuasa = [
                            'berpuasa' => 'Berpuasa',
                            'belajar_berpuasa' => 'Belajar Berpuasa',
                            'tidak_berpuasa' => 'Tidak Berpuasa'
                        ];

                        $statusPuasa = $labelPuasa[$pesan['status_puasa']] ?? '-';
                    ?>

                    <tr>

                        <td>
                            <?= htmlspecialchars($pesan['nama_siswa']); ?>
                        </td>

                        <td>
                            <?= htmlspecialchars(
                                date('d M Y', strtotime($pesan['tanggal']))
                            ); ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($statusPuasa); ?>
                        </td>

                        <td>
                            <?= !empty($pesan['baca_quran'])
                                ? htmlspecialchars($pesan['baca_quran'])
                                : '-'; ?>
                        </td>

                        <td>
                            <span class="badge-status st-hadir">
                                Terkirim
                            </span>
                        </td>

                    </tr>

                <?php endforeach; ?>

            <?php else: ?>

                <tr>
                    <td colspan="5" class="tabel-kosong">
                        Belum ada jurnal harian yang dikirim.
                    </td>
                </tr>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>


    </div>

</div>


<?php include '../templates/footer.php'; ?>