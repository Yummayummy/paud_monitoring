<?php
include '../../config/auth.php';
include '../../config/database.php';

$errors = [
    'kosong'  => 'Nama siswa, NIS, dan jenis kelamin wajib diisi.',
    'nis'     => 'NIS sudah dipakai siswa lain.',
    'gagal'   => 'Data gagal disimpan, silakan coba lagi.',
    'tahun'   => 'Tahun lulus tidak boleh lebih kecil dari tahun masuk.',
    'rentang' => 'Tahun harus berada di antara 2014 dan 2100.',
    'ortu'    => 'Data orang tua yang dipilih tidak ditemukan.'
];

$error = $errors[$_GET['error'] ?? ''] ?? '';

// Detail error dikirim oleh proses_tambah.php lewat session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$detail = $_SESSION['detail_error'] ?? '';
unset($_SESSION['detail_error']);

$penyebab = '';

if ($error && $detail) {
    if (strpos($detail, 'ERROR DATABASE') !== 0) {
        // Gagal validasi: alasannya sudah berbahasa Indonesia
        $penyebab = $detail;
        $detail = '';
    } elseif (stripos($detail, 'Unknown column') !== false) {
        $penyebab = 'Ada kolom yang belum tersedia di tabel database.';
    } elseif (stripos($detail, 'Duplicate entry') !== false) {
        $penyebab = 'Data yang sama sudah ada, periksa kembali NIS.';
    } elseif (stripos($detail, 'foreign key') !== false) {
        $penyebab = 'Data terkait (misalnya orang tua) tidak ditemukan.';
    } elseif (stripos($detail, 'cannot be null') !== false
        || stripos($detail, "doesn't have a default value") !== false) {
        $penyebab = 'Ada data wajib yang belum terisi.';
    } elseif (stripos($detail, 'Data too long') !== false) {
        $penyebab = 'Ada isian yang terlalu panjang.';
    } elseif (stripos($detail, 'Incorrect') !== false
        || stripos($detail, 'Data truncated') !== false) {
        $penyebab = 'Format salah satu isian tidak sesuai.';
    } else {
        $penyebab = 'Terjadi kesalahan pada database.';
    }
}

include '../../templates/header.php';
?>

<?php include '../../templates/navbar.php'; ?>

<div class="d-flex">
    <?php include '../../templates/sidebar_admin.php'; ?>

    <div class="content">
        <div class="card shadow border-0">
            <div class="card-body">

                <h3 class="mb-4">Tambah Siswa</h3>

                <form action="proses_tambah.php" method="POST" autocomplete="off">

                    <div class="mb-3">
                        <label>Nama Siswa</label>
                        <input type="text" name="nama_siswa"
                               class="form-control" maxlength="100" required>
                    </div>

                    <div class="mb-3">
                        <label>NIS</label>
                        <input type="text" name="nis"
                               class="form-control" maxlength="20" required>
                    </div>

                    <div class="mb-3">
                        <label>Tempat Lahir</label>
                        <input type="text" name="tempat_lahir"
                               class="form-control" maxlength="100">
                    </div>

                    <div class="mb-3">
                        <label>Tanggal Lahir</label>
                        <input type="date" name="tanggal_lahir"
                               class="form-control">
                    </div>

                    <div class="mb-3">
                        <label>Jenis Kelamin</label>
                        <select name="jenis_kelamin" class="form-control" required>
                            <option value="">-- Pilih Jenis Kelamin --</option>
                            <option value="Laki-laki">Laki-laki</option>
                            <option value="Perempuan">Perempuan</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label>Tahun Masuk</label>
                        <input type="number" name="tahun_masuk"
                               class="form-control"
                               min="2014" max="2100"
                               value="<?= date('Y') ?>" required>
                    </div>

                    <div class="mb-3">
                        <label>Status Siswa</label>
                        <select name="status_siswa" id="status_siswa"
                                class="form-control" required>
                            <option value="Aktif" selected>Aktif</option>
                            <option value="Lulus">Lulus</option>
                        </select>
                    </div>

                    <div class="mb-3" id="tahun_lulus_group" style="display:none;">
                        <label>Tahun Lulus</label>
                        <input type="number" name="tahun_lulus" id="tahun_lulus"
                               class="form-control"
                               min="2014" max="2100"
                               placeholder="Contoh: <?= date('Y') ?>">
                    </div>

                    <div class="alert alert-info">
                        Data orang tua/wali diisi setelah data siswa tersimpan,
                        lewat menu <strong>Tambah Orang Tua</strong>
                        (siswa ini akan muncul di daftar pilihan anak).
                    </div>

                    <button type="submit" class="btn btn-primary">
                        Simpan
                    </button>

                    <a href="index.php" class="btn btn-secondary">
                        Kembali
                    </a>

                </form>

            </div>
        </div>
    </div>
</div>

<?php if ($error) : ?>
<style>
    #popupGagal {
        width: min(420px, 92vw);
        padding: 24px;
        border: 0;
        border-radius: 14px;
        text-align: center;
        box-shadow: 0 20px 50px rgba(0,0,0,.2);
    }
    #popupGagal::backdrop { background: rgba(15,23,42,.45); }
</style>

<dialog id="popupGagal">
    <div style="font-size:42px">&#9888;&#65039;</div>
    <h5 class="mb-2">Gagal Menyimpan</h5>
    <p class="mb-2"><?= htmlspecialchars($error) ?></p>

    <?php if ($penyebab) : ?>
        <p class="mb-2"><strong>Penyebab:</strong> <?= htmlspecialchars($penyebab) ?></p>
    <?php endif; ?>

    <?php if ($detail) : ?>
        <p class="small text-muted text-break"><?= htmlspecialchars($detail) ?></p>
    <?php endif; ?>

    <form method="dialog">
        <button class="btn btn-primary px-4">Tutup</button>
    </form>
</dialog>

<script>
    document.getElementById('popupGagal').showModal();
</script>
<?php endif; ?>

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