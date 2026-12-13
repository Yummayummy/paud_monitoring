<?php

include '../../config/auth.php';
include '../../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_hapus'])) {
    $_SESSION['csrf_hapus'] = bin2hex(random_bytes(32));
}

// Pesan flash
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// Ambil seluruh data guru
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
$totalGuru = 0;
$totalAktif = 0;
$totalNonaktif = 0;

while ($row = mysqli_fetch_assoc($query)) {
    $dataGuru[] = $row;
    $totalGuru++;

    if ($row['status'] === 'aktif') {
        $totalAktif++;
    } else {
        $totalNonaktif++;
    }
}

include '../../templates/header.php';

?>

<?php include '../../templates/navbar.php'; ?>

<style>
/* =========================================
   HALAMAN DATA GURU
========================================= */

.content {
    background: #f5f7fb;
    min-height: 100vh;
}

.guru-page {
    padding-bottom: 30px;
}

/* Header */
.guru-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 25px;
}

.guru-title {
    font-size: 25px;
    font-weight: 700;
    color: #1e293b;
    margin-bottom: 5px;
}

.guru-subtitle {
    color: #64748b;
    font-size: 13px;
    margin: 0;
}

.btn-tambah-guru {
    background: #2563eb;
    color: #fff;
    border: none;
    padding: 11px 18px;
    border-radius: 9px;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: .2s;
}

.btn-tambah-guru:hover {
    background: #1d4ed8;
    color: #fff;
    transform: translateY(-1px);
}

/* Statistik */
.guru-stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 24px;
}

.guru-stat-card {
    background: #fff;
    border: 1px solid #edf0f5;
    border-radius: 13px;
    padding: 19px;
    display: flex;
    align-items: center;
    gap: 15px;
    box-shadow: 0 2px 8px rgba(15, 23, 42, .035);
}

.guru-stat-icon {
    width: 47px;
    height: 47px;
    border-radius: 12px;
    display: flex;
    justify-content: center;
    align-items: center;
    font-size: 21px;
    flex-shrink: 0;
}

.icon-total {
    background: #eff6ff;
    color: #2563eb;
}

.icon-aktif {
    background: #ecfdf5;
    color: #059669;
}

.icon-nonaktif {
    background: #fff7ed;
    color: #ea580c;
}

.guru-stat-label {
    color: #64748b;
    font-size: 12px;
    margin-bottom: 4px;
}

.guru-stat-number {
    color: #1e293b;
    font-size: 24px;
    font-weight: 700;
    line-height: 1.2;
}

/* Card tabel */
.guru-table-card {
    background: #fff;
    border: 1px solid #edf0f5;
    border-radius: 13px;
    box-shadow: 0 2px 8px rgba(15, 23, 42, .035);
    overflow: hidden;
}

.guru-table-header {
    padding: 20px 22px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
    border-bottom: 1px solid #edf0f5;
}

.guru-table-heading {
    font-size: 16px;
    font-weight: 700;
    color: #1e293b;
    margin: 0 0 4px;
}

.guru-table-description {
    font-size: 12px;
    color: #94a3b8;
    margin: 0;
}

/* Pencarian */
.guru-search {
    position: relative;
    width: 270px;
    max-width: 100%;
}

.guru-search input {
    width: 100%;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 10px 12px 10px 36px;
    font-size: 12px;
    outline: none;
    transition: .2s;
}

.guru-search input:focus {
    border-color: #60a5fa;
    box-shadow: 0 0 0 3px rgba(37, 99, 235, .08);
}

.guru-search span {
    position: absolute;
    left: 12px;
    top: 50%;
    transform: translateY(-50%);
    color: #94a3b8;
}

/* Tabel */
.guru-table-wrapper {
    overflow-x: auto;
}

.guru-table {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
    margin: 0;
    min-width: 1050px;
}

.guru-table thead th {
    background: #f8fafc;
    color: #64748b;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .35px;
    padding: 14px 15px;
    border-bottom: 1px solid #edf0f5;
    white-space: nowrap;
}

.guru-table tbody td {
    padding: 15px;
    font-size: 12px;
    color: #475569;
    border-bottom: 1px solid #f1f5f9;
    vertical-align: middle;
}

.guru-table tbody tr:last-child td {
    border-bottom: none;
}

.guru-table tbody tr:hover {
    background: #f8fbff;
}

.nomor-guru {
    color: #94a3b8;
    font-weight: 600;
}

.guru-name {
    font-weight: 600;
    color: #1e293b;
    font-size: 13px;
}

.guru-info {
    font-size: 11px;
    color: #94a3b8;
    margin-top: 3px;
}

.guru-address {
    max-width: 200px;
    white-space: normal;
    line-height: 1.6;
}

/* Badge status */
.status-guru {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 600;
}

.status-guru::before {
    content: '';
    width: 6px;
    height: 6px;
    border-radius: 50%;
}

.status-aktif {
    color: #047857;
    background: #ecfdf5;
}

.status-aktif::before {
    background: #10b981;
}

.status-nonaktif {
    color: #b45309;
    background: #fff7ed;
}

.status-nonaktif::before {
    background: #f59e0b;
}

/* Tombol aksi */
.guru-actions {
    display: flex;
    gap: 6px;
}

.btn-guru-action {
    width: 32px;
    height: 32px;
    border-radius: 7px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border: none;
    text-decoration: none;
    font-size: 13px;
    transition: .2s;
}

.btn-edit-guru {
    background: #eff6ff;
    color: #2563eb;
}

.btn-edit-guru:hover {
    background: #dbeafe;
    color: #1d4ed8;
}

.btn-hapus-guru {
    background: #fef2f2;
    color: #dc2626;
}

.btn-hapus-guru:hover {
    background: #fee2e2;
    color: #b91c1c;
}

/* Footer tabel */
.guru-table-footer {
    padding: 14px 20px;
    border-top: 1px solid #edf0f5;
    font-size: 12px;
    color: #94a3b8;
}

/* Data kosong */
.guru-empty {
    text-align: center;
    padding: 45px 20px !important;
    color: #94a3b8 !important;
}

.guru-empty-icon {
    font-size: 35px;
    margin-bottom: 10px;
}

/* =========================================
   MODAL KONFIRMASI HAPUS
========================================= */

#modalHapus .modal-content {
    border-radius: 16px !important;
    border: none !important;
    overflow: hidden;
}

/* Posisi judul di tengah */
#modalHapus .modal-header {
    position: relative !important;
    display: flex !important;
    justify-content: center !important;
    align-items: center !important;
    padding: 20px 50px 10px !important;
    border: none !important;
}

/* Judul merah, tebal, kapital */
#modalHapus #modalHapusLabel {
    display: block !important;
    width: 100% !important;
    margin: 0 !important;
    text-align: center !important;
    font-size: 21px !important;
    font-weight: 800 !important;
    text-transform: uppercase !important;
    color: #dc3545 !important;
}

/* Tombol silang di kanan */
#modalHapus .btn-close {
    position: absolute !important;
    right: 18px !important;
    top: 18px !important;
    margin: 0 !important;
}

/* Isi modal */
#modalHapus .modal-body {
    text-align: center !important;
    padding: 15px 25px 20px !important;
}

#modalHapus .icon-peringatan {
    font-size: 48px;
    color: #f59e0b;
    margin-bottom: 18px;
}

#modalHapus .nama-guru-hapus {
    display: block;
    font-size: 21px;
    font-weight: 700;
    color: #334155;
    margin: 8px 0;
}

#modalHapus .pesan-peringatan {
    font-size: 14px;
    color: #6b7280;
    margin-top: 10px;
}

#modalHapus .modal-footer {
    justify-content: center !important;
    border: none !important;
    padding: 5px 20px 25px !important;
    gap: 8px;
}

#modalHapus .modal-footer .btn {
    min-width: 115px;
    font-size: 14px;
    font-weight: 600;
    padding: 10px 18px;
    border-radius: 8px;
}

/* Responsif */
@media (max-width: 768px) {
    .guru-stats {
        grid-template-columns: 1fr;
        gap: 10px;
    }

    .guru-header {
        align-items: flex-start;
    }

    .guru-table-header {
        align-items: stretch;
    }

    .guru-search {
        width: 100%;
    }

    .guru-title {
        font-size: 21px;
    }
}
</style>

<div class="d-flex">

<?php include '../../templates/sidebar_admin.php'; ?>

<div class="content w-100">

<div class="guru-page">

    <!-- HEADER -->
    <div class="guru-header">

        <div>
            <h3 class="guru-title">Data Guru</h3>
            <p class="guru-subtitle">
                Kelola informasi dan data tenaga pendidik PAUD Latansa.
            </p>
        </div>

        <a href="tambah.php" class="btn-tambah-guru">
            <i class="bi bi-plus-lg"></i>
            Tambah Guru
        </a>

    </div>

    <!-- FLASH MESSAGE -->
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

            <div class="guru-stat-icon icon-total">
                <i class="bi bi-people"></i>
            </div>

            <div>
                <div class="guru-stat-label">Total Guru</div>
                <div class="guru-stat-number"><?= $totalGuru ?></div>
            </div>

        </div>

        <div class="guru-stat-card">

            <div class="guru-stat-icon icon-aktif">
                <i class="bi bi-person-check"></i>
            </div>

            <div>
                <div class="guru-stat-label">Guru Aktif</div>
                <div class="guru-stat-number"><?= $totalAktif ?></div>
            </div>

        </div>

        <div class="guru-stat-card">

            <div class="guru-stat-icon icon-nonaktif">
                <i class="bi bi-person-dash"></i>
            </div>

            <div>
                <div class="guru-stat-label">Guru Nonaktif</div>
                <div class="guru-stat-number"><?= $totalNonaktif ?></div>
            </div>

        </div>

    </div>

    <!-- TABEL GURU -->
    <div class="guru-table-card">

        <div class="guru-table-header">

            <div>
                <h5 class="guru-table-heading">Daftar Guru</h5>
                <p class="guru-table-description">
                    Informasi lengkap tenaga pendidik.
                </p>
            </div>

            <div class="guru-search">

                <span>
                    <i class="bi bi-search"></i>
                </span>

                <input
                    type="text"
                    id="searchGuru"
                    placeholder="Cari nama, NIP, atau jabatan..."
                >

            </div>

        </div>

        <div class="guru-table-wrapper">

            <table class="guru-table">

                <thead>
                    <tr>
                        <th>No</th>
                        <th>Nama Guru</th>
                        <th>NIP</th>
                        <th>Jabatan</th>
                        <th>Pendidikan</th>
                        <th>Alamat</th>
                        <th>No HP</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody id="tabelGuru">

                <?php if (!empty($dataGuru)) : ?>

                    <?php $no = 1; ?>

                    <?php foreach ($dataGuru as $data) : ?>

                        <tr class="baris-guru">

                            <td class="nomor-guru">
                                <?= $no++ ?>
                            </td>

                            <td>
                                <div class="guru-name">
                                    <?= htmlspecialchars($data['nama_guru'] ?? '-') ?>
                                </div>
                            </td>

                            <td>
                                <?= htmlspecialchars($data['nip'] ?: '-') ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($data['jabatan'] ?: '-') ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($data['pendidikan_terakhir'] ?: '-') ?>
                            </td>

                            <td>
                                <div class="guru-address">
                                    <?= htmlspecialchars($data['alamat'] ?: '-') ?>
                                </div>
                            </td>

                            <td>
                                <?= htmlspecialchars($data['no_hp'] ?: '-') ?>
                            </td>

                            <td>

                                <?php if ($data['status'] === 'aktif') : ?>

                                    <span class="status-guru status-aktif">
                                        Aktif
                                    </span>

                                <?php else : ?>

                                    <span class="status-guru status-nonaktif">
                                        Nonaktif
                                    </span>

                                <?php endif; ?>

                            </td>

                            <td>

                                <div class="guru-actions">

                                    <a
                                        href="edit.php?id=<?= (int) $data['id_guru'] ?>"
                                        class="btn-guru-action btn-edit-guru"
                                        title="Edit Guru"
                                    >
                                        <i class="bi bi-pencil-square"></i>
                                    </a>

                                    <button
                                        type="button"
                                        class="btn-guru-action btn-hapus-guru btn-hapus"
                                        data-id="<?= (int) $data['id_guru'] ?>"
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

                            <div class="guru-empty-icon">
                                <i class="bi bi-people"></i>
                            </div>

                            <div class="fw-semibold">
                                Belum ada data guru
                            </div>

                            <small>
                                Silakan tambahkan data guru terlebih dahulu.
                            </small>

                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

            <div id="hasilKosong" class="guru-empty" style="display:none;">
                <i class="bi bi-search" style="font-size:28px;"></i>
                <div class="mt-2 fw-semibold">Data tidak ditemukan</div>
                <small>Coba gunakan kata kunci pencarian lain.</small>
            </div>

        </div>

        <div class="guru-table-footer">
            Menampilkan <strong id="jumlahTampil"><?= $totalGuru ?></strong>
            dari <strong><?= $totalGuru ?></strong> data guru
        </div>

    </div>

</div>

</div>
</div>


<!-- =====================================
     MODAL KONFIRMASI HAPUS
===================================== -->

<div class="modal fade"
     id="modalHapus"
     tabindex="-1"
     aria-labelledby="modalHapusLabel"
     aria-hidden="true">

    <div class="modal-dialog modal-dialog-centered">

        <div class="modal-content">

            <!-- JUDUL POPUP -->
            <div class="modal-header">

                <h5 class="modal-title" id="modalHapusLabel">
                    KONFIRMASI HAPUS
                </h5>

                <button type="button"
                        class="btn-close"
                        data-bs-dismiss="modal"
                        aria-label="Tutup">
                </button>

            </div>

            <!-- ISI POPUP -->
            <div class="modal-body">

                <div class="icon-peringatan">
                    <i class="bi bi-exclamation-circle"></i>
                </div>

                <p class="mb-1">
                    Anda yakin ingin menghapus data guru?
                </p>

                <span class="nama-guru-hapus" id="namaGuruHapus"></span>

                <p class="pesan-peringatan">
                    Data yang sudah dihapus tidak dapat dikembalikan.
                </p>

            </div>

            <!-- TOMBOL POPUP -->
            <form method="POST" action="hapus.php">

                <input type="hidden"
                       name="id"
                       id="idGuruHapus">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= htmlspecialchars($_SESSION['csrf_hapus']) ?>">

                <div class="modal-footer">

                    <button type="button"
                            class="btn btn-light"
                            data-bs-dismiss="modal">
                        Batal
                    </button>

                    <button type="submit"
                            class="btn btn-danger">
                        Ya, Hapus
                    </button>

                </div>

            </form>

        </div>

    </div>

</div>


<script>
document.addEventListener('DOMContentLoaded', function () {

    // =====================================
    // PENCARIAN DATA GURU
    // =====================================

    const searchInput = document.getElementById('searchGuru');
    const barisGuru = document.querySelectorAll('.baris-guru');
    const jumlahTampil = document.getElementById('jumlahTampil');
    const hasilKosong = document.getElementById('hasilKosong');

    searchInput.addEventListener('input', function () {

        const keyword = this.value.toLowerCase().trim();
        let jumlah = 0;

        barisGuru.forEach(function (baris) {

            const teks = baris.textContent.toLowerCase();
            const cocok = teks.includes(keyword);

            baris.style.display = cocok ? '' : 'none';

            if (cocok) {
                jumlah++;
            }

        });

        jumlahTampil.textContent = jumlah;

        hasilKosong.style.display =
            jumlah === 0 && barisGuru.length > 0 ? 'block' : 'none';

    });


    // =====================================
    // MODAL KONFIRMASI HAPUS
    // =====================================

    const modalEl = document.getElementById('modalHapus');

    if (typeof bootstrap === 'undefined') {
        console.error('Bootstrap JavaScript belum dimuat.');
        return;
    }

    const modal = new bootstrap.Modal(modalEl);

    document.querySelectorAll('.btn-hapus').forEach(function (btn) {

        btn.addEventListener('click', function () {

            document.getElementById('idGuruHapus').value =
                this.dataset.id;

            document.getElementById('namaGuruHapus').textContent =
                this.dataset.nama;

            modal.show();

        });

    });

});
</script>

<?php include '../../templates/footer.php'; ?>
