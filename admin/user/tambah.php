
<?php
include '../../config/auth.php';
include '../../config/database.php';

// Orang tua yang belum punya akun login
$ortuTanpaAkun = mysqli_fetch_all(mysqli_query($conn, "
    SELECT id_ortu, nama_ortu, nik
    FROM orang_tua
    WHERE id_user IS NULL OR id_user = 0
    ORDER BY nama_ortu ASC
"), MYSQLI_ASSOC);

// Guru yang belum punya akun login
$guruTanpaAkun = mysqli_fetch_all(mysqli_query($conn, "
    SELECT id_guru, nama_guru, nip
    FROM guru
    WHERE id_user IS NULL OR id_user = 0
    ORDER BY nama_guru ASC
"), MYSQLI_ASSOC);

include '../../templates/header.php';
?>

<?php include '../../templates/navbar.php'; ?>

<div class="d-flex">

<?php include '../../templates/sidebar_admin.php'; ?>

<div class="content">

<div class="card shadow border-0">
<div class="card-body">

<h3 class="mb-4">Tambah User</h3>

<?php if (isset($_GET['status'])): ?>

    <?php if ($_GET['status'] === 'gagal'): ?>
        <div class="alert alert-danger">
            Gagal menambahkan akun. Silakan periksa kembali data.
        </div>
    <?php elseif ($_GET['status'] === 'duplikat'): ?>
        <div class="alert alert-warning">
            Username atau email sudah digunakan.
        </div>
    <?php elseif ($_GET['status'] === 'ortu_tidak_valid'): ?>
        <div class="alert alert-warning">
            Data orang tua tidak valid atau sudah memiliki akun.
        </div>
    <?php elseif ($_GET['status'] === 'guru_tidak_valid'): ?>
        <div class="alert alert-warning">
            Data guru tidak valid atau sudah memiliki akun.
        </div>
    <?php endif; ?>

<?php endif; ?>

<form action="proses_tambah.php" method="POST" id="formTambahUser" autocomplete="off">

<!-- ROLE -->
<div class="mb-3">
<label>Role</label>
<select name="role" id="role" class="form-control" required>
    <option value="admin">Admin</option>
    <option value="guru">Guru</option>
    <option value="orang_tua">Orang Tua</option>
</select>
</div>

<!-- DATA GURU -->
<div class="mb-3" id="blokGuru" style="display:none;">
<label>Data Guru</label>

<?php if (count($guruTanpaAkun) === 0): ?>

    <div class="alert alert-warning mb-0">
        Semua guru sudah punya akun, atau belum ada data guru.
        Tambahkan data guru terlebih dahulu di menu Guru.
    </div>

<?php else: ?>

    <select name="id_guru" id="id_guru" class="form-control">
        <option value="">-- Pilih guru --</option>

        <?php foreach ($guruTanpaAkun as $g): ?>
            <option
                value="<?= (int) $g['id_guru'] ?>"
                data-nama="<?= htmlspecialchars($g['nama_guru'], ENT_QUOTES, 'UTF-8') ?>"
            >
                <?= htmlspecialchars($g['nama_guru'], ENT_QUOTES, 'UTF-8') ?>
                <?= !empty($g['nip']) ? '(NIP: ' . htmlspecialchars($g['nip'], ENT_QUOTES, 'UTF-8') . ')' : '' ?>
            </option>
        <?php endforeach; ?>

    </select>

    <small class="text-muted">
        Hanya guru yang belum memiliki akun login yang ditampilkan.
    </small>

<?php endif; ?>
</div>

<!-- DATA ORANG TUA -->
<div class="mb-3" id="blokOrtu" style="display:none;">
<label>Data Orang Tua</label>

<?php if (count($ortuTanpaAkun) === 0): ?>

    <div class="alert alert-warning mb-0">
        Semua orang tua sudah punya akun, atau belum ada data orang tua.
        Tambahkan data orang tua terlebih dahulu di menu Orang Tua.
    </div>

<?php else: ?>

    <select name="id_ortu" id="id_ortu" class="form-control">
        <option value="">-- Pilih orang tua --</option>

        <?php foreach ($ortuTanpaAkun as $o): ?>
            <option
                value="<?= (int) $o['id_ortu'] ?>"
                data-nama="<?= htmlspecialchars($o['nama_ortu'], ENT_QUOTES, 'UTF-8') ?>"
            >
                <?= htmlspecialchars($o['nama_ortu'], ENT_QUOTES, 'UTF-8') ?>
                <?= !empty($o['nik']) ? '(NIK: ' . htmlspecialchars($o['nik'], ENT_QUOTES, 'UTF-8') . ')' : '' ?>
            </option>
        <?php endforeach; ?>

    </select>

    <small class="text-muted">
        Hanya orang tua yang belum memiliki akun login yang ditampilkan.
    </small>

<?php endif; ?>
</div>

<!-- USERNAME -->
<div class="mb-3">
<label>Username</label>
<input type="text" name="username" id="username" class="form-control"
       maxlength="50" autocomplete="off"
       placeholder="Contoh: woro" required>

<small class="text-muted" id="infoUsername" style="display:none;">
    Username diisi otomatis dari nama dan masih bisa diubah.
</small>
</div>

<!-- EMAIL -->
<div class="mb-3">
<label>Email</label>
<input type="email" name="email" class="form-control"
       autocomplete="off" required>
</div>

<!-- PASSWORD -->
<div class="mb-3">
<label>Password</label>

<div class="input-group">
<input type="password" name="password" id="password"
       class="form-control" minlength="6"
       autocomplete="new-password" required>

<button type="button" class="btn btn-outline-secondary"
        onclick="togglePassword()">
    <i class="bi bi-eye" id="toggleIcon"></i>
</button>
</div>

<small class="text-muted">Minimal 6 karakter.</small>
</div>

<button type="submit" class="btn btn-primary" id="btnSimpan">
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

<script>
function togglePassword() {
    const input = document.getElementById('password');
    const icon = document.getElementById('toggleIcon');

    if (input.type === 'password') {
        input.type = 'text';
        icon.classList.remove('bi-eye');
        icon.classList.add('bi-eye-slash');
    } else {
        input.type = 'password';
        icon.classList.remove('bi-eye-slash');
        icon.classList.add('bi-eye');
    }
}

(function () {
    const role = document.getElementById('role');

    const blokGuru = document.getElementById('blokGuru');
    const blokOrtu = document.getElementById('blokOrtu');

    const selectGuru = document.getElementById('id_guru');
    const selectOrtu = document.getElementById('id_ortu');

    const inputUsername = document.getElementById('username');
    const infoUsername = document.getElementById('infoUsername');
    const btnSimpan = document.getElementById('btnSimpan');

    const adaGuru = <?= count($guruTanpaAkun) > 0 ? 'true' : 'false' ?>;
    const adaOrtu = <?= count($ortuTanpaAkun) > 0 ? 'true' : 'false' ?>;

    let usernameOtomatis = false;

    function buatUsername(nama) {
        return nama
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '.')
            .replace(/^\.+|\.+$/g, '')
            .substring(0, 50);
    }

    function isiUsername(select) {
        if (!select) return;

        const opt = select.options[select.selectedIndex];
        const nama = opt ? (opt.getAttribute('data-nama') || '') : '';

        if (inputUsername.value === '' || usernameOtomatis) {
            inputUsername.value = nama ? buatUsername(nama) : '';
            usernameOtomatis = nama !== '';
            infoUsername.style.display = usernameOtomatis ? 'block' : 'none';
        }
    }

    inputUsername.addEventListener('input', function () {
        usernameOtomatis = false;
        infoUsername.style.display = 'none';
    });

    if (selectGuru) {
        selectGuru.addEventListener('change', function () {
            isiUsername(selectGuru);
        });
    }

    if (selectOrtu) {
        selectOrtu.addEventListener('change', function () {
            isiUsername(selectOrtu);
        });
    }

    function ubahRole() {
        const isGuru = role.value === 'guru';
        const isOrtu = role.value === 'orang_tua';

        blokGuru.style.display = isGuru ? 'block' : 'none';
        blokOrtu.style.display = isOrtu ? 'block' : 'none';

        if (selectGuru) {
            selectGuru.required = isGuru;
            if (!isGuru) selectGuru.value = '';
        }

        if (selectOrtu) {
            selectOrtu.required = isOrtu;
            if (!isOrtu) selectOrtu.value = '';
        }

        if (usernameOtomatis) {
            inputUsername.value = '';
            usernameOtomatis = false;
            infoUsername.style.display = 'none';
        }

        if (isGuru && !adaGuru) {
            btnSimpan.disabled = true;
        } else if (isOrtu && !adaOrtu) {
            btnSimpan.disabled = true;
        } else {
            btnSimpan.disabled = false;
        }
    }

    role.addEventListener('change', ubahRole);
    ubahRole();
})();
</script>

<?php include '../../templates/footer.php'; ?>
