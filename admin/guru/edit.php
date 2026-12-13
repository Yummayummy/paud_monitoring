
<?php

include '../../config/auth.php';
include '../../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($id <= 0) {
    header('Location: index.php');
    exit;
}

// Ambil data guru
$stmt = mysqli_prepare($conn, "SELECT * FROM guru WHERE id_guru = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, 'i', $id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$guru = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);

if (!$guru) {
    header('Location: index.php');
    exit;
}

// Token CSRF
if (empty($_SESSION['csrf_guru'])) {
    $_SESSION['csrf_guru'] = bin2hex(random_bytes(32));
}

$errors = [];

// Pesan sukses
$berhasil = (($_GET['sukses'] ?? '') === '1')
    ? 'Data guru berhasil diperbarui.'
    : '';

$old = [
    'nama_guru'           => $guru['nama_guru'] ?? '',
    'nip'                 => $guru['nip'] ?? '',
    'jabatan'             => $guru['jabatan'] ?? '',
    'pendidikan_terakhir' => $guru['pendidikan_terakhir'] ?? '',
    'alamat'              => $guru['alamat'] ?? '',
    'no_hp'               => $guru['no_hp'] ?? '',
    'status'              => strtolower($guru['status'] ?? 'aktif'),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Validasi CSRF
    if (!hash_equals($_SESSION['csrf_guru'], $_POST['csrf_token'] ?? '')) {
        $errors[] = 'Token tidak valid, silakan muat ulang halaman.';
    }

    // Ambil data dari form
    $old['nama_guru'] = trim($_POST['nama_guru'] ?? '');
    $old['nip'] = trim($_POST['nip'] ?? '');
    $old['jabatan'] = trim($_POST['jabatan'] ?? '');
    $old['pendidikan_terakhir'] = trim($_POST['pendidikan_terakhir'] ?? '');
    $old['alamat'] = trim($_POST['alamat'] ?? '');
    $old['no_hp'] = trim($_POST['no_hp'] ?? '');
    $old['status'] = strtolower(trim($_POST['status'] ?? 'aktif'));

    // Validasi nama
    if ($old['nama_guru'] === '') {
        $errors[] = 'Nama guru wajib diisi.';
    }

    // Validasi NIP
    if ($old['nip'] !== '' && !preg_match('/^[0-9]{5,25}$/', $old['nip'])) {
        $errors[] = 'NIP harus berupa angka (5-25 digit).';
    }

    // Validasi nomor HP
    if ($old['no_hp'] !== '' && !preg_match('/^[0-9+\-\s]{8,20}$/', $old['no_hp'])) {
        $errors[] = 'No HP tidak valid.';
    }

    // Validasi status
    if (!in_array($old['status'], ['aktif', 'non-aktif'], true)) {
        $errors[] = 'Status tidak valid.';
    }

    // Cek NIP duplikat selain data ini sendiri
    if (!$errors && $old['nip'] !== '') {

        $cek = mysqli_prepare(
            $conn,
            "SELECT id_guru FROM guru
             WHERE nip = ? AND id_guru <> ?
             LIMIT 1"
        );

        mysqli_stmt_bind_param($cek, 'si', $old['nip'], $id);
        mysqli_stmt_execute($cek);
        mysqli_stmt_store_result($cek);

        if (mysqli_stmt_num_rows($cek) > 0) {
            $errors[] = 'NIP sudah dipakai guru lain.';
        }

        mysqli_stmt_close($cek);
    }

    // Update data guru
    if (!$errors) {

        $upd = mysqli_prepare(
            $conn,
            "UPDATE guru SET
                nama_guru = ?,
                nip = ?,
                jabatan = ?,
                pendidikan_terakhir = ?,
                alamat = ?,
                no_hp = ?,
                status = ?
             WHERE id_guru = ?"
        );

        if ($upd) {

            mysqli_stmt_bind_param(
                $upd,
                'sssssssi',
                $old['nama_guru'],
                $old['nip'],
                $old['jabatan'],
                $old['pendidikan_terakhir'],
                $old['alamat'],
                $old['no_hp'],
                $old['status'],
                $id
            );

            if (mysqli_stmt_execute($upd)) {

                mysqli_stmt_close($upd);

                unset($_SESSION['csrf_guru']);

                // Kembali ke halaman edit untuk menampilkan popup
                header('Location: edit.php?id=' . $id . '&sukses=1');
                exit;
            }

            $errors[] = 'Gagal mengubah data: ' . mysqli_stmt_error($upd);
            mysqli_stmt_close($upd);

        } else {
            $errors[] = 'Gagal menyiapkan perubahan data: ' . mysqli_error($conn);
        }
    }
}

include '../../templates/header.php';

?>

<style>

/* POPUP OVERLAY */
.popup-overlay {
    position: fixed;
    inset: 0;
    background: rgba(15, 23, 42, 0.55);
    backdrop-filter: blur(4px);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    z-index: 9999;
    animation: popupFade .25s ease;
}

/* KOTAK POPUP */
.popup-kotak {
    background: #fff;
    border-radius: 22px;
    padding: 38px 32px 30px;
    width: 100%;
    max-width: 430px;
    text-align: center;
    box-shadow: 0 20px 60px rgba(0, 0, 0, .20);
    animation: popupNaik .35s ease;
}

/* IKON BERHASIL */
.popup-ikon {
    width: 82px;
    height: 82px;
    margin: 0 auto 22px;
    border-radius: 50%;
    background: #dcfce7;
    color: #16a34a;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 45px;
    font-weight: 700;
}

/* JUDUL POPUP */
.popup-kotak h5 {
    margin: 0 0 12px;
    font-size: 25px;
    font-weight: 700;
    color: #1e293b;
}

/* PESAN POPUP */
.popup-kotak p {
    margin: 0 0 25px;
    color: #64748b;
    font-size: 17px;
    line-height: 1.6;
}

/* TOMBOL POPUP */
.popup-kotak .btn {
    min-width: 135px;
    padding: 11px 25px;
    border-radius: 9px;
    font-size: 16px;
    font-weight: 600;
}

/* ANIMASI */
@keyframes popupFade {
    from {
        opacity: 0;
    }
    to {
        opacity: 1;
    }
}

@keyframes popupNaik {
    from {
        opacity: 0;
        transform: translateY(20px) scale(.94);
    }
    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}

/* FORM */
.content {
    padding: 25px;
}

.content .card {
    border-radius: 12px;
}

.content .form-label {
    font-size: 16px;
    font-weight: 600;
}

.content .form-control,
.content .form-select {
    font-size: 16px;
    padding: 11px 14px;
}

.content .btn {
    font-size: 15px;
    padding: 10px 18px;
}

</style>

<?php include '../../templates/navbar.php'; ?>

<div class="d-flex">

    <?php include '../../templates/sidebar_admin.php'; ?>

    <div class="content w-100">

        <div class="d-flex justify-content-between align-items-center mb-4">
            <h3 class="fw-bold">Edit Guru</h3>

            <a href="index.php" class="btn btn-secondary">
                Kembali
            </a>
        </div>

        <div class="card shadow border-0">
            <div class="card-body p-4">

                <?php if ($errors) : ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0">
                            <?php foreach ($errors as $err) : ?>
                                <li><?= htmlspecialchars($err) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="POST" autocomplete="off">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars($_SESSION['csrf_guru']) ?>"
                    >

                    <!-- NAMA GURU -->
                    <div class="mb-3">
                        <label class="form-label">
                            Nama Guru <span class="text-danger">*</span>
                        </label>

                        <input
                            type="text"
                            name="nama_guru"
                            class="form-control"
                            required
                            value="<?= htmlspecialchars($old['nama_guru']) ?>"
                        >
                    </div>

                    <!-- NIP -->
                    <div class="mb-3">
                        <label class="form-label">NIP</label>

                        <input
                            type="text"
                            name="nip"
                            class="form-control"
                            value="<?= htmlspecialchars($old['nip']) ?>"
                        >
                    </div>

                    <!-- JABATAN -->
                    <div class="mb-3">
                        <label class="form-label">Jabatan</label>

                        <input
                            type="text"
                            name="jabatan"
                            class="form-control"
                            value="<?= htmlspecialchars($old['jabatan']) ?>"
                        >
                    </div>

                    <!-- PENDIDIKAN TERAKHIR -->
                    <div class="mb-3">
                        <label class="form-label">Pendidikan Terakhir</label>

                        <input
                            type="text"
                            name="pendidikan_terakhir"
                            class="form-control"
                            placeholder="Contoh: S1 PGPAUD"
                            value="<?= htmlspecialchars($old['pendidikan_terakhir']) ?>"
                        >
                    </div>

                    <!-- ALAMAT -->
                    <div class="mb-3">
                        <label class="form-label">Alamat</label>

                        <textarea
                            name="alamat"
                            class="form-control"
                            rows="3"
                            placeholder="Masukkan alamat lengkap guru"
                        ><?= htmlspecialchars($old['alamat']) ?></textarea>
                    </div>

                    <!-- NO HP -->
                    <div class="mb-3">
                        <label class="form-label">No HP</label>

                        <input
                            type="text"
                            name="no_hp"
                            class="form-control"
                            value="<?= htmlspecialchars($old['no_hp']) ?>"
                        >
                    </div>

                    <!-- STATUS -->
                    <div class="mb-4">
                        <label class="form-label">Status</label>

                        <select name="status" class="form-select">

                            <option value="aktif"
                                <?= $old['status'] === 'aktif' ? 'selected' : '' ?>>
                                Aktif
                            </option>

                            <option value="non-aktif"
                                <?= $old['status'] === 'non-aktif' ? 'selected' : '' ?>>
                                Nonaktif
                            </option>

                        </select>
                    </div>

                    <button type="submit" class="btn btn-primary">
                        Simpan Perubahan
                    </button>

                    <a href="index.php" class="btn btn-light">
                        Batal
                    </a>

                </form>

            </div>
        </div>

    </div>
</div>

<!-- POPUP BERHASIL -->
<?php if ($berhasil) : ?>

    <div class="popup-overlay" id="popupNotif" role="dialog" aria-modal="true">

        <div class="popup-kotak">

            <div class="popup-ikon">
                &#10003;
            </div>

            <h5>Berhasil!</h5>

            <p><?= htmlspecialchars($berhasil) ?></p>

            <button type="button" class="btn btn-primary" id="popupTutup">
                OK
            </button>

        </div>

    </div>

    <script>
    (function () {

        const popup = document.getElementById('popupNotif');
        const tombolTutup = document.getElementById('popupTutup');

        let timer;

        function selesai() {
            clearTimeout(timer);
            window.location.href = 'index.php';
        }

        // Otomatis kembali setelah 2,5 detik
        timer = setTimeout(selesai, 2500);

        // Tombol OK
        tombolTutup.addEventListener('click', selesai);

        // Klik bagian luar popup
        popup.addEventListener('click', function (e) {
            if (e.target === popup) {
                selesai();
            }
        });

        // Tombol ESC
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                selesai();
            }
        });

        tombolTutup.focus();

    })();
    </script>

<?php endif; ?>

<?php include '../../templates/footer.php'; ?>
