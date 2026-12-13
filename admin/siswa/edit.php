<?php

include '../../config/auth.php';
include '../../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_siswa'])) {
    $_SESSION['csrf_siswa'] = bin2hex(random_bytes(32));
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    header('Location: index.php');
    exit;
}

// Ambil data siswa (beserta nama orang tua yang terhubung, hanya untuk ditampilkan)
$st = mysqli_prepare($conn, "
    SELECT
        s.id_siswa,
        s.id_ortu,
        s.nama_siswa,
        s.nis,
        s.tempat_lahir,
        s.tanggal_lahir,
        s.jenis_kelamin,
        s.tahun_masuk,
        s.status_siswa,
        s.tahun_lulus,
        o.nama_ortu,
        o.jenis_kelamin AS jk_ortu
    FROM siswa s
    LEFT JOIN orang_tua o ON o.id_ortu = s.id_ortu
    WHERE s.id_siswa = ?
");

mysqli_stmt_bind_param($st, 'i', $id);
mysqli_stmt_execute($st);

$s = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
mysqli_stmt_close($st);

if (!$s) {
    header('Location: index.php?msg=tidak_ditemukan');
    exit;
}

// Peran orang tua (Ayah / Ibu) dari jenis kelamin
$jkOrtu = strtolower(trim((string) ($s['jk_ortu'] ?? '')));
$peranOrtu = in_array($jkOrtu, ['l', 'laki-laki', 'pria'], true) ? 'Ayah'
           : (in_array($jkOrtu, ['p', 'perempuan', 'wanita'], true) ? 'Ibu' : '');

$infoOrtu = !empty($s['nama_ortu'])
    ? $s['nama_ortu'] . ($peranOrtu ? ' (' . $peranOrtu . ')' : '')
    : 'Belum terhubung';

// Status saat ini (default Aktif)
$statusSekarang = ($s['status_siswa'] ?? '') === 'Lulus' ? 'Lulus' : 'Aktif';

$errors = [
    'kosong'  => 'Nama siswa, NIS, dan jenis kelamin wajib diisi.',
    'nis'     => 'NIS sudah dipakai siswa lain.',
    'tahun'   => 'Tahun lulus tidak boleh lebih kecil dari tahun masuk.',
    'rentang' => 'Tahun harus berada di antara 2014 dan 2100.',
    'gagal'   => 'Data gagal disimpan, silakan coba lagi.',
    'csrf'    => 'Sesi formulir tidak valid. Muat ulang halaman.'
];

$error = $errors[$_GET['error'] ?? ''] ?? '';

include '../../templates/header.php';

?>

<?php include '../../templates/navbar.php'; ?>

<div class="d-flex">

    <?php include '../../templates/sidebar_admin.php'; ?>

    <div class="content">

        <div class="card shadow border-0">
            <div class="card-body">

                <h3 class="mb-4">Edit Siswa</h3>

                <?php if ($error): ?>
                    <div class="alert alert-danger">
                        <?= htmlspecialchars($error) ?>
                    </div>
                <?php endif; ?>

                <form action="proses_edit.php" method="POST" autocomplete="off">

                    <input type="hidden" name="id_siswa"
                           value="<?= (int)$s['id_siswa'] ?>">

                    <input type="hidden" name="csrf_token"
                           value="<?= htmlspecialchars($_SESSION['csrf_siswa'], ENT_QUOTES, 'UTF-8') ?>">

                    <div class="mb-3">
                        <label>Nama Siswa</label>
                        <input type="text" name="nama_siswa"
                               class="form-control" maxlength="100" required
                               value="<?= htmlspecialchars($s['nama_siswa'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                    </div>

                    <div class="mb-3">
                        <label>NIS</label>
                        <input type="text" name="nis"
                               class="form-control" maxlength="20" required
                               value="<?= htmlspecialchars($s['nis'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                    </div>

                    <div class="mb-3">
                        <label>Tempat Lahir</label>
                        <input type="text" name="tempat_lahir"
                               class="form-control" maxlength="100"
                               value="<?= htmlspecialchars($s['tempat_lahir'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                    </div>

                    <div class="mb-3">
                        <label>Tanggal Lahir</label>
                        <input type="date" name="tanggal_lahir"
                               class="form-control"
                               value="<?= htmlspecialchars($s['tanggal_lahir'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                    </div>

                    <div class="mb-3">
                        <label>Jenis Kelamin</label>
                        <select name="jenis_kelamin" class="form-control" required>

                            <option value="Laki-laki"
                                <?= $s['jenis_kelamin'] === 'Laki-laki' ? 'selected' : '' ?>>
                                Laki-laki
                            </option>

                            <option value="Perempuan"
                                <?= $s['jenis_kelamin'] === 'Perempuan' ? 'selected' : '' ?>>
                                Perempuan
                            </option>

                        </select>
                    </div>

                    <div class="mb-3">
                        <label>Tahun Masuk</label>
                        <input type="number" name="tahun_masuk"
                               class="form-control"
                               min="2014" max="2100" required
                               value="<?= !empty($s['tahun_masuk']) ? (int)$s['tahun_masuk'] : '' ?>">
                    </div>

                    <div class="mb-3">
                        <label>Status Siswa</label>
                        <select name="status_siswa" id="status_siswa"
                                class="form-control" required>
                            <option value="Aktif" <?= $statusSekarang === 'Aktif' ? 'selected' : '' ?>>Aktif</option>
                            <option value="Lulus" <?= $statusSekarang === 'Lulus' ? 'selected' : '' ?>>Lulus</option>
                        </select>
                    </div>

                    <div class="mb-3" id="tahun_lulus_group" style="display:none;">
                        <label>Tahun Lulus</label>
                        <input type="number" name="tahun_lulus" id="tahun_lulus"
                               class="form-control"
                               min="2014" max="2100"
                               value="<?= !empty($s['tahun_lulus']) ? (int)$s['tahun_lulus'] : '' ?>">
                    </div>

                    <div class="mb-3">
                        <label>Orang Tua/Wali</label>
                        <input type="text" class="form-control" disabled
                               value="<?= htmlspecialchars($infoOrtu, ENT_QUOTES, 'UTF-8') ?>">
                        <div class="form-text">
                            Hubungan orang tua diatur lewat menu Orang Tua
                            (Tambah Orang Tua), bukan dari form ini.
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary">
                        Simpan Perubahan
                    </button>

                    <a href="index.php" class="btn btn-secondary">
                        Kembali
                    </a>

                </form>

            </div>
        </div>

    </div>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const status = document.getElementById('status_siswa');
    const tahunGroup = document.getElementById('tahun_lulus_group');
    const tahunLulus = document.getElementById('tahun_lulus');

    function aturTahunLulus() {
        const lulus = status.value === 'Lulus';

        tahunGroup.style.display = lulus ? 'block' : 'none';
        tahunLulus.required = lulus;

        if (!lulus) {
            tahunLulus.value = '';
        } else if (tahunLulus.value === '') {
            // Terisi otomatis tahun sekarang, tetap bisa diganti
            tahunLulus.value = <?= (int) date('Y') ?>;
        }
    }

    status.addEventListener('change', aturTahunLulus);
    aturTahunLulus();
});
</script>

<?php include '../../templates/footer.php'; ?>