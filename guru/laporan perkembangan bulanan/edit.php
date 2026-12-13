<?php

include '../../config/auth.php';
include '../../config/database.php';

if (empty($_SESSION['csrf_laporan_bulanan'])) {
    $_SESSION['csrf_laporan_bulanan'] = bin2hex(random_bytes(32));
}

$daftarNamaBulan = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
];

// ==========================================
// PARAMETER: edit.php?id_siswa=1&bulan=2026-10
// ==========================================

$idSiswa = (int) ($_GET['id_siswa'] ?? 0);
$ym = is_string($_GET['bulan'] ?? null) ? $_GET['bulan'] : '';

if (
    $idSiswa <= 0 ||
    !preg_match('/^(\d{4})-(\d{2})$/', $ym, $m) ||
    !isset($daftarNamaBulan[(int) $m[2]])
) {
    header('Location: index.php');
    exit;
}

$tahunPilih = (int) $m[1];
$bulanPilih = (int) $m[2];
$namaBulan  = $daftarNamaBulan[$bulanPilih];

// ==========================================
// DATA SISWA
// ==========================================

$st = mysqli_prepare($conn, "SELECT nama_siswa FROM siswa WHERE id_siswa = ? LIMIT 1");
mysqli_stmt_bind_param($st, 'i', $idSiswa);
mysqli_stmt_execute($st);
$siswa = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
mysqli_stmt_close($st);

if (!$siswa) {
    header('Location: index.php');
    exit;
}

// ==========================================
// DATA LAPORAN YANG SUDAH ADA
// ==========================================

// Cocokkan periode dengan cara yang sama seperti index.php (bulan berisi tanggal)
$st = mysqli_prepare(
    $conn,
    "SELECT * FROM laporan_perkembangan
     WHERE id_siswa = ? AND DATE_FORMAT(bulan, '%Y-%m') = ?
     ORDER BY id_laporan ASC"
);
mysqli_stmt_bind_param($st, 'is', $idSiswa, $ym);
mysqli_stmt_execute($st);
$hasil = mysqli_stmt_get_result($st);

$dataAspek = [];
$semesterPilih = '';
$berat = '';
$tinggi = '';

while ($row = mysqli_fetch_assoc($hasil)) {
    $slug = str_replace(' ', '_', strtolower(trim($row['aspek_perkembangan'])));
    $dataAspek[$slug] = $row;

    $semesterPilih = $row['semester'];
    $berat  = $row['berat_badan'] ?? $berat;
    $tinggi = $row['tinggi_badan'] ?? $tinggi;
}

mysqli_stmt_close($st);

// Belum ada data: arahkan ke form tambah
if (!$dataAspek) {
    header('Location: tambah.php?id_siswa=' . $idSiswa . '&bulan=' . urlencode($ym));
    exit;
}

$tahunSekarang = (int) date('Y');
$tahunMulai = min($tahunSekarang - 5, $tahunPilih);
$tahunAkhir = max($tahunSekarang + 1, $tahunPilih);

$daftarAspekForm = [
    'kognitif'         => ['Kognitif', 'bi-lightbulb', '#2563eb', '#e0ecff'],
    'motorik'          => ['Motorik', 'bi-person-walking', '#ea580c', '#ffe9d6'],
    'sosial emosional' => ['Sosial Emosional', 'bi-emoji-smile', '#db2777', '#fde2ef'],
    'agama'            => ['Agama', 'bi-stars', '#0d9488', '#d5f5f0']
];

$daftarCapaianForm = [
    'BSB' => ['Berkembang Sangat Baik', 'btn-outline-success'],
    'BSH' => ['Berkembang Sesuai Harapan', 'btn-outline-primary'],
    'MB'  => ['Mulai Berkembang', 'btn-outline-warning'],
    'BB'  => ['Belum Berkembang', 'btn-outline-danger']
];

$status = is_string($_GET['status'] ?? null) ? $_GET['status'] : '';

include '../../templates/header.php';
include '../../templates/navbar.php';
?>

<style>
    .aspek-box { border: 1px solid #dfe3ea; border-radius: 14px; overflow: hidden; background: #fff; height: 100%; }
    .aspek-judul { display: flex; align-items: center; gap: 10px; padding: 10px 14px; font-weight: 700; font-size: 16px; }
    .aspek-ikon { width: 32px; height: 32px; border-radius: 10px; background: #fff; display: flex; align-items: center; justify-content: center; }
    .aspek-isi { padding: 12px 14px 14px; }
    .legend-capaian { display: flex; flex-wrap: wrap; gap: 4px 16px; font-size: 13px; color: #6b7280; }
</style>

<div class="d-flex">

    <?php include '../../guru/sidebar_guru.php'; ?>

    <div class="content">
        <div class="card shadow border-0">
            <div class="card-body">

                <h3 class="mb-1">Edit Laporan Perkembangan Anak</h3>
                <p class="text-secondary mb-4">
                    Data <?= htmlspecialchars($namaBulan . ' ' . $tahunPilih); ?> sudah terisi. Ubah bagian yang perlu saja.
                </p>

                <?php if ($status === 'sukses') : ?>
                    <div class="alert alert-success">Perubahan berhasil disimpan.</div>
                <?php elseif ($status === 'bentrok') : ?>
                    <div class="alert alert-warning">Siswa ini sudah punya laporan pada bulan dan tahun tujuan. Pilih periode lain.</div>
                <?php elseif ($status === 'gagal') : ?>
                    <div class="alert alert-danger">Perubahan gagal disimpan. Periksa isian lalu coba lagi.</div>
                <?php endif; ?>

                <form action="proses_edit.php" method="POST">

                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_laporan_bulanan']); ?>">
                    <input type="hidden" name="id_siswa" value="<?= $idSiswa; ?>">
                    <input type="hidden" name="periode_lama" value="<?= htmlspecialchars($ym); ?>">

                    <div class="mb-3">
                        <label class="form-label">Nama Siswa</label>
                        <input type="text" class="form-control" value="<?= htmlspecialchars($siswa['nama_siswa']); ?>" readonly>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Semester</label>
                        <select name="semester" class="form-control" required>
                            <option value="">-- Pilih Semester --</option>
                            <?php foreach (['Semester 1', 'Semester 2'] as $s) : ?>
                                <option value="<?= $s; ?>" <?= $s === $semesterPilih ? 'selected' : ''; ?>><?= $s; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Bulan</label>
                            <select name="bulan" class="form-control" required>
                                <?php foreach ($daftarNamaBulan as $no => $nama) : ?>
                                    <option value="<?= $nama; ?>" <?= $no === $bulanPilih ? 'selected' : ''; ?>><?= $nama; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Tahun</label>
                            <select name="tahun" class="form-control" required>
                                <?php for ($t = $tahunAkhir; $t >= $tahunMulai; $t--) : ?>
                                    <option value="<?= $t; ?>" <?= $t === $tahunPilih ? 'selected' : ''; ?>><?= $t; ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Berat Badan (kg)</label>
                            <input type="number" step="0.01" min="0" name="berat_badan" class="form-control" value="<?= htmlspecialchars((string) $berat); ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Tinggi Badan (cm)</label>
                            <input type="number" step="0.01" min="0" name="tinggi_badan" class="form-control" value="<?= htmlspecialchars((string) $tinggi); ?>">
                        </div>
                    </div>

                    <hr class="my-4">

                    <h5 class="mb-1">Aspek Perkembangan</h5>
                    <div class="legend-capaian mb-3">
                        <?php foreach ($daftarCapaianForm as $kode => $info) : ?>
                            <span><strong><?= $kode; ?></strong> = <?= $info[0]; ?></span>
                        <?php endforeach; ?>
                    </div>

                    <div class="row g-3 mb-4">
                        <?php foreach ($daftarAspekForm as $aspek => $info) : ?>
                            <?php
                                $slug = str_replace(' ', '_', $aspek);
                                $capaianAda = $dataAspek[$slug]['capaian'] ?? '';
                                $catatanAda = $dataAspek[$slug]['catatan_guru'] ?? '';
                            ?>
                            <div class="col-md-6">
                                <div class="aspek-box">
                                    <div class="aspek-judul" style="background: <?= $info[3]; ?>; color: <?= $info[2]; ?>;">
                                        <span class="aspek-ikon"><i class="bi <?= $info[1]; ?>"></i></span>
                                        <?= $info[0]; ?>
                                    </div>
                                    <div class="aspek-isi">
                                        <label class="form-label">Capaian</label>
                                        <div class="btn-group w-100 mb-3" role="group">
                                            <?php foreach ($daftarCapaianForm as $kode => $c) : ?>
                                                <input
                                                    type="radio"
                                                    class="btn-check"
                                                    name="capaian[<?= $slug; ?>]"
                                                    id="cap_<?= $slug; ?>_<?= $kode; ?>"
                                                    value="<?= $kode; ?>"
                                                    <?= $capaianAda === $kode ? 'checked' : ''; ?>
                                                    required
                                                >
                                                <label class="btn <?= $c[1]; ?>" for="cap_<?= $slug; ?>_<?= $kode; ?>" title="<?= $c[0]; ?>"><?= $kode; ?></label>
                                            <?php endforeach; ?>
                                        </div>

                                        <label class="form-label">Catatan Guru</label>
                                        <textarea name="catatan[<?= $slug; ?>]" class="form-control" rows="3" placeholder="Catatan untuk aspek <?= $info[0]; ?> (opsional)"><?= htmlspecialchars((string) $catatanAda); ?></textarea>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                    <a href="index.php" class="btn btn-secondary">Kembali</a>

                </form>

            </div>
        </div>
    </div>
</div>

<?php include '../../templates/footer.php'; ?>