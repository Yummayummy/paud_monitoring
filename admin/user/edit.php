<?php

include '../../config/auth.php';
include '../../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_user'])) {
    $_SESSION['csrf_user'] = bin2hex(random_bytes(32));
}

function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$id = (int) ($_GET['id'] ?? 0);

$st = mysqli_prepare($conn, "
    SELECT
        u.id_user,
        u.username,
        u.email,
        u.role,
        COALESCE(a.nama_admin, g.nama_guru, o.nama_ortu, '') AS nama
    FROM users u
    LEFT JOIN admin a ON a.id_user = u.id_user
    LEFT JOIN guru g ON g.id_user = u.id_user
    LEFT JOIN orang_tua o ON o.id_user = u.id_user
    WHERE u.id_user = ?
");
mysqli_stmt_bind_param($st, 'i', $id);
mysqli_stmt_execute($st);
$data = mysqli_fetch_assoc(mysqli_stmt_get_result($st));

if (!$data) {
    header('Location: index.php?status=tidak_ditemukan');
    exit;
}

$error = [
    'duplikat' => 'Username atau email sudah dipakai akun lain.',
    'kosong'   => 'Nama, username, dan email wajib diisi.',
    'gagal'    => 'Terjadi kesalahan saat menyimpan data.',
][$_GET['error'] ?? ''] ?? '';

include '../../templates/header.php';

?>

<?php include '../../templates/navbar.php'; ?>

<div class="d-flex">

<?php include '../../templates/sidebar_admin.php'; ?>

<div class="content">

<div class="card shadow border-0">

<div class="card-body">

<h3 class="mb-4">Edit User</h3>

<?php if ($error) : ?>
    <div class="alert alert-danger"><?= e($error) ?></div>
<?php endif; ?>

<form action="proses_edit.php" method="POST">

    <input type="hidden" name="id_user" value="<?= (int) $data['id_user'] ?>">
    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_user']) ?>">

    <div class="mb-3">
        <label>Nama Lengkap</label>
        <input type="text"
               name="nama"
               class="form-control"
               placeholder="Masukkan nama lengkap"
               value="<?= e($data['nama']) ?>"
               required>
    </div>

    <div class="mb-3">
        <label>Username</label>
        <input type="text"
               name="username"
               class="form-control"
               value="<?= e($data['username']) ?>"
               required>
    </div>

    <div class="mb-3">
        <label>Email</label>
        <input type="email"
               name="email"
               class="form-control"
               value="<?= e($data['email']) ?>"
               required>
    </div>

    <div class="mb-3">
        <label>Password</label>
        <div class="input-group">
            <input type="password"
                   name="password"
                   id="password"
                   class="form-control"
                   placeholder="Kosongkan jika tidak ingin mengubah password">
            <button type="button"
                    class="btn btn-outline-secondary"
                    onclick="togglePassword()">
                <i class="bi bi-eye" id="toggleIcon"></i>
            </button>
        </div>
    </div>

    <div class="mb-3">
        <label>Role</label>
        <input type="text"
               class="form-control"
               value="<?= e(ucwords(str_replace('_', ' ', $data['role']))) ?>"
               disabled>
        <div class="form-text">
            Role tidak dapat diubah karena data profil terhubung ke role ini.
        </div>
    </div>

    <button class="btn btn-primary">Update</button>
    <a href="index.php" class="btn btn-secondary">Kembali</a>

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
</script>

<?php include '../../templates/footer.php'; ?>