<?php

include '../../config/auth.php';
include '../../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_parenting'])) {
    $_SESSION['csrf_parenting'] = bin2hex(random_bytes(32));
}

// Pesan sekali tampil (dari arsip / pulihkan / dll)
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$query = mysqli_query($conn,"
SELECT * FROM parenting
ORDER BY id_parenting DESC
");

$total_data = mysqli_num_rows($query);

// Jumlah artikel per status (untuk kotak statistik)
$jumlah = ['published' => 0, 'draft' => 0, 'archived' => 0];
$qJumlah = mysqli_query($conn, "SELECT status, COUNT(*) AS total FROM parenting GROUP BY status");
while ($r = mysqli_fetch_assoc($qJumlah)) {
    $k = strtolower($r['status'] ?? 'draft');
    if (!isset($jumlah[$k])) { $k = 'draft'; }
    $jumlah[$k] += (int) $r['total'];
}

include '../../templates/header.php';

?>

<style>
:root {
    --pr-primary: #2563EB;
    --pr-primary-dark: #1D4ED8;
    --pr-ink: #111827;
    --pr-muted: #6B7280;
    --pr-line: #E5E7EB;
}

/* ===== Hero header ===== */
.parenting-hero {
    position: relative;
    overflow: hidden;
    border-radius: 22px;
    padding: 28px 32px;
    margin-bottom: 24px;
    color: #fff;
    background: linear-gradient(135deg, #1E40AF 0%, #2563EB 55%, #38BDF8 100%);
    box-shadow: 0 14px 34px rgba(37, 99, 235, .25);
}
.parenting-hero::before,
.parenting-hero::after {
    content: "";
    position: absolute;
    border-radius: 50%;
    background: rgba(255, 255, 255, .12);
}
.parenting-hero::before { width: 220px; height: 220px; top: -90px; right: -40px; }
.parenting-hero::after  { width: 140px; height: 140px; bottom: -70px; right: 150px; }
.parenting-hero > * { position: relative; z-index: 1; }
.parenting-hero h3 { font-weight: 800; margin-bottom: 4px; }
.parenting-hero p  { margin: 0; opacity: .9; }
.hero-count {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    margin-top: 14px;
    background: rgba(255, 255, 255, .18);
    border: 1px solid rgba(255, 255, 255, .3);
    padding: 6px 14px;
    border-radius: 50px;
    font-size: 13px;
    font-weight: 600;
    backdrop-filter: blur(6px);
}
.btn-hero {
    background: #fff;
    color: var(--pr-primary);
    font-weight: 700;
    border: none;
    border-radius: 12px;
    padding: 11px 20px;
    box-shadow: 0 8px 20px rgba(0, 0, 0, .15);
    transition: transform .2s ease, box-shadow .2s ease;
}
.btn-hero:hover {
    color: var(--pr-primary-dark);
    transform: translateY(-2px);
    box-shadow: 0 12px 26px rgba(0, 0, 0, .2);
}

/* ===== Kotak status ===== */
.status-boxes {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 16px;
    margin-bottom: 20px;
}
.status-box {
    display: flex;
    align-items: center;
    gap: 14px;
    text-align: left;
    background: #fff;
    border: 2px solid transparent;
    border-radius: 18px;
    padding: 16px 18px;
    cursor: pointer;
    box-shadow: 0 6px 22px rgba(0, 0, 0, .05);
    transition: transform .2s ease, box-shadow .2s ease, border-color .2s ease;
}
.status-box:hover { transform: translateY(-3px); box-shadow: 0 14px 30px rgba(0, 0, 0, .09); }
.status-box .sb-icon {
    width: 48px;
    height: 48px;
    border-radius: 14px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 22px;
    flex-shrink: 0;
}
.status-box .sb-num   { font-size: 24px; font-weight: 800; line-height: 1; color: var(--pr-ink); }
.status-box .sb-label { font-size: 13px; font-weight: 600; color: var(--pr-muted); margin-top: 4px; }

.status-box.published .sb-icon { background: #DCFCE7; color: #16A34A; }
.status-box.draft     .sb-icon { background: #FEF3C7; color: #D97706; }
.status-box.archived  .sb-icon { background: #F3F4F6; color: #6B7280; }

.status-box.published.active { border-color: #16A34A; background: #F0FDF4; }
.status-box.draft.active     { border-color: #D97706; background: #FFFBEB; }
.status-box.archived.active  { border-color: #6B7280; background: #F9FAFB; }

/* ===== Pencarian ===== */
.parenting-toolbar {
    background: #fff;
    border-radius: 16px;
    padding: 12px;
    margin-bottom: 24px;
    box-shadow: 0 6px 22px rgba(0, 0, 0, .05);
}
.parenting-search { position: relative; }
.parenting-search i {
    position: absolute;
    left: 14px;
    top: 50%;
    transform: translateY(-50%);
    color: var(--pr-muted);
}
.parenting-search input {
    width: 100%;
    border: 1px solid var(--pr-line);
    border-radius: 12px;
    padding: 10px 14px 10px 40px;
    background: #F9FAFB;
    transition: border-color .2s, box-shadow .2s, background .2s;
}
.parenting-search input:focus {
    outline: none;
    background: #fff;
    border-color: var(--pr-primary);
    box-shadow: 0 0 0 4px rgba(37, 99, 235, .12);
}

/* ===== Card ===== */
.parenting-card {
    border-radius: 20px;
    overflow: hidden;
    background: #fff;
    height: 100%;
    transition: transform .3s ease, box-shadow .3s ease;
    animation: prFadeUp .5s ease both;
}
.parenting-card:hover {
    transform: translateY(-8px);
    box-shadow: 0 22px 44px rgba(17, 24, 39, .14) !important;
}
@keyframes prFadeUp {
    from { opacity: 0; transform: translateY(16px); }
    to   { opacity: 1; transform: translateY(0); }
}
.parenting-img-wrap {
    position: relative;
    height: 200px;
    overflow: hidden;
    background: #E5E7EB;
}
.parenting-img-wrap img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    transition: transform .5s ease;
}
.parenting-card:hover .parenting-img-wrap img { transform: scale(1.08); }
.parenting-img-wrap::after {
    content: "";
    position: absolute;
    inset: 0;
    background: linear-gradient(180deg, rgba(0,0,0,.28) 0%, rgba(0,0,0,0) 45%, rgba(0,0,0,.35) 100%);
    pointer-events: none;
}
.parenting-card.is-archived .parenting-img-wrap img { filter: grayscale(1); opacity: .8; }
.parenting-badge-kategori,
.parenting-badge-status { position: absolute; z-index: 2; }
.parenting-badge-kategori {
    top: 14px;
    left: 14px;
    background: rgba(255, 255, 255, .92);
    color: var(--pr-primary);
    font-size: 12px;
    font-weight: 700;
    padding: 6px 13px;
    border-radius: 50px;
    box-shadow: 0 4px 12px rgba(0, 0, 0, .12);
}
.parenting-badge-kategori.kosong { color: var(--pr-muted); }
.parenting-badge-status {
    top: 14px;
    right: 14px;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 11px;
    font-weight: 700;
    padding: 6px 12px;
    border-radius: 50px;
    box-shadow: 0 4px 12px rgba(0, 0, 0, .15);
}
.parenting-badge-status::before {
    content: "";
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: currentColor;
    opacity: .85;
}
.parenting-badge-status.published { background: #DCFCE7; color: #166534; }
.parenting-badge-status.draft     { background: #FEF3C7; color: #92400E; }
.parenting-badge-status.archived  { background: #F3F4F6; color: #4B5563; }

.parenting-body { padding: 20px 22px 18px; }
.parenting-title {
    font-size: 17px;
    font-weight: 800;
    line-height: 1.35;
    color: var(--pr-ink);
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    min-height: 46px;
    margin-bottom: 12px;
}
.parenting-meta {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
    font-size: 12.5px;
    color: var(--pr-muted);
    margin-bottom: 12px;
}
.meta-author { display: inline-flex; align-items: center; gap: 7px; font-weight: 600; color: #374151; }
.meta-avatar {
    width: 26px;
    height: 26px;
    border-radius: 50%;
    background: linear-gradient(135deg, #2563EB, #38BDF8);
    color: #fff;
    font-size: 12px;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}
.meta-date i { color: var(--pr-primary); margin-right: 4px; }
.parenting-desc {
    color: var(--pr-muted);
    font-size: 14px;
    line-height: 1.6;
    display: -webkit-box;
    -webkit-line-clamp: 3;
    -webkit-box-orient: vertical;
    overflow: hidden;
    min-height: 67px;
    margin-bottom: 14px;
}
.parenting-link {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-size: 13px;
    font-weight: 700;
    color: var(--pr-primary);
    background: #EFF6FF;
    padding: 6px 12px;
    border-radius: 50px;
    text-decoration: none;
    transition: background .2s, color .2s;
}
.parenting-link:hover { background: var(--pr-primary); color: #fff; }
.parenting-nolink {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-size: 13px;
    color: #9CA3AF;
}
.parenting-actions {
    display: flex;
    gap: 8px;
    margin-top: auto;
    padding-top: 16px;
    border-top: 1px dashed var(--pr-line);
}
.btn-soft-warning,
.btn-soft-danger,
.btn-soft-secondary,
.btn-soft-success {
    border: none;
    font-weight: 700;
    border-radius: 10px;
    padding: 8px 10px;
    transition: all .2s ease;
}
.btn-soft-warning   { background: #FEF3C7; color: #92400E; }
.btn-soft-warning:hover   { background: #F59E0B; color: #fff; transform: translateY(-2px); }
.btn-soft-danger    { background: #FEE2E2; color: #991B1B; }
.btn-soft-danger:hover    { background: #EF4444; color: #fff; transform: translateY(-2px); }
.btn-soft-secondary { background: #E5E7EB; color: #374151; }
.btn-soft-secondary:hover { background: #6B7280; color: #fff; transform: translateY(-2px); }
.btn-soft-success   { background: #DCFCE7; color: #166534; }
.btn-soft-success:hover   { background: #16A34A; color: #fff; transform: translateY(-2px); }

/* ===== Empty states ===== */
.empty-state {
    text-align: center;
    padding: 70px 20px;
    background: #fff;
    border-radius: 22px;
    box-shadow: 0 8px 25px rgba(0, 0, 0, .05);
}
.empty-state .empty-icon {
    width: 92px;
    height: 92px;
    margin: 0 auto 18px;
    border-radius: 50%;
    background: #EFF6FF;
    display: flex;
    align-items: center;
    justify-content: center;
}
.empty-state .empty-icon i { font-size: 42px; color: #60A5FA; }
#noResult { display: none; }

/* ===== Modal (hapus & arsip) ===== */
.modal-konfirmasi .modal-content { border: 0; border-radius: 22px; overflow: hidden; }
.modal-konfirmasi .mk-icon {
    width: 78px;
    height: 78px;
    margin: 0 auto 16px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
}
.modal-konfirmasi .mk-icon i { font-size: 34px; }
.mk-icon.hapus  { background: #FEE2E2; } .mk-icon.hapus  i { color: #DC2626; }
.mk-icon.arsip  { background: #F3F4F6; } .mk-icon.arsip  i { color: #4B5563; }
.mk-icon.pulih  { background: #DCFCE7; } .mk-icon.pulih  i { color: #16A34A; }

@media (max-width: 576px) {
    .parenting-hero { padding: 22px 20px; }
    .status-boxes { grid-template-columns: 1fr; }
}
</style>

<?php include '../../templates/navbar.php'; ?>

<div class="d-flex">

<?php include '../../templates/sidebar_admin.php'; ?>

<div class="content">

<!-- Hero header -->
<div class="parenting-hero d-flex justify-content-between align-items-center flex-wrap gap-3">

<div>
<h3>Informasi Parenting</h3>
<p>Kelola artikel dan tips parenting untuk orang tua siswa.</p>
<span class="hero-count">
<i class="bi bi-journal-richtext"></i> <?= $jumlah['published']; ?> artikel dipublikasikan
</span>
</div>

<a href="tambah.php" class="btn btn-hero d-flex align-items-center gap-2">
<i class="bi bi-plus-lg"></i> Tambah Parenting
</a>

</div>

<?php if ($flash) : ?>
    <div class="alert alert-<?= htmlspecialchars($flash['type']) ?> alert-dismissible fade show" role="alert">
        <?= htmlspecialchars($flash['msg']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<?php if ($total_data > 0): ?>

<!-- Kotak status (klik untuk memfilter, klik lagi untuk kembali) -->
<div class="status-boxes">

<button type="button" class="status-box published" data-filter="published">
    <span class="sb-icon"><i class="bi bi-check-circle-fill"></i></span>
    <span>
        <div class="sb-num"><?= $jumlah['published']; ?></div>
        <div class="sb-label">Published</div>
    </span>
</button>

<button type="button" class="status-box draft" data-filter="draft">
    <span class="sb-icon"><i class="bi bi-pencil-square"></i></span>
    <span>
        <div class="sb-num"><?= $jumlah['draft']; ?></div>
        <div class="sb-label">Draft</div>
    </span>
</button>

<button type="button" class="status-box archived" data-filter="archived">
    <span class="sb-icon"><i class="bi bi-archive-fill"></i></span>
    <span>
        <div class="sb-num"><?= $jumlah['archived']; ?></div>
        <div class="sb-label">Archived</div>
    </span>
</button>

</div>

<!-- Pencarian -->
<div class="parenting-toolbar">
<div class="parenting-search">
<i class="bi bi-search"></i>
<input type="text" id="cariParenting" placeholder="Cari judul, penulis, atau kategori...">
</div>
</div>

<div class="row g-4" id="listParenting">

<?php $i = 0; ?>
<?php while($data = mysqli_fetch_assoc($query)) : ?>

<?php
$foto = !empty($data['foto'])
        ? "../../uploads/parenting/".$data['foto']
        : "../../assets/img/no-image.png";

$adaKategori = !empty($data['kategori']);
$kategori = $adaKategori ? $data['kategori'] : 'Belum ada kategori';

// Nilai di database (enum): draft, published, archived. NULL dianggap draft.
$statusKey = strtolower($data['status'] ?? 'draft');
if (!in_array($statusKey, ['published', 'draft', 'archived'], true)) {
    $statusKey = 'draft';
}
$statusLabel = ucfirst($statusKey);
$diarsip = ($statusKey === 'archived');

$adaLink = !empty($data['sumber_link']);

$inisial = strtoupper(mb_substr(trim($data['nama_penulis'] ?? '?'), 0, 1));
if ($inisial === '') { $inisial = '?'; }

$plain = strip_tags($data['deskripsi']);
$ringkas = mb_substr($plain, 0, 120);
if (mb_strlen($plain) > 120) { $ringkas .= '...'; }

$cari = strtolower($data['judul'].' '.$data['nama_penulis'].' '.($data['kategori'] ?? ''));
?>

<!-- Artikel yang diarsip disembunyikan dari tampilan utama -->
<div class="col-lg-4 col-md-6 item-parenting"
     data-status="<?= $statusKey; ?>"
     data-cari="<?= htmlspecialchars($cari); ?>"
     <?= $diarsip ? 'style="display:none;"' : ''; ?>>

<div class="card parenting-card shadow border-0 <?= $diarsip ? 'is-archived' : ''; ?>" style="animation-delay: <?= min($i * 0.06, 0.6); ?>s;">

<div class="parenting-img-wrap">
    <img src="<?= htmlspecialchars($foto); ?>" alt="<?= htmlspecialchars($data['judul']); ?>" loading="lazy">
    <span class="parenting-badge-kategori <?= $adaKategori ? '' : 'kosong'; ?>"><?= htmlspecialchars($kategori); ?></span>
    <span class="parenting-badge-status <?= $statusKey; ?>"><?= $statusLabel; ?></span>
</div>

<div class="parenting-body d-flex flex-column">

<h5 class="parenting-title"><?= htmlspecialchars($data['judul']); ?></h5>

<div class="parenting-meta">
    <span class="meta-author">
        <span class="meta-avatar"><?= htmlspecialchars($inisial); ?></span>
        <?= htmlspecialchars($data['nama_penulis']); ?>
    </span>
    <span class="meta-date">
        <i class="bi bi-calendar3"></i><?= date('d M Y', strtotime($data['tanggal_post'])); ?>
    </span>
</div>

<p class="parenting-desc">
<?= htmlspecialchars($ringkas); ?>
</p>

<div class="mb-1">
<?php if ($adaLink): ?>
<a href="<?= htmlspecialchars($data['sumber_link']); ?>"
   class="parenting-link"
   target="_blank"
   rel="noopener noreferrer">
<i class="bi bi-link-45deg"></i> Lihat Sumber
</a>
<?php else: ?>
<span class="parenting-nolink">
<i class="bi bi-link-45deg"></i> Tidak ada sumber
</span>
<?php endif; ?>
</div>

<div class="parenting-actions">

<a href="edit.php?id=<?= $data['id_parenting']; ?>"
   class="btn btn-soft-warning btn-sm flex-fill d-flex align-items-center justify-content-center gap-1">
<i class="bi bi-pencil-fill"></i> Edit
</a>

<?php if ($diarsip): ?>
<button type="button"
        class="btn btn-soft-success btn-sm flex-fill d-flex align-items-center justify-content-center gap-1 btn-arsip"
        data-id="<?= (int) $data['id_parenting']; ?>"
        data-aksi="pulihkan"
        data-judul="<?= htmlspecialchars($data['judul']); ?>">
<i class="bi bi-arrow-counterclockwise"></i> Pulihkan
</button>
<?php else: ?>
<button type="button"
        class="btn btn-soft-secondary btn-sm flex-fill d-flex align-items-center justify-content-center gap-1 btn-arsip"
        data-id="<?= (int) $data['id_parenting']; ?>"
        data-aksi="arsip"
        data-judul="<?= htmlspecialchars($data['judul']); ?>">
<i class="bi bi-archive-fill"></i> Arsip
</button>
<?php endif; ?>

<button type="button"
        class="btn btn-soft-danger btn-sm flex-fill d-flex align-items-center justify-content-center gap-1 btn-hapus"
        data-id="<?= (int) $data['id_parenting']; ?>"
        data-judul="<?= htmlspecialchars($data['judul'], ENT_QUOTES, 'UTF-8'); ?>">
    <i class="bi bi-trash-fill"></i> Hapus
</button>

</div>

</div>

</div>

</div>

<?php $i++; ?>
<?php endwhile; ?>

</div>

<!-- Tampil saat tidak ada artikel yang cocok -->
<div class="empty-state" id="noResult">
<div class="empty-icon"><i class="bi bi-search"></i></div>
<h5 class="fw-bold">Artikel tidak ditemukan</h5>
<p class="text-muted mb-0">Tidak ada artikel yang cocok dengan pencarian atau filter ini.</p>
</div>

<?php else: ?>

<div class="empty-state">
<div class="empty-icon"><i class="bi bi-journal-richtext"></i></div>
<h5 class="fw-bold">Belum ada artikel parenting</h5>
<p class="text-muted mb-3">Mulai bagikan informasi seputar parenting untuk orang tua.</p>
<a href="tambah.php" class="btn btn-primary">
<i class="bi bi-plus-lg"></i> Tambah Parenting Pertama
</a>
</div>

<?php endif; ?>

</div>

</div>

<!-- Pop up konfirmasi hapus (di tengah layar) -->
<div class="modal fade modal-konfirmasi" id="modalHapus" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow">
            <form method="POST" action="hapus.php">

                <input type="hidden" name="id" id="idHapus">
                <input type="hidden" name="csrf_token"
                       value="<?= htmlspecialchars($_SESSION['csrf_parenting'], ENT_QUOTES, 'UTF-8'); ?>">

                <div class="modal-body text-center p-4 pt-5">
                    <div class="mk-icon hapus">
                        <i class="bi bi-trash3-fill"></i>
                    </div>

                    <h5 class="fw-bold mb-2">Hapus Artikel?</h5>
                    <p class="text-muted mb-1">Anda yakin ingin menghapus artikel</p>
                    <p class="fw-bold mb-1" id="judulHapus"></p>
                    <p class="text-muted small mb-4">
                        Data yang sudah dihapus tidak dapat dikembalikan.
                    </p>

                    <div class="d-flex gap-2 justify-content-center pb-2">
                        <button type="button" class="btn btn-light px-4"
                                data-bs-dismiss="modal">Batal</button>

                        <button type="submit" class="btn btn-danger px-4">
                            Ya, Hapus
                        </button>
                    </div>
                </div>

            </form>
        </div>
    </div>
</div>

<!-- Pop up konfirmasi arsip / pulihkan (di tengah layar) -->
<div class="modal fade modal-konfirmasi" id="modalArsip" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow">
            <form method="POST" action="arsip.php">
                <input type="hidden" name="id" id="idArsip">
                <input type="hidden" name="aksi" id="aksiArsip">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_arsip']); ?>">

                <div class="modal-body text-center p-4 pt-5">
                    <div class="mk-icon arsip" id="iconArsip"><i class="bi bi-archive-fill"></i></div>
                    <h5 class="fw-bold mb-2" id="judulModalArsip">Arsipkan Artikel?</h5>
                    <p class="text-muted mb-1" id="teksArsip"></p>
                    <p class="fw-bold mb-4" id="namaArsip"></p>
                    <div class="d-flex gap-2 justify-content-center pb-2">
                        <button type="button" class="btn btn-light px-4" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-dark px-4" id="tombolArsip">Ya, Arsipkan</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    // ===== Pop up hapus =====
var modalHapusEl = document.getElementById('modalHapus');

if (modalHapusEl && window.bootstrap) {
    var modalHapus = new bootstrap.Modal(modalHapusEl);

    document.querySelectorAll('.btn-hapus').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('idHapus').value = this.dataset.id;
            document.getElementById('judulHapus').textContent = this.dataset.judul;
            modalHapus.show();
        });
    });
}

    // ===== Pop up arsip / pulihkan =====
    var modalArsipEl = document.getElementById('modalArsip');
    if (modalArsipEl && window.bootstrap) {
        var modalArsip = new bootstrap.Modal(modalArsipEl);
        document.querySelectorAll('.btn-arsip').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var pulihkan = this.dataset.aksi === 'pulihkan';
                document.getElementById('idArsip').value = this.dataset.id;
                document.getElementById('aksiArsip').value = this.dataset.aksi;
                document.getElementById('namaArsip').textContent = this.dataset.judul;
                document.getElementById('judulModalArsip').textContent = pulihkan ? 'Pulihkan Artikel?' : 'Arsipkan Artikel?';
                document.getElementById('teksArsip').textContent = pulihkan
                    ? 'Artikel akan dikembalikan sebagai Draft:'
                    : 'Artikel tidak akan ditampilkan di daftar utama:';
                document.getElementById('tombolArsip').textContent = pulihkan ? 'Ya, Pulihkan' : 'Ya, Arsipkan';
                document.getElementById('iconArsip').className = 'mk-icon ' + (pulihkan ? 'pulih' : 'arsip');
                document.getElementById('iconArsip').innerHTML = pulihkan
                    ? '<i class="bi bi-arrow-counterclockwise"></i>'
                    : '<i class="bi bi-archive-fill"></i>';
                modalArsip.show();
            });
        });
    }

    // ===== Cari & filter lewat kotak status =====
    var input  = document.getElementById('cariParenting');
    var boxes  = document.querySelectorAll('.status-box');
    var items  = document.querySelectorAll('.item-parenting');
    var noRes  = document.getElementById('noResult');
    var filter = null;   // null = tampilan utama (Published + Draft, tanpa Archived)

    function terapkan() {
        var kata = input ? input.value.trim().toLowerCase() : '';
        var tampil = 0;

        items.forEach(function (el) {
            var st = el.dataset.status;
            var cocokStatus = filter ? (st === filter) : (st !== 'archived');
            var cocokKata   = (kata === '' || el.dataset.cari.indexOf(kata) !== -1);
            var show = cocokStatus && cocokKata;
            el.style.display = show ? '' : 'none';
            if (show) { tampil++; }
        });

        if (noRes) { noRes.style.display = (tampil === 0) ? 'block' : 'none'; }
    }

    if (input) { input.addEventListener('input', terapkan); }

    boxes.forEach(function (b) {
        b.addEventListener('click', function () {
            var f = this.dataset.filter;
            if (filter === f) {
                filter = null;
                this.classList.remove('active');
            } else {
                filter = f;
                boxes.forEach(function (x) { x.classList.remove('active'); });
                this.classList.add('active');
            }
            terapkan();
        });
    });

    terapkan();
});
</script>

<?php include '../../templates/footer.php'; ?>