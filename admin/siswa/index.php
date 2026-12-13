<?php

include '../../config/auth.php';
include '../../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_siswa'])) {
    $_SESSION['csrf_siswa'] = bin2hex(random_bytes(32));
}

$cari = trim($_GET['cari'] ?? '');
$like = '%' . $cari . '%';

// Tabel yang ditampilkan: Aktif (default) atau Lulus (alumni).
// Dua tabel ini terpisah, tidak pernah dicampur.
$status  = (($_GET['status'] ?? '') === 'Lulus') ? 'Lulus' : 'Aktif';
$alumni  = ($status === 'Lulus');

// Siswa Aktif = semua yang statusnya bukan Lulus (termasuk status kosong),
// sama seperti form edit yang menganggap status kosong sebagai Aktif.
$kondisi_status = $alumni
    ? "s.status_siswa = 'Lulus'"
    : "(s.status_siswa IS NULL OR s.status_siswa <> 'Lulus')";

/* =========================
   JUMLAH SISWA AKTIF & ALUMNI
========================= */
$hitung = mysqli_fetch_assoc(mysqli_query($conn, "
    SELECT
        SUM(CASE WHEN status_siswa = 'Lulus' THEN 0 ELSE 1 END) AS aktif,
        SUM(CASE WHEN status_siswa = 'Lulus' THEN 1 ELSE 0 END) AS alumni
    FROM siswa
"));

$jumlah_aktif  = (int) ($hitung['aktif'] ?? 0);
$jumlah_alumni = (int) ($hitung['alumni'] ?? 0);

/* =========================
   DATA SISWA (sesuai tabel yang dipilih)
========================= */
$st = mysqli_prepare($conn, "
    SELECT
        s.id_siswa,
        s.nama_siswa,
        o.nama_ortu,
        o.jenis_kelamin AS jk_ortu,
        s.nis,
        s.tempat_lahir,
        s.tanggal_lahir,
        s.jenis_kelamin,
        s.tahun_masuk,
        s.tahun_lulus
    FROM siswa s
    LEFT JOIN orang_tua o
        ON s.id_ortu = o.id_ortu
    WHERE
        $kondisi_status
        AND (
            s.nama_siswa LIKE ?
            OR s.nis LIKE ?
            OR o.nama_ortu LIKE ?
            OR CAST(s.tahun_masuk AS CHAR) LIKE ?
            OR CAST(s.tahun_lulus AS CHAR) LIKE ?
        )
    ORDER BY s.nama_siswa
");

mysqli_stmt_bind_param(
    $st,
    'sssss',
    $like,
    $like,
    $like,
    $like,
    $like
);
mysqli_stmt_execute($st);
$siswa = mysqli_stmt_get_result($st);

$jumlah_kolom = $alumni ? 9 : 8;

$msg = $_GET['msg'] ?? '';
$pesan = [
    'tersimpan' => 'Data siswa berhasil disimpan.',
    'diubah'    => 'Data siswa berhasil diubah.',
    'dihapus'   => 'Data siswa berhasil dihapus.',
][$msg] ?? '';

// Ubah jenis kelamin orang tua (L/P) menjadi peran Ayah / Ibu
function peranOrtu($jk)
{
    $jk = strtolower(trim((string) $jk));

    if (in_array($jk, ['l', 'laki-laki', 'laki laki', 'pria'], true)) {
        return 'Ayah';
    }

    if (in_array($jk, ['p', 'perempuan', 'wanita'], true)) {
        return 'Ibu';
    }

    return '';
}

// Link untuk berpindah antara tabel Siswa Aktif dan Alumni
function linkStatus($statusBaru, $cari)
{
    $params = ['status' => $statusBaru];

    if ($cari !== '') {
        $params['cari'] = $cari;
    }

    return 'index.php?' . http_build_query($params);
}

include '../../templates/header.php';

?>

<?php include '../../templates/navbar.php'; ?>

<div class="d-flex">

    <?php include '../../templates/sidebar_admin.php'; ?>

    <div class="content">

        <style>
            .kotak-status {
                display: block;
                padding: 18px 20px;
                border-radius: 14px;
                border: 2px solid transparent;
                background: #fff;
                box-shadow: 0 4px 14px rgba(0, 0, 0, .07);
                color: inherit;
                text-decoration: none;
                transition: transform .15s, border-color .15s;
            }

            .kotak-status:hover {
                transform: translateY(-2px);
                color: inherit;
            }

            .kotak-status .label {
                font-size: 14px;
                color: #6c757d;
            }

            .kotak-status .angka {
                font-size: 32px;
                font-weight: 800;
                line-height: 1.2;
            }

            .kotak-status .catatan {
                font-size: 12px;
                color: #6c757d;
            }

            .kotak-aktif .angka { color: #198754; }
            .kotak-alumni .angka { color: #6c757d; }

            .kotak-aktif.dipilih {
                border-color: #198754;
                background: #f0faf4;
            }

            .kotak-alumni.dipilih {
                border-color: #6c757d;
                background: #f4f5f6;
            }
        </style>

        <!-- KOTAK SISWA AKTIF & ALUMNI (memilih tabel yang ditampilkan) -->
        <div class="row g-3 mb-4">

            <div class="col-md-6">
                <a href="<?= htmlspecialchars(linkStatus('Aktif', $cari)) ?>"
                   class="kotak-status kotak-aktif <?= !$alumni ? 'dipilih' : '' ?>">
                    <div class="label">Siswa Aktif</div>
                    <div class="angka"><?= $jumlah_aktif ?></div>
                    <div class="catatan">
                        <?= !$alumni
                            ? 'Sedang ditampilkan.'
                            : 'Klik untuk melihat tabel siswa aktif.' ?>
                    </div>
                </a>
            </div>

            <div class="col-md-6">
                <a href="<?= htmlspecialchars(linkStatus('Lulus', $cari)) ?>"
                   class="kotak-status kotak-alumni <?= $alumni ? 'dipilih' : '' ?>">
                    <div class="label">Alumni</div>
                    <div class="angka"><?= $jumlah_alumni ?></div>
                    <div class="catatan">
                        <?= $alumni
                            ? 'Sedang ditampilkan.'
                            : 'Klik untuk melihat tabel alumni.' ?>
                    </div>
                </a>
            </div>

        </div>

        <div class="card shadow border-0">

            <div class="card-body">

                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h3 class="mb-0">
                        <?= $alumni ? 'Data Alumni' : 'Data Siswa Aktif' ?>
                    </h3>
                    <a href="tambah.php" class="btn btn-primary">+ Tambah Siswa</a>
                </div>

                <form method="GET" class="mb-3">

                    <input type="hidden" name="status"
                           value="<?= htmlspecialchars($status) ?>">

                    <div class="input-group">
                        <input type="text" name="cari" class="form-control"
                               placeholder="<?= $alumni
                                   ? 'Cari nama alumni, NIS, orang tua, tahun masuk, atau tahun lulus'
                                   : 'Cari nama siswa, NIS, orang tua, atau tahun masuk' ?>"
                               value="<?= htmlspecialchars($cari) ?>">

                        <button class="btn btn-outline-secondary">Cari</button>

                        <?php if ($cari !== '') : ?>
                            <a href="index.php?status=<?= urlencode($status) ?>"
                               class="btn btn-outline-danger">Reset</a>
                        <?php endif; ?>
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-bordered table-hover align-middle">

                        <thead class="table-light">
                            <tr>
                                <th>No</th>
                                <th>NIS</th>
                                <th><?= $alumni ? 'Nama Alumni' : 'Nama Siswa' ?></th>
                                <th>Tempat, Tanggal Lahir</th>
                                <th>Jenis Kelamin</th>
                                <th>Nama Orang Tua</th>
                                <th>Tahun Masuk</th>
                                <?php if ($alumni) : ?>
                                    <th>Tahun Lulus</th>
                                <?php endif; ?>
                                <th style="width:80px">Aksi</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php $no = 1; ?>

                            <?php if (mysqli_num_rows($siswa) === 0) : ?>
                                <tr>
                                    <td colspan="<?= $jumlah_kolom ?>" class="text-center text-muted">
                                        <?= $alumni
                                            ? 'Data alumni tidak ditemukan.'
                                            : 'Data siswa aktif tidak ditemukan.' ?>
                                    </td>
                                </tr>
                            <?php endif; ?>

                            <?php while ($s = mysqli_fetch_assoc($siswa)) : ?>

                                <?php $peran = peranOrtu($s['jk_ortu'] ?? ''); ?>

                                <tr>
                                    <td><?= $no++ ?></td>

                                    <td>
                                        <?= htmlspecialchars($s['nis'] ?? '') ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($s['nama_siswa'] ?? '') ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($s['tempat_lahir'] ?? '') ?>

                                        <?php if (!empty($s['tanggal_lahir'])) : ?>
                                            , <?= date('d-m-Y', strtotime($s['tanggal_lahir'])) ?>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($s['jenis_kelamin'] ?? '') ?>
                                    </td>

                                    <td>
                                        <?php if (!empty($s['nama_ortu'])) : ?>
                                            <?= htmlspecialchars($s['nama_ortu']) ?>
                                            <?php if ($peran) : ?>
                                                <span class="badge <?= $peran === 'Ayah' ? 'bg-primary' : '' ?>"
                                                      <?= $peran === 'Ibu' ? 'style="background:#d6336c;"' : '' ?>>
                                                    <?= htmlspecialchars($peran) ?>
                                                </span>
                                            <?php endif; ?>
                                        <?php else : ?>
                                            <span class="text-muted">Belum terhubung</span>
                                        <?php endif; ?>
                                    </td>

                                    <td class="text-center">
                                        <?= htmlspecialchars($s['tahun_masuk'] ?? '-') ?>
                                    </td>

                                    <?php if ($alumni) : ?>
                                        <td class="text-center">
                                            <?= !empty($s['tahun_lulus'])
                                                ? htmlspecialchars($s['tahun_lulus'])
                                                : '-' ?>
                                        </td>
                                    <?php endif; ?>

                                    <td>
                                        <a href="edit.php?id=<?= (int)$s['id_siswa'] ?>"
                                           class="btn btn-sm btn-warning">
                                            Edit
                                        </a>
                                    </td>

                                </tr>

                            <?php endwhile; ?>

                        </tbody>
                    </table>
                </div>

            </div>
        </div>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    // Notifikasi hasil tambah dan ubah
    const params = new URLSearchParams(window.location.search);
    const msg = params.get('msg');

    const notifikasi = {
        tersimpan: {
            title: 'Berhasil!',
            text: 'Data siswa berhasil ditambahkan.',
            icon: 'success'
        },
        diubah: {
            title: 'Berhasil!',
            text: 'Data siswa berhasil diubah.',
            icon: 'success'
        },
        dihapus: {
            title: 'Berhasil!',
            text: 'Data siswa berhasil dihapus.',
            icon: 'success'
        }
    };

    if (msg && notifikasi[msg]) {
        Swal.fire({
            ...notifikasi[msg],
            confirmButtonText: 'OK',
            confirmButtonColor: '#2563eb'
        }).then(function() {
            // Pertahankan tabel (Aktif/Alumni) yang sedang dibuka
            params.delete('msg');
            const query = params.toString();
            window.history.replaceState(
                {},
                document.title,
                window.location.pathname + (query ? '?' + query : '')
            );
        });
    }

});
</script>

<?php include '../../templates/footer.php'; ?>