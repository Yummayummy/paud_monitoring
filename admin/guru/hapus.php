
<?php

include '../../config/auth.php';
include '../../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Token CSRF untuk hapus
if (empty($_SESSION['csrf_hapus'])) {
    $_SESSION['csrf_hapus'] = bin2hex(random_bytes(32));
}

// Ambil pesan flash
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// Ambil data guru
$query = mysqli_query($conn, "
    SELECT
        id_guru,
        nama_guru,
        nip,
        jabatan,
        pendidikan_terakhir,
        alamat,
        no_hp,
        status
    FROM guru
    ORDER BY nama_guru ASC
");

$dataGuru = [];

if ($query) {
    while ($row = mysqli_fetch_assoc($query)) {
        $dataGuru[] = $row;
    }
}

// Statistik
$totalGuru = count($dataGuru);
$totalAktif = 0;
$totalNonaktif = 0;

foreach ($dataGuru as $guru) {
    if ($guru['status'] === 'aktif') {
        $totalAktif++;
    } else {
        $totalNonaktif++;
    }
}

include '../../templates/header.php';

?>

<style>

/* HALAMAN */
.guru-page {
    padding: 28px;
    background: #f5f7fb;
    min-height: 100vh;
    font-size: 16px;
}

/* HEADER */
.guru-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 28px;
}

.guru-title {
    font-size: 30px;
    font-weight: 700;
    color: #1e293b;
    margin-bottom: 8px;
}

.guru-subtitle {
    font-size: 16px;
    color: #64748b;
    margin-bottom: 0;
}

/* TOMBOL */
.guru-page .btn {
    font-size: 15px;
    font-weight: 600;
    padding: 11px 18px;
    border-radius: 9px;
}

/* STATISTIK */
.guru-stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 20px;
    margin-bottom: 28px;
}

.guru-stat-card {
    background: #fff;
    padding: 23px;
    border-radius: 14px;
    box-shadow: 0 3px 12px rgba(0,0,0,.05);
    border: 1px solid #edf0f5;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.stat-label {
    font-size: 16px;
    color: #64748b;
    margin-bottom: 10px;
}

.stat-number {
    font-size: 32px;
    font-weight: 700;
    color: #1e293b;
}

.guru-stat-icon {
    width: 52px;
    height: 52px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 24px;
}

.icon-total {
    background: #dbeafe;
    color: #2563eb;
}

.icon-aktif {
    background: #dcfce7;
    color: #16a34a;
}

.icon-nonaktif {
    background: #fee2e2;
    color: #dc2626;
}

/* KARTU TABEL */
.guru-table-card {
    background: #fff;
    border-radius: 14px;
    padding: 24px;
    box-shadow: 0 3px 12px rgba(0,0,0,.05);
    border: 1px solid #edf0f5;
}

.guru-table-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 22px;
}

.guru-table-title {
    font-size: 21px;
    font-weight: 700;
    color: #1e293b;
}

/* PENCARIAN */
.guru-search {
    width: 300px;
    max-width: 100%;
    position: relative;
}

.guru-search input {
    width: 100%;
    padding: 12px 15px 12px 42px;
    font-size: 15px;
    border: 1px solid #dbe2ea;
    border-radius: 9px;
    outline: none;
}

.guru-search input:focus {
    border-color: #3b82f6;
    box-shadow: 0 0 0 3px rgba(59,130,246,.12);
}

.guru-search i {
    position: absolute;
    left: 14px;
    top: 50%;
    transform: translateY(-50%);
    color: #94a3b8;
    font-size: 17px;
}

/* TABEL */
.guru-table-wrapper {
    width: 100%;
    overflow-x: auto;
}

.guru-table {
    width: 100%;
    min-width: 1100px;
    border-collapse: collapse;
}

.guru-table thead th {
    background: #f8fafc;
    color: #475569;
    font-size: 15px;
    font-weight: 700;
    padding: 17px 15px;
    border-bottom: 1px solid #e2e8f0;
    white-space: nowrap;
}

.guru-table tbody td {
    font-size: 15px;
    color: #334155;
    padding: 17px 15px;
    border-bottom: 1px solid #f1f5f9;
    vertical-align: middle;
}

.guru-table tbody tr:hover {
    background: #f8fafc;
}

.guru-name {
    font-size: 16px;
    font-weight: 600;
    color: #1e293b;
}

/* STATUS */
.status-badge {
    display: inline-block;
    padding: 8px 13px;
    border-radius: 20px;
    font-size: 14px;
    font-weight: 600;
}

.status-aktif {
    background: #dcfce7;
    color: #15803d;
}

.status-nonaktif {
    background: #fee2e2;
    color: #b91c1c;
}

/* TOMBOL AKSI */
.guru-action {
    display: flex;
    gap: 8px;
    align-items: center;
}

.guru-action a,
.guru-action button {
    width: 38px;
    height: 38px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border: none;
    border-radius: 8px;
    font-size: 17px;
    cursor: pointer;
    text-decoration: none;
}

.btn-edit {
    background: #dbeafe;
    color: #2563eb;
}

.btn-delete {
    background: #fee2e2;
    color: #dc2626;
}

/* DATA KOSONG */
.guru-empty {
    text-align: center;
    padding: 35px 15px;
    color: #64748b;
    font-size: 16px;
}

/* MODAL HAPUS */
.modal-hapus .modal-content {
    border: none;
    border-radius: 18px;
    overflow: hidden;
}

.modal-hapus .modal-header {
    position: relative;
    justify-content: center;
    padding: 20px 50px;
    border-bottom: none;
}

.modal-hapus .modal-title {
    width: 100%;
    text-align: center;
    font-size: 22px;
    font-weight: 800;
    text-transform: uppercase;
    color: #dc3545;
}

.modal-hapus .btn-close {
    position: absolute;
    right: 20px;
    top: 20px;
}

.modal-hapus .modal-body {
    text-align: center;
    padding: 15px 25px 20px;
    font-size: 16px;
    color: #475569;
}

.modal-hapus .icon-peringatan {
    font-size: 48px;
    color: #f59e0b;
    margin-bottom: 20px;
}

.modal-hapus .nama-guru-hapus {
    display: block;
    font-size: 21px;
    font-weight: 700;
    color: #334155;
    margin: 8px 0;
}

.modal-hapus .pesan-peringatan {
    font-size: 14px;
    color: #6b7280;
    margin-top: 10px;
}

.modal-hapus .modal-footer {
    justify-content: center;
    border-top: none;
    padding: 5px 20px 25px;
    gap: 8px;
}

.modal-hapus .modal-footer .btn {
    min-width: 115px;
    font-size: 15px;
    font-weight: 600;
    padding: 10px 18px;
    border-radius: 8px;
}

/* RESPONSIF */
@media (max-width: 768px) {

    .guru-page {
        padding: 18px;
    }

    .guru-title {
        font-size: 25px;
    }

    .guru-stats {
        grid-template-columns: 1fr;
    }

    .guru-table-card {
        padding: 16px;
    }

    .guru-table-header {
        align-items: flex-start;
    }

    .guru-search {
        width: 100%;
    }
}

</style>

<?php include '../../templates/navbar.php'; ?>

<div class="d-flex">

    <?php include '../../templates/sidebar_admin.php'; ?>

    <div class="content w-100">

        <div class="guru-page">

            <!-- HEADER -->
            <div class="guru-header">

                <div>
                    <h3 class="guru-title">Data Guru</h3>

                    <p class="guru-subtitle">
                        Kelola informasi data guru PAUD Latansa.
                    </p>
                </div>

                <a href="tambah.php" class="btn btn-primary">
                    <i class="bi bi-plus-lg me-1"></i>
                    Tambah Guru
                </a>

            </div>

            <!-- PESAN FLASH -->
            <?php if ($flash) : ?>
                <div class="alert alert-<?= htmlspecialchars($flash['type']) ?> alert-dismissible fade show">
                    <?= htmlspecialchars($flash['msg']) ?>

                    <button type="button"
                            class="btn-close"
                            data-bs-dismiss="alert">
                    </button>
                </div>
            <?php endif; ?>

            <!-- STATISTIK -->
            <div class="guru-stats">

                <div class="guru-stat-card">

                    <div>
                        <div class="stat-label">Total Guru</div>
                        <div class="stat-number"><?= $totalGuru ?></div>
                    </div>

                    <div class="guru-stat-icon icon-total">
                        <i class="bi bi-people-fill"></i>
                    </div>

                </div>

                <div class="guru-stat-card">

                    <div>
                        <div class="stat-label">Guru Aktif</div>
                        <div class="stat-number"><?= $totalAktif ?></div>
                    </div>

                    <div class="guru-stat-icon icon-aktif">
                        <i class="bi bi-person-check-fill"></i>
                    </div>

                </div>

                <div class="guru-stat-card">

                    <div>
                        <div class="stat-label">Guru Nonaktif</div>
                        <div class="stat-number"><?= $totalNonaktif ?></div>
                    </div>

                    <div class="guru-stat-icon icon-nonaktif">
                        <i class="bi bi-person-dash-fill"></i>
                    </div>

                </div>

            </div>

            <!-- TABEL DATA GURU -->
            <div class="guru-table-card">

                <div class="guru-table-header">

                    <h5 class="guru-table-title mb-0">
                        Daftar Guru
                    </h5>

                    <div class="guru-search">
                        <i class="bi bi-search"></i>

                        <input
                            type="text"
                            id="searchGuru"
                            placeholder="Cari nama, NIP, atau jabatan..."
                        >
                    </div>

                </div>

                <div class="guru-table-wrapper">

                    <table class="guru-table" id="tabelGuru">

                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Nama Guru</th>
                                <th>NIP</th>
                                <th>Jabatan</th>
                                <th>Pendidikan Terakhir</th>
                                <th>Alamat</th>
                                <th>No HP</th>
                                <th>Status</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>

                        <tbody id="isiTabelGuru">

                            <?php if (!empty($dataGuru)) : ?>

                                <?php $no = 1; ?>

                                <?php foreach ($dataGuru as $data) : ?>

                                    <tr class="baris-guru">

                                        <td><?= $no++ ?></td>

                                        <td>
                                            <span class="guru-name">
                                                <?= htmlspecialchars($data['nama_guru'] ?? '-') ?>
                                            </span>
                                        </td>

                                        <td>
                                            <?= htmlspecialchars(($data['nip'] ?? '') ?: '-') ?>
                                        </td>

                                        <td>
                                            <?= htmlspecialchars(($data['jabatan'] ?? '') ?: '-') ?>
                                        </td>

                                        <td>
                                            <?= htmlspecialchars(($data['pendidikan_terakhir'] ?? '') ?: '-') ?>
                                        </td>

                                        <td>
                                            <?= htmlspecialchars(($data['alamat'] ?? '') ?: '-') ?>
                                        </td>

                                        <td>
                                            <?= htmlspecialchars(($data['no_hp'] ?? '') ?: '-') ?>
                                        </td>

                                        <td>

                                            <?php if ($data['status'] === 'aktif') : ?>

                                                <span class="status-badge status-aktif">
                                                    Aktif
                                                </span>

                                            <?php else : ?>

                                                <span class="status-badge status-nonaktif">
                                                    Nonaktif
                                                </span>

                                            <?php endif; ?>

                                        </td>

                                        <td>

                                            <div class="guru-action">

                                                <!-- EDIT -->
                                                <a
                                                    href="edit.php?id=<?= (int)$data['id_guru'] ?>"
                                                    class="btn-edit"
                                                    title="Edit Guru"
                                                >
                                                    <i class="bi bi-pencil-square"></i>
                                                </a>

                                                <!-- HAPUS -->
                                                <button
                                                    type="button"
                                                    class="btn-delete tombol-hapus"
                                                    data-id="<?= (int)$data['id_guru'] ?>"
                                                    data-nama="<?= htmlspecialchars($data['nama_guru'], ENT_QUOTES, 'UTF-8') ?>"
                                                    title="Hapus Guru"
                                                >
                                                    <i class="bi bi-trash"></i>
                                                </button>

                                            </div>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php else : ?>

                                <tr>
                                    <td colspan="9" class="guru-empty">
                                        Belum ada data guru.
                                    </td>
                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                    <div id="hasilKosong"
                         class="guru-empty"
                         style="display:none;">
                        Data guru yang dicari tidak ditemukan.
                    </div>

                </div>

            </div>

        </div>

    </div>

</div>

<!-- MODAL KONFIRMASI HAPUS -->
<div
    class="modal fade modal-hapus"
    id="modalHapus"
    tabindex="-1"
    aria-labelledby="modalHapusLabel"
    aria-hidden="true"
>
    <div class="modal-dialog modal-dialog-centered">

        <div class="modal-content">

            <!-- JUDUL POPUP -->
            <div class="modal-header">

                <h5 class="modal-title" id="modalHapusLabel">
                    Konfirmasi Hapus
                </h5>

                <button
                    type="button"
                    class="btn-close"
                    data-bs-dismiss="modal"
                    aria-label="Tutup"
                ></button>

            </div>

            <!-- ISI POPUP -->
            <div class="modal-body">

                <div class="icon-peringatan">
                    <i class="bi bi-exclamation-circle"></i>
                </div>

                <p class="mb-1">
                    Anda yakin ingin menghapus data guru?
                </p>

                <span class="nama-guru-hapus" id="namaGuruHapus">
                    Nama Guru
                </span>

                <p class="pesan-peringatan">
                    Data yang sudah dihapus tidak dapat dikembalikan.
                </p>

            </div>

            <!-- TOMBOL POPUP -->
            <div class="modal-footer">

                <button
                    type="button"
                    class="btn btn-light"
                    data-bs-dismiss="modal"
                >
                    Batal
                </button>

                <form action="hapus.php" method="POST" id="formHapus">

                    <input type="hidden" name="id" id="idGuruHapus">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars($_SESSION['csrf_hapus']) ?>"
                    >

                    <button type="submit" class="btn btn-danger">
                        Ya, Hapus
                    </button>

                </form>

            </div>

        </div>

    </div>
</div>

<script>

// PENCARIAN DATA GURU
document.addEventListener('DOMContentLoaded', function () {

    const inputSearch = document.getElementById('searchGuru');
    const barisGuru = document.querySelectorAll('.baris-guru');
    const hasilKosong = document.getElementById('hasilKosong');

    if (inputSearch) {

        inputSearch.addEventListener('input', function () {

            const keyword = this.value.toLowerCase().trim();
            let jumlahTampil = 0;

            barisGuru.forEach(function (baris) {

                const teks = baris.textContent.toLowerCase();
                const cocok = teks.includes(keyword);

                baris.style.display = cocok ? '' : 'none';

                if (cocok) {
                    jumlahTampil++;
                }

            });

            if (hasilKosong) {
                hasilKosong.style.display =
                    (barisGuru.length > 0 && jumlahTampil === 0)
                    ? 'block'
                    : 'none';
            }

        });

    }

    // MODAL KONFIRMASI HAPUS
    const modalElement = document.getElementById('modalHapus');

    if (!modalElement || typeof bootstrap === 'undefined') {
        return;
    }

    const modalHapus = new bootstrap.Modal(modalElement);

    const tombolHapus = document.querySelectorAll('.tombol-hapus');

    const idGuruHapus = document.getElementById('idGuruHapus');
    const namaGuruHapus = document.getElementById('namaGuruHapus');

    tombolHapus.forEach(function (tombol) {

        tombol.addEventListener('click', function () {

            const id = this.getAttribute('data-id');
            const nama = this.getAttribute('data-nama');

            idGuruHapus.value = id;
            namaGuruHapus.textContent = nama;

            modalHapus.show();

        });

    });

});

</script>

<?php include '../../templates/footer.php'; ?>
