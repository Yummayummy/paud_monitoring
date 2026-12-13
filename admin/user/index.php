<?php

include '../../config/auth.php';
include '../../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_user'])) {
    $_SESSION['csrf_user'] = bin2hex(random_bytes(32));
}

$query = mysqli_query($conn, "
    SELECT
        u.id_user,
        u.username,
        u.email,
        u.role,
        CASE
            WHEN u.role = 'Admin' THEN COALESCE(a.nama_admin, '-')
            WHEN u.role = 'guru' THEN COALESCE(g.nama_guru, '-')
            WHEN u.role = 'orang_tua' THEN COALESCE(o.nama_ortu, '-')
            ELSE '-'
        END AS nama
    FROM users u

    LEFT JOIN admin a
        ON a.id_user = u.id_user

    LEFT JOIN guru g
        ON g.id_user = u.id_user

    LEFT JOIN (
        SELECT
            id_user,
            MIN(id_ortu) AS id_ortu
        FROM orang_tua
        GROUP BY id_user
    ) op ON op.id_user = u.id_user

    LEFT JOIN orang_tua o
        ON o.id_ortu = op.id_ortu

    ORDER BY u.id_user DESC
");

if (!$query) {
    die('Gagal mengambil data user: ' . mysqli_error($conn));
}

include '../../templates/header.php';

function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

?>

<?php include '../../templates/navbar.php'; ?>

<div class="d-flex">

    <?php include '../../templates/sidebar_admin.php'; ?>

    <div class="content">

        <div class="d-flex justify-content-between mb-4">
            <h3>Data User</h3>

            <a href="tambah.php" class="btn btn-primary">
                Tambah User
            </a>
        </div>

        <div class="card shadow border-0">
            <div class="card-body">

                <div class="table-responsive">
                    <table class="table table-bordered table-striped">

                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Nama</th>
                                <th>Username</th>
                                <th>Email</th>
                                <th>Role</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php if (mysqli_num_rows($query) > 0): ?>

                                <?php $no = 1; ?>

                                <?php while ($data = mysqli_fetch_assoc($query)): ?>

                                    <tr>
                                        <td><?= $no++ ?></td>
                                        <td><?= e($data['nama']) ?></td>
                                        <td><?= e($data['username']) ?></td>
                                        <td><?= e($data['email']) ?></td>
                                        <td><?= e(ucwords(str_replace('_', ' ', $data['role']))) ?></td>

                                        <td>
                                            <a
                                                href="edit.php?id=<?= (int) $data['id_user'] ?>"
                                                class="btn btn-warning btn-sm">
                                                Edit
                                            </a>

                                            <form action="proses_hapus.php" method="POST"
                                                class="form-hapus d-inline">

                                                <input type="hidden" name="id_user"
                                                    value="<?= (int) $data['id_user'] ?>">

                                                <input type="hidden" name="csrf_token"
                                                    value="<?= e($_SESSION['csrf_user']) ?>">

                                                <button type="submit" class="btn btn-danger btn-sm">
                                                    Hapus
                                                </button>
                                            </form>
                                        </td>
                                    </tr>

                                <?php endwhile; ?>

                            <?php else: ?>

                                <tr>
                                    <td colspan="6" class="text-center">
                                        Belum ada data user.
                                    </td>
                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>
                </div>

            </div>
        </div>

    </div>

</div>

<?php if (($_GET['status'] ?? '') === 'tambah_berhasil'): ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
    Swal.fire({
        title: 'Berhasil!',
        text: 'Akun pengguna berhasil ditambahkan.',
        icon: 'success',
        confirmButtonText: 'OK',
        confirmButtonColor: '#2563eb'
    });
});
</script>

<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {

    // Konfirmasi penghapusan
    document.querySelectorAll('.form-hapus').forEach(function(form) {
        form.addEventListener('submit', function(e) {
            e.preventDefault();

            Swal.fire({
                title: 'Hapus akun ini?',
                text: 'Akun pengguna akan dihapus secara permanen.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Ya, hapus',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#dc3545',
                cancelButtonColor: '#6c757d'
            }).then(function(result) {
                if (result.isConfirmed) {
                    form.submit();
                }
            });
        });
    });

    // Notifikasi hasil
    const status = new URLSearchParams(window.location.search)
        .get('status');

    const notifikasi = {
        hapus_berhasil: {
            title: 'Berhasil!',
            text: 'Akun pengguna berhasil dihapus.',
            icon: 'success'
        },
        akun_sendiri: {
            title: 'Tidak diizinkan',
            text: 'Anda tidak dapat menghapus akun yang sedang digunakan.',
            icon: 'warning'
        },
        masih_memiliki_siswa: {
            title: 'Tidak dapat dihapus',
            text: 'Akun orang tua masih terhubung dengan data siswa.',
            icon: 'warning'
        },
        masih_memiliki_kegiatan: {
            title: 'Tidak dapat dihapus',
            text: 'Akun guru masih memiliki riwayat kegiatan pembelajaran.',
            icon: 'warning'
        },
        tidak_ditemukan: {
            title: 'Data tidak ditemukan',
            text: 'Akun pengguna tersebut tidak tersedia.',
            icon: 'error'
        },
        csrf_gagal: {
            title: 'Sesi tidak valid',
            text: 'Silakan muat ulang halaman dan coba kembali.',
            icon: 'error'
        },
        hapus_gagal: {
            title: 'Gagal!',
            text: 'Terjadi kesalahan saat menghapus akun.',
            icon: 'error'
        },
        gagal: {
            title: 'Gagal!',
            text: 'Permintaan penghapusan tidak valid.',
            icon: 'error'
        }
    };

    if (status && notifikasi[status]) {
        Swal.fire({
            ...notifikasi[status],
            confirmButtonText: 'OK',
            confirmButtonColor: '#2563eb'
        }).then(function() {
            // Bersihkan parameter status dari URL
            window.history.replaceState(
                {},
                document.title,
                window.location.pathname
            );
        });
    }
});
</script>

<?php include '../../templates/footer.php'; ?>
