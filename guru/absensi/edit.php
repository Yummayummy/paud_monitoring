<?php
include '../../config/auth.php';
include '../../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/* ==========================
   VALIDASI ID
========================== */

$id = $_GET['id'] ?? '';

if (!ctype_digit((string) $id)) {
    echo "ID tidak valid!";
    exit;
}

/* ==========================
   AMBIL DATA (prepared statement)
========================== */

$stmt = mysqli_prepare($conn, "
    SELECT absensi.*, siswa.nama_siswa
    FROM absensi
    LEFT JOIN siswa ON absensi.id_siswa = siswa.id_siswa
    WHERE absensi.id_absensi = ?
");
mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$data = mysqli_fetch_assoc($result);

if (!$data) {
    include '../../templates/header.php';
    ?>
    <div class="content" style="padding:25px;">
        <div class="alert alert-danger">
            Data absensi tidak ditemukan.
        </div>
        <a href="index.php" class="btn btn-secondary">Kembali</a>
    </div>
    <?php
    include '../../templates/footer.php';
    exit;
}

include '../../templates/header.php';
?>

<style>

.content{
    background:#f5f6fa;
    min-height:100vh;
    padding:25px;
}

.form-card{
    max-width:600px;
    margin:0 auto;
    border:none;
    border-radius:16px;
    box-shadow:0 4px 14px rgba(0,0,0,.06);
}

.page-subtitle{
    color:#8a92a6;
    font-size:14px;
    letter-spacing:.3px;
    text-transform:uppercase;
    margin-bottom:4px;
}

.page-title{
    font-weight:700;
    color:#1e2129;
    margin-bottom:24px;
}

.form-label{
    font-weight:600;
    font-size:13px;
    color:#4b5163;
    margin-bottom:6px;
}

.form-control,
.form-select{
    border-radius:10px;
}

.info-box{
    background:#f8f9fc;
    border-radius:10px;
    padding:14px 18px;
    margin-bottom:20px;
}

.info-box .label{
    font-size:12px;
    color:#8a92a6;
    text-transform:uppercase;
    letter-spacing:.3px;
}

.info-box .value{
    font-weight:600;
    color:#1e2129;
}

.btn-primary{
    border-radius:10px;
    font-weight:600;
    padding:10px 22px;
}

.btn-secondary{
    border-radius:10px;
    font-weight:600;
    padding:10px 22px;
}

</style>

<div class="content">

<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div>
        <div class="page-subtitle">Kelola Absensi</div>
        <h2 class="page-title">Edit Data Absensi</h2>
    </div>

    <a href="index.php" class="btn btn-back">
        &larr; Kembali
    </a>
</div>


<div class="info-box d-flex justify-content-between flex-wrap gap-2">
    <div>
        <div class="label">Nama Siswa</div>
        <div class="value"><?= htmlspecialchars($data['nama_siswa'] ?? '-'); ?></div>
    </div>
    <div>
        <div class="label">Tanggal</div>
        <div class="value">
            <?php
            if (!empty($data['tanggal']) && $data['tanggal'] !== '0000-00-00') {
                echo date('d M Y', strtotime($data['tanggal']));
            } else {
                echo '-';
            }
            ?>
        </div>
    </div>
</div>

<form action="proses_edit.php" method="POST">

    <input type="hidden"
    name="csrf_token"
    value="<?= htmlspecialchars($_SESSION['csrf_token']); ?>">

    <div class="mb-3">
        <label class="form-label">Status Kehadiran</label>

        <select name="status_kehadiran" class="form-select" required>

            <option value="hadir" <?= $data['status_kehadiran'] == 'hadir' ? 'selected' : ''; ?>>
                Hadir
            </option>

            <option value="izin" <?= $data['status_kehadiran'] == 'izin' ? 'selected' : ''; ?>>
                Izin
            </option>

            <option value="sakit"
                <?= $data['status_kehadiran'] == 'sakit' ? 'selected' : ''; ?>>
                Sakit
            </option>

            <option value="alpha" <?= $data['status_kehadiran'] == 'alpha' ? 'selected' : ''; ?>>
                Alpha
            </option>

        </select>
    </div>

    <div class="mb-4">
        <label class="form-label">Keterangan</label>
        <textarea
            name="keterangan"
            class="form-control"
            rows="3"
            placeholder="Opsional, mis. sakit / acara keluarga"><?= htmlspecialchars($data['keterangan'] ?? ''); ?></textarea>
    </div>

    <div class="d-flex gap-2">
        <button type="submit" class="btn btn-primary">
            Simpan Perubahan
        </button>

        <a href="index.php" class="btn btn-secondary">
            Batal
        </a>
    </div>

</form>

</div>
</div>

</div>

<?php include '../../templates/footer.php'; ?>