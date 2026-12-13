
<?php

include '../config/auth.php';
include '../config/database.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

date_default_timezone_set('Asia/Jakarta');

// ==========================================================
// FILTER
// ==========================================================

$tanggalMulai = trim($_GET['tanggal_mulai'] ?? '');
$tanggalAkhir = trim($_GET['tanggal_akhir'] ?? '');
$status = trim($_GET['status'] ?? '');
$cari = trim($_GET['cari'] ?? '');

function tanggalValid($tanggal)
{
    if ($tanggal === '') {
        return true;
    }

    $date = DateTime::createFromFormat('Y-m-d', $tanggal);

    return $date && $date->format('Y-m-d') === $tanggal;
}

if (!tanggalValid($tanggalMulai)) {
    $tanggalMulai = '';
}

if (!tanggalValid($tanggalAkhir)) {
    $tanggalAkhir = '';
}

if ($tanggalMulai !== '' && $tanggalAkhir !== '' && $tanggalMulai > $tanggalAkhir) {
    [$tanggalMulai, $tanggalAkhir] = [$tanggalAkhir, $tanggalMulai];
}

$statusValid = ['pending', 'terkirim', 'gagal'];

if (!in_array($status, $statusValid, true)) {
    $status = '';
}


// ==========================================================
// QUERY GABUNGAN RIWAYAT REMINDER DAN PENGUJIAN MANUAL
// ==========================================================


$sqlSumber = "
    SELECT
        l.id_log,
        l.id_ortu,
        l.tanggal,

        CONVERT(l.status USING utf8mb4)
            COLLATE utf8mb4_unicode_ci AS status,

        CONVERT(l.pesan_error USING utf8mb4)
            COLLATE utf8mb4_unicode_ci AS pesan_error,

        l.waktu_kirim,
        l.dibuat_pada,

        CONVERT(o.nama_ortu USING utf8mb4)
            COLLATE utf8mb4_unicode_ci AS nama_ortu,

        CONVERT(o.no_hp USING utf8mb4)
            COLLATE utf8mb4_unicode_ci AS nomor_whatsapp,

        _utf8mb4'Reminder Otomatis'
            COLLATE utf8mb4_unicode_ci AS jenis

    FROM log_reminder_whatsapp l
    INNER JOIN orang_tua o
        ON o.id_ortu = l.id_ortu

    UNION ALL

    SELECT
        l.id AS id_log,
        l.id_ortu,
        DATE(l.dibuat_pada) AS tanggal,

        CONVERT(l.status USING utf8mb4)
            COLLATE utf8mb4_unicode_ci AS status,

        CONVERT(l.pesan_error USING utf8mb4)
            COLLATE utf8mb4_unicode_ci AS pesan_error,

        l.waktu_kirim,
        l.dibuat_pada,

        CONVERT(o.nama_ortu USING utf8mb4)
            COLLATE utf8mb4_unicode_ci AS nama_ortu,

        CONVERT(l.nomor_tujuan USING utf8mb4)
            COLLATE utf8mb4_unicode_ci AS nomor_whatsapp,

        _utf8mb4'Pengujian Manual'
            COLLATE utf8mb4_unicode_ci AS jenis

    FROM log_uji_whatsapp l
    INNER JOIN orang_tua o
        ON o.id_ortu = l.id_ortu
";


// ==========================================================
// FILTER
// ==========================================================

$where = [];
$params = [];
$types = '';

if ($tanggalMulai !== '') {
    $where[] = 'x.tanggal >= ?';
    $params[] = $tanggalMulai;
    $types .= 's';
}

if ($tanggalAkhir !== '') {
    $where[] = 'x.tanggal <= ?';
    $params[] = $tanggalAkhir;
    $types .= 's';
}

if ($status !== '') {
    $where[] = 'x.status = ?';
    $params[] = $status;
    $types .= 's';
}

if ($cari !== '') {
    $where[] = '(x.nama_ortu LIKE ? OR x.nomor_whatsapp LIKE ?)';

    $keyword = '%' . $cari . '%';

    $params[] = $keyword;
    $params[] = $keyword;
    $types .= 'ss';
}

$sqlWhere = count($where) > 0
    ? 'WHERE ' . implode(' AND ', $where)
    : '';

// ==========================================================
// PAGINATION
// ==========================================================

$perHalaman = 20;
$halaman = max(1, (int)($_GET['halaman'] ?? 1));

// Hitung total seluruh riwayat
$sqlJumlah = "
    SELECT COUNT(*) AS total
    FROM ($sqlSumber) AS x
    $sqlWhere
";

$stmtJumlah = $conn->prepare($sqlJumlah);

if ($types !== '') {
    $stmtJumlah->bind_param($types, ...$params);
}

$stmtJumlah->execute();

$totalData = (int)$stmtJumlah->get_result()->fetch_assoc()['total'];

$totalHalaman = max(1, (int)ceil($totalData / $perHalaman));

if ($halaman > $totalHalaman) {
    $halaman = $totalHalaman;
}

$offset = ($halaman - 1) * $perHalaman;

// ==========================================================
// AMBIL DATA RIWAYAT
// ==========================================================

$sql = "
    SELECT x.*
    FROM ($sqlSumber) AS x
    $sqlWhere
    ORDER BY x.dibuat_pada DESC, x.id_log DESC
    LIMIT ? OFFSET ?
";

$stmt = $conn->prepare($sql);

$paramsData = $params;
$paramsData[] = $perHalaman;
$paramsData[] = $offset;

$typesData = $types . 'ii';

$stmt->bind_param($typesData, ...$paramsData);
$stmt->execute();

$resultRiwayat = $stmt->get_result();

$daftarRiwayat = [];

$jumlahTerkirim = 0;
$jumlahGagal = 0;
$jumlahPending = 0;

while ($item = $resultRiwayat->fetch_assoc()) {
    $daftarRiwayat[] = $item;

    if ($item['status'] === 'terkirim') {
        $jumlahTerkirim++;
    } elseif ($item['status'] === 'gagal') {
        $jumlahGagal++;
    } elseif ($item['status'] === 'pending') {
        $jumlahPending++;
    }
}

$riwayat = $daftarRiwayat;

function labelStatus($status)
{
    switch ($status) {
        case 'terkirim':
            return '<span class="badge bg-success">Terkirim</span>';

        case 'gagal':
            return '<span class="badge bg-danger">Gagal</span>';

        case 'pending':
            return '<span class="badge bg-warning text-dark">Pending</span>';

        default:
            return '<span class="badge bg-secondary">Tidak diketahui</span>';
    }
}

function formatTanggalIndonesia($tanggal)
{
    if (!$tanggal) {
        return '-';
    }

    $bulan = [
        1 => 'Januari',
        'Februari',
        'Maret',
        'April',
        'Mei',
        'Juni',
        'Juli',
        'Agustus',
        'September',
        'Oktober',
        'November',
        'Desember'
    ];

    $timestamp = strtotime($tanggal);

    return date('d', $timestamp) . ' ' .
        $bulan[(int) date('n', $timestamp)] . ' ' .
        date('Y', $timestamp);
}

function urlHalaman($nomor)
{
    $query = $_GET;
    $query['halaman'] = $nomor;

    return '?' . http_build_query($query);
}

include '../templates/header.php';

?>

<style>
    .wa-header {
        margin-bottom: 22px;
    }

    .wa-header h3 {
        font-weight: 700;
        color: #202633;
    }

    .filter-card {
        background: #f8fafc;
        border: 1px solid #e5e7eb;
        border-radius: 12px;
        padding: 18px;
        margin-bottom: 22px;
    }

    .filter-card label {
        font-size: 13px;
        font-weight: 600;
        color: #4b5563;
        margin-bottom: 6px;
    }

    .stat-card {
        border: 0;
        border-radius: 12px;
        box-shadow: 0 2px 10px rgba(0,0,0,.05);
        height: 100%;
    }

    .stat-label {
        color: #6b7280;
        font-size: 13px;
        margin-bottom: 5px;
    }

    .stat-number {
        font-size: 25px;
        font-weight: 700;
        line-height: 1.2;
    }

    .tabel-wa {
        font-size: 14px;
    }

    .tabel-wa thead th {
        background: #f1f4fb;
        color: #4b5563;
        font-size: 12px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .3px;
        white-space: nowrap;
        vertical-align: middle;
    }

    .tabel-wa td {
        vertical-align: middle;
    }

    .nama-ortu {
        font-weight: 600;
        color: #202633;
        min-width: 150px;
    }

    .nomor-wa {
        white-space: nowrap;
    }

    .pesan-error {
        max-width: 260px;
        min-width: 180px;
        color: #dc2626;
        font-size: 12px;
        overflow-wrap: anywhere;
    }

    .waktu-kirim {
        white-space: nowrap;
        font-size: 13px;
    }

    .info-jumlah {
        color: #6b7280;
        font-size: 13px;
    }

    @media(max-width: 768px) {
        .filter-card {
            padding: 14px;
        }

        .stat-number {
            font-size: 21px;
        }
    }
</style>

<?php include '../templates/navbar.php'; ?>

<div class="d-flex">

    <?php include '../templates/sidebar_admin.php'; ?>

    <div class="content flex-grow-1" style="min-width:0;">

        <div class="card shadow border-0">

            <div class="card-body">

                <div class="wa-header">
                    <h3 class="mb-1">
                        <i class="bi bi-whatsapp text-success"></i>
                        Riwayat WhatsApp
                    </h3>

                    <p class="text-muted mb-0">
                        Riwayat pengiriman pengingat jurnal harian kepada orang tua.
                    </p>
                </div>

                <!-- STATISTIK HALAMAN -->
                <div class="row g-3 mb-4">

                    <div class="col-md-4">
                        <div class="card stat-card">
                            <div class="card-body">
                                <div class="stat-label">Terkirim di halaman ini</div>
                                <div class="stat-number text-success">
                                    <?= $jumlahTerkirim ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="card stat-card">
                            <div class="card-body">
                                <div class="stat-label">Gagal di halaman ini</div>
                                <div class="stat-number text-danger">
                                    <?= $jumlahGagal ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="card stat-card">
                            <div class="card-body">
                                <div class="stat-label">Pending di halaman ini</div>
                                <div class="stat-number text-warning">
                                    <?= $jumlahPending ?>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>

                <!-- FILTER -->
                <div class="filter-card">

                    <form method="GET">

                        <div class="row g-3 align-items-end">

                            <div class="col-md-3">
                                <label for="tanggal_mulai">Tanggal Mulai</label>
                                <input
                                    type="date"
                                    name="tanggal_mulai"
                                    id="tanggal_mulai"
                                    class="form-control"
                                    value="<?= htmlspecialchars($tanggalMulai) ?>"
                                >
                            </div>

                            <div class="col-md-3">
                                <label for="tanggal_akhir">Tanggal Akhir</label>
                                <input
                                    type="date"
                                    name="tanggal_akhir"
                                    id="tanggal_akhir"
                                    class="form-control"
                                    value="<?= htmlspecialchars($tanggalAkhir) ?>"
                                >
                            </div>

                            <div class="col-md-2">
                                <label for="status">Status</label>
                                <select name="status" id="status" class="form-select">
                                    <option value="">Semua Status</option>
                                    <option value="terkirim" <?= $status === 'terkirim' ? 'selected' : '' ?>>
                                        Terkirim
                                    </option>
                                    <option value="gagal" <?= $status === 'gagal' ? 'selected' : '' ?>>
                                        Gagal
                                    </option>
                                    <option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>>
                                        Pending
                                    </option>
                                </select>
                            </div>

                            <div class="col-md-3">
                                <label for="cari">Cari Orang Tua</label>
                                <input
                                    type="text"
                                    name="cari"
                                    id="cari"
                                    class="form-control"
                                    placeholder="Nama atau nomor HP"
                                    value="<?= htmlspecialchars($cari) ?>"
                                >
                            </div>

                            <div class="col-md-1 d-grid">
                                <button type="submit" class="btn btn-primary">
                                    <i class="bi bi-search"></i>
                                </button>
                            </div>

                            <div class="col-12">
                                <a href="riwayat_whatsapp.php" class="btn btn-sm btn-outline-secondary">
                                    <i class="bi bi-arrow-counterclockwise"></i>
                                    Reset Filter
                                </a>
                            </div>

                        </div>

                    </form>

                </div>

                <!-- TABEL -->
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">

                    <div class="info-jumlah">
                        Total <strong><?= number_format($totalData, 0, ',', '.') ?></strong> riwayat ditemukan.
                    </div>

                    <div class="info-jumlah">
                        Halaman <?= $halaman ?> dari <?= $totalHalaman ?>
                    </div>

                </div>

                <div class="table-responsive">

                    <table class="table table-bordered table-hover align-middle tabel-wa">

                        <thead>
                            <tr>
                                <th class="text-center" style="width:55px">No</th>
                                <th>Tanggal</th>
                                <th>Jenis Riwayat</th>
                                <th>Nama Orang Tua</th>
                                <th>Nomor WhatsApp</th>
                                <th class="text-center">Status</th>
                                <th>Waktu Pengiriman</th>
                                <th>Pesan Error</th>
                            </tr>
                        </thead>

                       
                        <tbody>

                            <?php if ($totalData === 0) : ?>

                                <tr>
                                    <td colspan="8" class="text-center text-muted py-5">
                                        <i class="bi bi-inbox fs-2 d-block mb-2"></i>
                                        Belum ada riwayat WhatsApp.
                                    </td>
                                </tr>

                            <?php else : ?>

                                <?php $no = $offset + 1; ?>

                                <?php foreach ($riwayat as $row) : ?>

                                    <tr>
                                        <td class="text-center">
                                            <?= $no++ ?>
                                        </td>

                                        <td class="text-nowrap">
                                            <?= htmlspecialchars(formatTanggalIndonesia($row['tanggal'])) ?>
                                        </td>

                                        <td>
                                            <?php if ($row['jenis'] === 'Pengujian Manual') : ?>
                                                <span class="badge bg-primary">
                                                    Pengujian Manual
                                                </span>
                                            <?php else : ?>
                                                <span class="badge bg-info text-dark">
                                                    Reminder Otomatis
                                                </span>
                                            <?php endif; ?>
                                        </td>

                                        <td class="nama-ortu">
                                            <?= htmlspecialchars($row['nama_ortu'] ?? '-') ?>
                                        </td>

                                        <td class="nomor-wa">
                                            <?= htmlspecialchars($row['nomor_whatsapp'] ?? '-') ?>
                                        </td>

                                        <td class="text-center">
                                            <?= labelStatus($row['status']) ?>
                                        </td>

                                        <td class="waktu-kirim">
                                            <?php if (!empty($row['waktu_kirim'])) : ?>
                                                <?= htmlspecialchars(date(
                                                    'd-m-Y H:i:s',
                                                    strtotime($row['waktu_kirim'])
                                                )) ?>
                                            <?php else : ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>

                                        <td>
                                            <?php if (
                                                $row['status'] === 'gagal' &&
                                                !empty($row['pesan_error'])
                                            ) : ?>

                                                <div class="pesan-error"
                                                    title="<?= htmlspecialchars($row['pesan_error']) ?>">
                                                    <?= htmlspecialchars($row['pesan_error']) ?>
                                                </div>

                                            <?php else : ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>

                                <?php endforeach; ?>

                            <?php endif; ?>

                        </tbody>


                    </table>

                </div>

                <!-- PAGINATION -->
                <?php if ($totalHalaman > 1) : ?>

                    <nav class="mt-4">

                        <ul class="pagination justify-content-center flex-wrap">

                            <li class="page-item <?= $halaman <= 1 ? 'disabled' : '' ?>">
                                <a class="page-link" href="<?= htmlspecialchars(urlHalaman(max(1, $halaman - 1))) ?>">
                                    Sebelumnya
                                </a>
                            </li>

                            <?php
                            $awal = max(1, $halaman - 2);
                            $akhir = min($totalHalaman, $halaman + 2);
                            ?>

                            <?php for ($i = $awal; $i <= $akhir; $i++) : ?>

                                <li class="page-item <?= $i === $halaman ? 'active' : '' ?>">
                                    <a class="page-link" href="<?= htmlspecialchars(urlHalaman($i)) ?>">
                                        <?= $i ?>
                                    </a>
                                </li>

                            <?php endfor; ?>

                            <li class="page-item <?= $halaman >= $totalHalaman ? 'disabled' : '' ?>">
                                <a class="page-link" href="<?= htmlspecialchars(urlHalaman(min($totalHalaman, $halaman + 1))) ?>">
                                    Berikutnya
                                </a>
                            </li>

                        </ul>

                    </nav>

                <?php endif; ?>

            </div>

        </div>

    </div>

</div>

<?php include '../templates/footer.php'; ?>
