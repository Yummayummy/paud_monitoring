<?php

include '../../config/auth.php';
include '../../config/database.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// Pastikan pengaturan Ramadan tersedia
mysqli_query($conn, "
    INSERT IGNORE INTO pengaturan_fitur
        (nama_fitur, status_aktif)
    VALUES
        ('ramadan', 0)
");

// Ambil status fitur Ramadan
$stmt = mysqli_prepare($conn, "
    SELECT status_aktif
    FROM pengaturan_fitur
    WHERE nama_fitur = 'ramadan'
    LIMIT 1
");

mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);
$pengaturan = mysqli_fetch_assoc($result);

$ramadanAktif = (int) $pengaturan['status_aktif'];

// Token keamanan form
if (empty($_SESSION['csrf_ramadan'])) {
    $_SESSION['csrf_ramadan'] = bin2hex(random_bytes(32));
}

// Notifikasi
$pesan = $_SESSION['pesan_ramadan'] ?? '';
unset($_SESSION['pesan_ramadan']);

include '../../templates/header.php';

?>

<?php include '../../templates/navbar.php'; ?>

<div class="d-flex">

    <?php include '../../templates/sidebar_admin.php'; ?>

    <div class="content">

        <div class="mb-4">
            <h3 class="fw-bold">Pengaturan Aktivitas Ramadhan</h3>

            <p class="text-muted">
                Kelola ketersediaan fitur jurnal kegiatan Ramadan
                untuk orang tua siswa.
            </p>
        </div>

        <?php if ($pesan): ?>
            <div class="alert alert-info alert-dismissible fade show">
                <?= htmlspecialchars($pesan); ?>

                <button type="button"
                        class="btn-close"
                        data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="card">

            <div class="card-body p-4">

                <div class="d-flex align-items-center mb-4">

                    <div class="stat-icon me-3 mb-0">
                        <i class="bi bi-moon-stars"></i>
                    </div>

                    <div>
                        <h5 class="fw-bold mb-1">
                            Fitur Jurnal Ramadan
                        </h5>

                        <p class="text-muted mb-0">
                            Pengaturan pencatatan puasa dan membaca Al-Qur'an.
                        </p>
                    </div>

                </div>

                <hr>

                <div class="mb-4">

                    <label class="form-label fw-semibold">
                        Status Fitur
                    </label>

                    <div>
                        <?php if ($ramadanAktif): ?>

                            <span class="badge bg-success px-3 py-2">
                                <i class="bi bi-check-circle"></i>
                                Aktif
                            </span>

                        <?php else: ?>

                            <span class="badge bg-secondary px-3 py-2">
                                <i class="bi bi-pause-circle"></i>
                                Nonaktif
                            </span>

                        <?php endif; ?>
                    </div>

                </div>

                <form action="proses_simpan.php" method="POST">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= htmlspecialchars($_SESSION['csrf_ramadan']); ?>">

                    <div class="mb-4">

                        <label for="status_aktif" class="form-label fw-semibold">
                            Aktifkan Fitur Ramadan
                        </label>

                        <select name="status_aktif"
                                id="status_aktif"
                                class="form-select"
                                required>

                            <option value="1"
                                <?= $ramadanAktif === 1 ? 'selected' : ''; ?>>
                                Aktif
                            </option>

                            <option value="0"
                                <?= $ramadanAktif === 0 ? 'selected' : ''; ?>>
                                Nonaktif
                            </option>

                        </select>

                        <small class="text-muted">
                            Jika aktif, form Ramadan akan ditampilkan
                            pada halaman tambah jurnal orang tua.
                        </small>

                    </div>

                    <div class="alert alert-warning">

                        <i class="bi bi-info-circle"></i>

                        Menonaktifkan fitur hanya menyembunyikan form Ramadan
                        dari orang tua. Data Ramadan yang sudah tersimpan
                        tidak akan dihapus.

                    </div>

                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-save"></i>
                        Simpan Pengaturan
                    </button>

                </form>

            </div>

        </div>

    </div>

</div>

<?php include '../../templates/footer.php'; ?>