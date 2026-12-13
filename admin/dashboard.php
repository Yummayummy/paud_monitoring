
<?php

include '../config/auth.php';
include '../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Menghitung total data
$total_siswa = mysqli_num_rows(
    mysqli_query($conn, "SELECT id_siswa FROM siswa")
);

$total_guru = mysqli_num_rows(
    mysqli_query($conn, "SELECT id_guru FROM guru")
);

$total_ortu = mysqli_num_rows(
    mysqli_query($conn, "SELECT id_ortu FROM orang_tua")
);

// Mengambil 3 artikel parenting terbaru
$parenting = mysqli_query($conn, "
    SELECT *
    FROM parenting
    WHERE status = 'Aktif'
    ORDER BY tanggal_post DESC
    LIMIT 3
");

include '../templates/header.php';

?>

<style>
/* =========================
   DASHBOARD ADMIN
========================= */

.content {
    background: #f6f8fc;
    min-height: 100vh;
    padding: 28px 30px;
}

/* Header */

.dashboard-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 28px;
    flex-wrap: wrap;
}

.page-subtitle {
    color: #8b95a7;
    font-size: 13px;
    font-weight: 600;
    letter-spacing: .8px;
    text-transform: uppercase;
    margin-bottom: 5px;
}

.page-title {
    font-size: 27px;
    font-weight: 700;
    color: #202938;
    margin: 0;
}

.date-info {
    background: #fff;
    border: 1px solid #e9edf4;
    border-radius: 10px;
    padding: 10px 15px;
    color: #596579;
    font-size: 13px;
    display: flex;
    align-items: center;
    gap: 9px;
}

/* Statistik */

.stat-card {
    border: 1px solid #edf0f5;
    border-radius: 14px;
    background: #fff;
    height: 100%;
    transition: all .2s ease;
}

.stat-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 8px 22px rgba(30, 50, 80, .08);
}

.stat-card .card-body {
    padding: 21px;
}

.stat-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 17px;
}

.stat-icon {
    width: 46px;
    height: 46px;
    display: flex;
    justify-content: center;
    align-items: center;
    border-radius: 12px;
    font-size: 21px;
}

.icon-siswa {
    background: #e8f1ff;
    color: #2563eb;
}

.icon-guru {
    background: #e8f8f0;
    color: #15945b;
}

.icon-ortu {
    background: #fff2e6;
    color: #e58a2b;
}

.stat-label {
    font-size: 14px;
    color: #7b8495;
    font-weight: 500;
    margin-bottom: 5px;
}

.stat-value {
    font-size: 29px;
    font-weight: 700;
    color: #202938;
    margin: 0;
    line-height: 1.2;
}

.stat-footer {
    border-top: 1px solid #f0f2f6;
    padding-top: 12px;
    margin-top: 16px;
    font-size: 12px;
    color: #929bad;
}

/* Section */

.section-heading {
    font-size: 19px;
    font-weight: 700;
    color: #202938;
}

.section-description {
    font-size: 13px;
    color: #929bad;
    margin-top: 4px;
}

.link-see-all {
    text-decoration: none;
    color: #2563eb;
    font-size: 13px;
    font-weight: 600;
}

.link-see-all:hover {
    color: #1d4ed8;
    text-decoration: underline;
}

/* Parenting */

.parenting-card {
    border: 1px solid #edf0f5;
    border-radius: 14px;
    overflow: hidden;
    background: #fff;
    height: 100%;
    transition: all .2s ease;
}

.parenting-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 8px 22px rgba(30, 50, 80, .08);
}

.parenting-thumb {
    width: 100%;
    height: 185px;
    object-fit: cover;
    display: block;
}

.parenting-thumb-placeholder {
    height: 185px;
    background: linear-gradient(135deg, #dbeafe, #bfdbfe);
    display: flex;
    justify-content: center;
    align-items: center;
    color: #2563eb;
    font-size: 42px;
}

.parenting-card .card-body {
    padding: 19px;
}

.badge-kategori {
    display: inline-block;
    background: #edf4ff;
    color: #2563eb;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: .5px;
    text-transform: uppercase;
    padding: 6px 11px;
    border-radius: 20px;
}

.parenting-title {
    font-size: 17px;
    line-height: 1.4;
    font-weight: 700;
    color: #263247;
    margin: 13px 0 9px;
}

.parenting-desc {
    font-size: 13px;
    color: #8791a3;
    line-height: 1.7;
    min-height: 44px;
}

.parenting-meta {
    border-top: 1px solid #f0f2f6;
    padding-top: 13px;
    margin-top: 15px;
    display: flex;
    justify-content: space-between;
    gap: 8px;
    font-size: 11px;
    color: #929bad;
}

/* Empty state */

.empty-parenting {
    background: #fff;
    border: 1px dashed #dce2ec;
    border-radius: 14px;
    padding: 55px 20px;
    text-align: center;
    color: #8b95a7;
}

.empty-icon {
    font-size: 38px;
    margin-bottom: 13px;
}

/* Responsive */

@media (max-width: 768px) {
    .content {
        padding: 20px 15px;
    }

    .page-title {
        font-size: 23px;
    }

    .stat-card .card-body {
        padding: 17px;
    }

    .parenting-thumb,
    .parenting-thumb-placeholder {
        height: 170px;
    }
}
</style>

<?php include '../templates/navbar.php'; ?>

<div class="d-flex">

    <?php include '../templates/sidebar_admin.php'; ?>

    <main class="content flex-grow-1">

        <!-- HEADER -->
        <div class="dashboard-header">

            <div>
                <div class="page-subtitle">Selamat Datang</div>
                <h2 class="page-title">Dashboard Admin</h2>
                <p class="text-muted small mb-0 mt-2">
                    Ringkasan informasi pengelolaan PAUD Latansa.
                </p>
            </div>

            <div class="date-info">
                <span>📅</span>
                <span><?= date('d F Y'); ?></span>
            </div>

        </div>

        <!-- STATISTIK -->
        <div class="row g-3 mb-4">

            <!-- Total Siswa -->
            <div class="col-12 col-sm-6 col-xl-4">

                <div class="card stat-card">
                    <div class="card-body">

                        <div class="stat-top">
                            <div class="stat-icon icon-siswa">
                                <i class="bi bi-people-fill"></i>
                            </div>
                        </div>

                        <div class="stat-label">Total Siswa</div>

                        <p class="stat-value">
                            <?= number_format((int) $total_siswa, 0, ',', '.'); ?>
                        </p>

                        <div class="stat-footer">
                            Jumlah seluruh data siswa
                        </div>

                    </div>
                </div>

            </div>

            <!-- Total Guru -->
            <div class="col-12 col-sm-6 col-xl-4">

                <div class="card stat-card">
                    <div class="card-body">

                        <div class="stat-top">
                            <div class="stat-icon icon-guru">
                                <i class="bi bi-person-workspace"></i>
                            </div>
                        </div>

                        <div class="stat-label">Total Guru</div>

                        <p class="stat-value">
                            <?= number_format((int) $total_guru, 0, ',', '.'); ?>
                        </p>

                        <div class="stat-footer">
                            Jumlah seluruh data guru
                        </div>

                    </div>
                </div>

            </div>

            <!-- Total Orang Tua -->
            <div class="col-12 col-sm-6 col-xl-4">

                <div class="card stat-card">
                    <div class="card-body">

                        <div class="stat-top">
                            <div class="stat-icon icon-ortu">
                                <i class="bi bi-person-heart"></i>
                            </div>
                        </div>

                        <div class="stat-label">Total Orang Tua</div>

                        <p class="stat-value">
                            <?= number_format((int) $total_ortu, 0, ',', '.'); ?>
                        </p>

                        <div class="stat-footer">
                            Jumlah seluruh data orang tua
                        </div>

                    </div>
                </div>

            </div>

        </div>

        <!-- PARENTING -->
        <div class="d-flex justify-content-between align-items-center mt-5 mb-3 flex-wrap gap-2">

            <div>
                <h4 class="section-heading mb-0">
                    Artikel Parenting
                </h4>

                <div class="section-description">
                    Artikel informasi parenting terbaru.
                </div>
            </div>

            <a href="/paud-monitoring/admin/parenting/index.php"
               class="link-see-all">
                Lihat Semua <i class="bi bi-arrow-right"></i>
            </a>

        </div>

        <div class="row g-3">

            <?php if ($parenting && mysqli_num_rows($parenting) > 0): ?>

                <?php while ($data = mysqli_fetch_assoc($parenting)): ?>

                    <?php
                    $deskripsi = trim(strip_tags($data['deskripsi'] ?? ''));
                    $deskripsi = mb_substr($deskripsi, 0, 100);
                    ?>

                    <div class="col-12 col-md-6 col-xl-4">

                        <div class="card parenting-card">

                            <?php if (!empty($data['foto'])): ?>

                                <img
                                    src="../uploads/parenting/<?= htmlspecialchars($data['foto'], ENT_QUOTES, 'UTF-8'); ?>"
                                    class="parenting-thumb"
                                    alt="<?= htmlspecialchars($data['judul'], ENT_QUOTES, 'UTF-8'); ?>"
                                >

                            <?php else: ?>

                                <div class="parenting-thumb-placeholder">
                                    <i class="bi bi-journal-text"></i>
                                </div>

                            <?php endif; ?>

                            <div class="card-body">

                                <span class="badge-kategori">
                                    <?= htmlspecialchars($data['kategori'] ?? 'Umum'); ?>
                                </span>

                                <h5 class="parenting-title">
                                    <?= htmlspecialchars($data['judul']); ?>
                                </h5>

                                <p class="parenting-desc mb-0">
                                    <?= htmlspecialchars($deskripsi); ?>
                                    <?= mb_strlen(trim(strip_tags($data['deskripsi'] ?? ''))) > 100 ? '...' : ''; ?>
                                </p>

                                <div class="parenting-meta">

                                    <span>
                                        <i class="bi bi-person"></i>
                                        <?= htmlspecialchars($data['nama_penulis'] ?? '-'); ?>
                                    </span>

                                    <span>
                                        <i class="bi bi-calendar3"></i>
                                        <?= !empty($data['tanggal_post'])
                                            ? date('d M Y', strtotime($data['tanggal_post']))
                                            : '-'; ?>
                                    </span>

                                </div>

                            </div>

                        </div>

                    </div>

                <?php endwhile; ?>

            <?php else: ?>

                <div class="col-12">

                    <div class="empty-parenting">

                        <div class="empty-icon">
                            <i class="bi bi-journal-x"></i>
                        </div>

                        <div class="fw-semibold mb-1">
                            Belum ada artikel parenting
                        </div>

                        <div class="small">
                            Artikel parenting yang berstatus aktif akan ditampilkan di sini.
                        </div>

                    </div>

                </div>

            <?php endif; ?>

        </div>

    </main>

</div>
<link rel="stylesheet"
      href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

<?php include '../templates/footer.php'; ?>
