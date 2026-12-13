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

// Ambil data orangtua
$stmt = mysqli_prepare($conn, "SELECT * FROM orang_tua WHERE id_ortu = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, 'i', $id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$ortu   = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);

if (!$ortu) {
    header('Location: index.php');
    exit;
}

// Siswa yang boleh dipilih: belum punya orang tua, atau sudah milik orang tua ini
$stmt = mysqli_prepare($conn, "
    SELECT id_siswa, nama_siswa, nis, id_ortu
    FROM siswa
    WHERE id_ortu IS NULL OR id_ortu = 0 OR id_ortu = ?
    ORDER BY nama_siswa
");
mysqli_stmt_bind_param($stmt, 'i', $id);
mysqli_stmt_execute($stmt);
$pilihan_anak = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
mysqli_stmt_close($stmt);

// Anak yang terpilih saat ini (dari database)
$anak_terpilih = [];
foreach ($pilihan_anak as $a) {
    if ((int)$a['id_ortu'] === $id) {
        $anak_terpilih[] = (int)$a['id_siswa'];
    }
}

if (empty($_SESSION['csrf_ortu'])) {
    $_SESSION['csrf_ortu'] = bin2hex(random_bytes(32));
}

// Jenis kelamin dari database dijadikan L / P (kosong jika belum diisi)
$jk_db = strtolower(trim((string) ($ortu['jenis_kelamin'] ?? '')));
if (in_array($jk_db, ['l', 'laki-laki', 'laki laki', 'pria'], true)) {
    $jk_db = 'L';
} elseif (in_array($jk_db, ['p', 'perempuan', 'wanita'], true)) {
    $jk_db = 'P';
} else {
    $jk_db = '';
}

$errors = [];
$old = [
    'nama_ortu'     => $ortu['nama_ortu'],
    'jenis_kelamin' => $jk_db,
    'nik'           => $ortu['nik'],
    'pekerjaan'     => $ortu['pekerjaan'],
    'alamat'        => $ortu['alamat'],
    'no_hp'         => $ortu['no_hp'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals($_SESSION['csrf_ortu'], $_POST['csrf_token'] ?? '')) {
        $errors[] = 'Token tidak valid, silakan muat ulang halaman.';
    }

    foreach ($old as $key => $val) {
        $old[$key] = trim($_POST[$key] ?? '');
    }

    // Anak yang dipilih di form (hanya yang ada di daftar pilihan yang valid)
    $id_valid = array_map(fn($a) => (int)$a['id_siswa'], $pilihan_anak);
    $anak_terpilih = array_values(array_intersect(
        array_unique(array_map('intval', (array)($_POST['anak'] ?? []))),
        $id_valid
    ));

    if ($old['nama_ortu'] === '') {
        $errors[] = 'Nama orangtua wajib diisi.';
    }

    if (!in_array($old['jenis_kelamin'], ['L', 'P'], true)) {
        $errors[] = 'Jenis kelamin wajib dipilih.';
    }

    if ($old['nik'] !== '' && !preg_match('/^[0-9]{16}$/', $old['nik'])) {
        $errors[] = 'NIK harus 16 digit angka.';
    }

    if ($old['no_hp'] !== '' && !preg_match('/^[0-9+\-\s]{8,20}$/', $old['no_hp'])) {
        $errors[] = 'No HP tidak valid.';
    }

    // Cek NIK duplikat (selain data ini sendiri)
    if (!$errors && $old['nik'] !== '') {
        $cek = mysqli_prepare($conn, "SELECT id_ortu FROM orang_tua WHERE nik = ? AND id_ortu <> ? LIMIT 1");
        mysqli_stmt_bind_param($cek, 'si', $old['nik'], $id);
        mysqli_stmt_execute($cek);
        mysqli_stmt_store_result($cek);
        if (mysqli_stmt_num_rows($cek) > 0) {
            $errors[] = 'NIK sudah dipakai orangtua lain.';
        }
        mysqli_stmt_close($cek);
    }

    if (!$errors) {
        mysqli_begin_transaction($conn);

        try {
            // 1. Update data orang tua
            $upd = mysqli_prepare(
                $conn,
                "UPDATE orang_tua
                 SET nama_ortu = ?, jenis_kelamin = ?, nik = ?, pekerjaan = ?, alamat = ?, no_hp = ?
                 WHERE id_ortu = ?"
            );
            mysqli_stmt_bind_param(
                $upd,
                'ssssssi',
                $old['nama_ortu'],
                $old['jenis_kelamin'],
                $old['nik'],
                $old['pekerjaan'],
                $old['alamat'],
                $old['no_hp'],
                $id
            );
            if (!mysqli_stmt_execute($upd)) {
                throw new Exception(mysqli_error($conn));
            }
            mysqli_stmt_close($upd);

            // 2. Lepas semua anak lama dari orang tua ini
            $lepas = mysqli_prepare($conn, "UPDATE siswa SET id_ortu = NULL WHERE id_ortu = ?");
            mysqli_stmt_bind_param($lepas, 'i', $id);
            if (!mysqli_stmt_execute($lepas)) {
                throw new Exception(mysqli_error($conn));
            }
            mysqli_stmt_close($lepas);

            // 3. Pasang anak yang dipilih (hanya yang masih kosong)
            if ($anak_terpilih) {
                $ph  = implode(',', array_fill(0, count($anak_terpilih), '?'));
                $pas = mysqli_prepare(
                    $conn,
                    "UPDATE siswa SET id_ortu = ? WHERE id_siswa IN ($ph) AND (id_ortu IS NULL OR id_ortu = 0)"
                );
                mysqli_stmt_bind_param(
                    $pas,
                    str_repeat('i', count($anak_terpilih) + 1),
                    $id,
                    ...$anak_terpilih
                );
                if (!mysqli_stmt_execute($pas)) {
                    throw new Exception(mysqli_error($conn));
                }
                mysqli_stmt_close($pas);
            }

            mysqli_commit($conn);
            unset($_SESSION['csrf_ortu']);
            header('Location: index.php?msg=diubah');
            exit;

        } catch (Throwable $e) {
            mysqli_rollback($conn);
            $errors[] = 'Gagal mengubah data: ' . $e->getMessage();
        }
    }
}

include '../../templates/header.php';

?>

<?php include '../../templates/navbar.php'; ?>

<div class="d-flex">

<?php include '../../templates/sidebar_admin.php'; ?>

<div class="content">

<div class="d-flex justify-content-between mb-4">
    <h3>Edit Orangtua</h3>
    <a href="index.php" class="btn btn-secondary">Kembali</a>
</div>

<div class="card shadow border-0">
<div class="card-body">

<?php if ($errors) : ?>
    <div class="alert alert-danger">
        <ul class="mb-0">
            <?php foreach ($errors as $err) : ?>
                <li><?= htmlspecialchars($err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form method="POST" id="formEditOrtu" autocomplete="off">

    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_ortu']) ?>">

    <div class="mb-3">
        <label class="form-label">Nama Orangtua <span class="text-danger">*</span></label>
        <input type="text" name="nama_ortu" class="form-control" required
               value="<?= htmlspecialchars($old['nama_ortu']) ?>">
    </div>

    <div class="mb-3">
        <label class="form-label">Jenis Kelamin <span class="text-danger">*</span></label>
        <select name="jenis_kelamin" class="form-control" required>
            <option value="">-- Pilih Jenis Kelamin --</option>
            <option value="L" <?= $old['jenis_kelamin'] === 'L' ? 'selected' : '' ?>>Laki-laki (Ayah)</option>
            <option value="P" <?= $old['jenis_kelamin'] === 'P' ? 'selected' : '' ?>>Perempuan (Ibu)</option>
        </select>
    </div>

    <div class="mb-3">
        <label class="form-label">NIK</label>
        <input type="text" name="nik" id="nik" class="form-control" maxlength="16"
               inputmode="numeric"
               value="<?= htmlspecialchars($old['nik']) ?>">

        <div id="pesanNik" class="text-danger small mt-1" style="display:none;"></div>
    </div>

    <div class="mb-3">
        <label class="form-label">Pekerjaan</label>
        <input type="text" name="pekerjaan" class="form-control"
               value="<?= htmlspecialchars($old['pekerjaan']) ?>">
    </div>

    <div class="mb-3">
        <label class="form-label">Alamat</label>
        <textarea name="alamat" class="form-control" rows="3"><?= htmlspecialchars($old['alamat']) ?></textarea>
    </div>

    <div class="mb-3">
        <label class="form-label">No HP</label>
        <input type="text" name="no_hp" class="form-control"
               value="<?= htmlspecialchars($old['no_hp']) ?>">
    </div>

    <div class="mb-3">
        <label class="form-label">Anak (Siswa)</label>

        <?php if ($pilihan_anak) : ?>
            <input type="text" id="cariAnak" class="form-control mb-2"
                   placeholder="Cari nama atau NIS siswa...">

            <div class="border rounded p-2" style="max-height: 240px; overflow-y: auto;">
                <?php foreach ($pilihan_anak as $a) : ?>
                    <div class="form-check anak-item">
                        <input class="form-check-input" type="checkbox"
                               name="anak[]" id="anak<?= (int)$a['id_siswa'] ?>"
                               value="<?= (int)$a['id_siswa'] ?>"
                               <?= in_array((int)$a['id_siswa'], $anak_terpilih, true) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="anak<?= (int)$a['id_siswa'] ?>">
                            <?= htmlspecialchars($a['nama_siswa'] . ' (' . $a['nis'] . ')') ?>
                        </label>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="form-text">
                Centang siswa yang merupakan anak dari orang tua ini.
                Siswa yang sudah punya orang tua lain tidak ditampilkan.
            </div>

            <script>
                document.getElementById('cariAnak').addEventListener('input', function () {
                    var q = this.value.toLowerCase();
                    document.querySelectorAll('.anak-item').forEach(function (el) {
                        el.style.display = el.textContent.toLowerCase().indexOf(q) > -1 ? '' : 'none';
                    });
                });
            </script>
        <?php else : ?>
            <input type="text" class="form-control" value="Tidak ada siswa yang tersedia" readonly>
            <div class="form-text">
                Semua siswa sudah memiliki orang tua. Tambahkan data siswa baru di menu Data Siswa.
            </div>
        <?php endif; ?>
    </div>

    <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
    <a href="index.php" class="btn btn-light">Batal</a>

</form>

</div>
</div>

</div>
</div>

<script>
    // NIK: kolom merah saat sedang diisi (belum 16 digit angka),
    // pesan peringatan hanya muncul jika submit gagal.
    // Di halaman edit NIK boleh dikosongkan, jadi kosong dianggap valid.
    (function () {
        var nik   = document.getElementById('nik');
        var pesan = document.getElementById('pesanNik');
        var form  = document.getElementById('formEditOrtu');

        if (!nik || !pesan || !form) return;

        // Mengembalikan teks peringatan, atau '' jika NIK sudah benar / kosong
        function cekNik() {
            var v = nik.value.trim();

            if (v.length === 0)      return '';
            if (!/^[0-9]+$/.test(v)) return 'NIK hanya boleh berisi angka.';
            if (v.length < 16)       return 'NIK kurang ' + (16 - v.length) + ' digit, Lengkapi NIK anda';

            return '';
        }

        // Saat mengisi: hanya warna merah pada kolom, tanpa pesan
        function warnai() {
            if (cekNik() !== '') {
                nik.classList.add('is-invalid');
            } else {
                nik.classList.remove('is-invalid');
                pesan.style.display = 'none';
            }
        }

        // Saat submit gagal: tampilkan pesan + merahkan kolom
        function peringatkan() {
            var teks = cekNik();

            if (teks) {
                pesan.textContent = teks;
                pesan.style.display = 'block';
                nik.classList.add('is-invalid');
            }

            return teks === '';
        }

        nik.addEventListener('input', warnai);

        form.addEventListener('submit', function (e) {
            if (!peringatkan()) {
                e.preventDefault();
                nik.focus();
            }
        });

        warnai();   // cek NIK bawaan dari database saat halaman dibuka
    })();
</script>

<?php include '../../templates/footer.php'; ?>