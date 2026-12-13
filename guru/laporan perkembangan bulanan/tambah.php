
<?php

include '../../config/auth.php';
include '../../config/database.php';

// CSRF Token
if (empty($_SESSION['csrf_laporan_bulanan'])) {
    $_SESSION['csrf_laporan_bulanan'] = bin2hex(random_bytes(32));
}

// ==========================================
// DATA SISWA
// ==========================================

$idSiswaPilih = (int) ($_GET['id_siswa'] ?? 0);
$namaSiswaPilih = '';

if ($idSiswaPilih > 0) {
    $stSiswa = mysqli_prepare(
        $conn,
        "SELECT nama_siswa FROM siswa WHERE id_siswa = ? LIMIT 1"
    );

    mysqli_stmt_bind_param($stSiswa, 'i', $idSiswaPilih);
    mysqli_stmt_execute($stSiswa);

    $rowSiswa = mysqli_fetch_assoc(mysqli_stmt_get_result($stSiswa));

    mysqli_stmt_close($stSiswa);

    $namaSiswaPilih = (string) ($rowSiswa['nama_siswa'] ?? '');
}

// Kembali jika siswa tidak ditemukan
if ($namaSiswaPilih === '') {
    header('Location: index.php');
    exit;
}

include '../../templates/header.php';

// ==========================================
// DATA BULAN DAN TAHUN
// ==========================================

$tahunSekarang = (int) date('Y');

$daftarNamaBulan = [
    1  => 'Januari',
    2  => 'Februari',
    3  => 'Maret',
    4  => 'April',
    5  => 'Mei',
    6  => 'Juni',
    7  => 'Juli',
    8  => 'Agustus',
    9  => 'September',
    10 => 'Oktober',
    11 => 'November',
    12 => 'Desember'
];

// ==========================================
// PENGISIAN OTOMATIS DARI LINK TAMBAH DATA
// ==========================================

$bulanPilih = 0;
$tahunPilih = $tahunSekarang;
$semesterPilih = '';

$ymGet = is_string($_GET['bulan'] ?? null) ? $_GET['bulan'] : '';

if (
    preg_match('/^(\d{4})-(\d{2})$/', $ymGet, $m) &&
    isset($daftarNamaBulan[(int) $m[2]])
) {
    $bulanPilih = (int) $m[2];
    $tahunPilih = (int) $m[1];

    $semesterPilih = ($bulanPilih <= 6)
        ? 'Semester 1'
        : 'Semester 2';
}

// Rentang tahun dropdown
$tahunMulai = min($tahunSekarang - 5, $tahunPilih);
$tahunAkhir = max($tahunSekarang + 1, $tahunPilih);

// ==========================================
// DATA ASPEK PERKEMBANGAN
// ==========================================

$daftarAspekForm = [
    'kognitif' => [
        'Kognitif',
        'bi-lightbulb',
        '#2563eb',
        '#e0ecff'
    ],
    'motorik' => [
        'Motorik',
        'bi-person-walking',
        '#ea580c',
        '#ffe9d6'
    ],
    'sosial emosional' => [
        'Sosial Emosional',
        'bi-emoji-smile',
        '#db2777',
        '#fde2ef'
    ],
    'agama' => [
        'Agama',
        'bi-stars',
        '#0d9488',
        '#d5f5f0'
    ]
];

// ==========================================
// DATA CAPAIAN PERKEMBANGAN
// ==========================================

$daftarCapaianForm = [
    'BSB' => [
        'Berkembang Sangat Baik',
        'btn-outline-success'
    ],
    'BSH' => [
        'Berkembang Sesuai Harapan',
        'btn-outline-primary'
    ],
    'MB' => [
        'Mulai Berkembang',
        'btn-outline-warning'
    ],
    'BB' => [
        'Belum Berkembang',
        'btn-outline-danger'
    ]
];

?>

<?php include '../../templates/navbar.php'; ?>

<style>
    .aspek-box {
        border: 1px solid #dfe3ea;
        border-radius: 14px;
        overflow: hidden;
        background: #fff;
        height: 100%;
    }

    .aspek-judul {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 10px 14px;
        font-weight: 700;
        font-size: 16px;
    }

    .aspek-ikon {
        width: 32px;
        height: 32px;
        border-radius: 10px;
        background: #fff;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .aspek-isi {
        padding: 12px 14px 14px;
    }

    .legend-capaian {
        display: flex;
        flex-wrap: wrap;
        gap: 4px 16px;
        font-size: 13px;
        color: #6b7280;
    }
</style>

<div class="d-flex">

    <?php include '../../guru/sidebar_guru.php'; ?>

    <div class="content">

        <div class="card shadow border-0">

            <div class="card-body">

                <h3 class="mb-1">
                    Tambah Laporan Perkembangan Anak
                </h3>

                <p class="text-secondary mb-4">
                    Isi seluruh aspek perkembangan anak sekaligus dalam satu form.
                </p>

                <form action="proses_tambah.php" method="POST">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars($_SESSION['csrf_laporan_bulanan']); ?>"
                    >

                    <input
                        type="hidden"
                        name="id_siswa"
                        value="<?= (int) $idSiswaPilih; ?>"
                    >

                    <!-- Nama Siswa -->
                    <div class="mb-3">

                        <label class="form-label">Nama Siswa</label>

                        <input
                            type="text"
                            id="nama_siswa"
                            class="form-control"
                            value="<?= htmlspecialchars($namaSiswaPilih); ?>"
                            readonly
                        >

                    </div>

                    <!-- Semester -->
                    <div class="mb-3">

                        <label class="form-label">Semester</label>

                        <select name="semester" class="form-control" required>

                            <option value="">-- Pilih Semester --</option>

                            <option
                                value="Semester 1"
                                <?= ($semesterPilih === 'Semester 1') ? 'selected' : ''; ?>
                            >
                                Semester 1
                            </option>

                            <option
                                value="Semester 2"
                                <?= ($semesterPilih === 'Semester 2') ? 'selected' : ''; ?>
                            >
                                Semester 2
                            </option>

                        </select>

                    </div>

                    <!-- Bulan dan Tahun -->
                    <div class="row">

                        <div class="col-md-6 mb-3">

                            <label class="form-label">Bulan</label>

                            <select name="bulan" class="form-control" required>

                                <option value="">-- Pilih Bulan --</option>

                                <?php foreach ($daftarNamaBulan as $no => $namaB) : ?>

                                    <option
                                        value="<?= htmlspecialchars($namaB); ?>"
                                        <?= ($no === $bulanPilih) ? 'selected' : ''; ?>
                                    >
                                        <?= htmlspecialchars($namaB); ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="col-md-6 mb-3">

                            <label class="form-label">Tahun</label>

                            <select name="tahun" class="form-control" required>

                                <?php for ($t = $tahunAkhir; $t >= $tahunMulai; $t--) : ?>

                                    <option
                                        value="<?= $t; ?>"
                                        <?= ($t === $tahunPilih) ? 'selected' : ''; ?>
                                    >
                                        <?= $t; ?>
                                    </option>

                                <?php endfor; ?>

                            </select>

                        </div>

                    </div>

                    <!-- Berat dan Tinggi Badan -->
                    <div class="row">

                        <div class="col-md-6 mb-3">

                            <label class="form-label">Berat Badan (kg)</label>

                            <input
                                type="number"
                                step="0.01"
                                name="berat_badan"
                                class="form-control"
                            >

                        </div>

                        <div class="col-md-6 mb-3">

                            <label class="form-label">Tinggi Badan (cm)</label>

                            <input
                                type="number"
                                step="0.01"
                                name="tinggi_badan"
                                class="form-control"
                            >

                        </div>

                    </div>

                    <hr class="my-4">

                    <!-- Aspek Perkembangan -->
                    <h5 class="mb-1">Aspek Perkembangan</h5>

                    <div class="legend-capaian mb-3">

                        <?php foreach ($daftarCapaianForm as $kode => $info) : ?>

                            <span>
                                <strong><?= $kode; ?></strong>
                                = <?= htmlspecialchars($info[0]); ?>
                            </span>

                        <?php endforeach; ?>

                    </div>

                    <div class="row g-3 mb-4">

                        <?php foreach ($daftarAspekForm as $aspek => $info) : ?>

                            <?php
                                $slug = str_replace(' ', '_', $aspek);
                            ?>

                            <div class="col-md-6">

                                <div class="aspek-box">

                                    <!-- Judul Aspek -->
                                    <div
                                        class="aspek-judul"
                                        style="background: <?= $info[3]; ?>; color: <?= $info[2]; ?>;"
                                    >

                                        <span class="aspek-ikon">
                                            <i class="bi <?= $info[1]; ?>"></i>
                                        </span>

                                        <?= htmlspecialchars($info[0]); ?>

                                    </div>

                                    <div class="aspek-isi">

                                        <!-- Pilihan Capaian -->
                                        <label class="form-label">Capaian</label>

                                        <div class="btn-group w-100 mb-3" role="group">

                                            <?php foreach ($daftarCapaianForm as $kode => $c) : ?>

                                                <input
                                                    type="radio"
                                                    class="btn-check"
                                                    name="capaian[<?= $slug; ?>]"
                                                    id="cap_<?= $slug; ?>_<?= $kode; ?>"
                                                    value="<?= $kode; ?>"
                                                    required
                                                >

                                                <label
                                                    class="btn <?= $c[1]; ?>"
                                                    for="cap_<?= $slug; ?>_<?= $kode; ?>"
                                                    title="<?= htmlspecialchars($c[0]); ?>"
                                                >
                                                    <?= $kode; ?>
                                                </label>

                                            <?php endforeach; ?>

                                        </div>

                                        <!-- Catatan Guru -->
                                        <label class="form-label">Catatan Guru</label>

                                        <textarea
                                            name="catatan[<?= $slug; ?>]"
                                            class="form-control"
                                            rows="3"
                                            placeholder="Catatan untuk aspek <?= htmlspecialchars($info[0]); ?> (opsional)"
                                        ></textarea>

                                    </div>

                                </div>

                            </div>

                        <?php endforeach; ?>

                    </div>

                    <!-- Tombol -->
                    <button type="submit" class="btn btn-primary">
                        Simpan Semua Aspek
                    </button>

                    <a href="index.php" class="btn btn-secondary">
                        Kembali
                    </a>

                </form>

            </div>

        </div>

    </div>

</div>

<?php include '../../templates/footer.php'; ?>
