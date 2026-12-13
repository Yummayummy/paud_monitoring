<?php

include '../../config/auth.php';
include '../../config/database.php';

$id = (int) ($_GET['id'] ?? 0);

if ($id <= 0) {
    header('Location: index.php');
    exit;
}

// Hanya ambil artikel yang statusnya published — orang tua tidak boleh
// bisa membuka draft/archived meski tahu id-nya lewat URL
$stmt = mysqli_prepare($conn, "
    SELECT * FROM parenting
    WHERE id_parenting = ? AND status = 'published'
");
mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$data = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);

if (!$data) {
    include '../../templates/header.php';
    include '../../templates/navbar.php';
    ?>
    <div class="d-flex">
    <?php include '../sidebar_orang_tua.php'; ?>
    <div class="content">
        <div class="alert alert-warning mt-3">
            Artikel tidak ditemukan atau belum dipublikasikan.
        </div>
        <a href="index.php" class="btn btn-primary">
            <i class="bi bi-arrow-left"></i> Kembali
        </a>
    </div>
    </div>
    <?php
    include '../../templates/footer.php';
    exit;
}

/* ===== Artikel lainnya (kolom kanan): hanya published, TIDAK termasuk artikel yang sedang dibuka ===== */
$terbaru = [];
$stmtT = mysqli_prepare($conn, "
    SELECT id_parenting, judul, deskripsi, foto, tanggal_post
    FROM parenting
    WHERE status = 'published' AND id_parenting <> ?
    ORDER BY tanggal_post DESC
    LIMIT 6
");
mysqli_stmt_bind_param($stmtT, "i", $id);
mysqli_stmt_execute($stmtT);
$resT = mysqli_stmt_get_result($stmtT);
while ($t = mysqli_fetch_assoc($resT)) {
    $terbaru[] = $t;
}
mysqli_stmt_close($stmtT);

$namaBulan = [
    1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
];

/* "16 Oktober 2026" atau "16 Oktober 2026, 15.49" kalau datanya memuat jam */
function tgl_lengkap($tanggal, $namaBulan, $denganJam = false)
{
    $ts = $tanggal ? strtotime($tanggal) : false;
    if (!$ts) {
        return '';
    }
    $teks = date('j', $ts) . ' ' . $namaBulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);
    if ($denganJam && date('H:i:s', $ts) !== '00:00:00') {
        $teks .= ', ' . date('H.i', $ts);
    }
    return $teks;
}

/* Potongan teks singkat untuk deskripsi artikel lainnya */
function ringkas_teks($teks, $panjang)
{
    $plain = trim(preg_replace('/\s+/', ' ', strip_tags((string) $teks)));
    $out   = mb_substr($plain, 0, $panjang);
    return mb_strlen($plain) > $panjang ? rtrim($out) . '...' : $out;
}

$foto = !empty($data['foto'])
        ? "../../uploads/parenting/" . $data['foto']
        : null;

$kategori = trim((string) ($data['kategori'] ?? '')) !== '' ? trim($data['kategori']) : 'Umum';

include '../../templates/header.php';
include '../../templates/navbar.php';

?>

<style>
.dt{
    --navy:#0b3a62;
    --kuning:#f5c518;
    --abu:#6b7280;
    --garis:#e5e7eb;
    background:#fff;
    border-radius:18px;
    padding:34px 40px 40px;
    box-shadow:0 10px 30px rgba(17,24,39,.06);
}

.dt-kembali{
    display:inline-flex;
    align-items:center;
    gap:6px;
    font-size:14px;
    font-weight:600;
    color:var(--navy);
    text-decoration:none;
    margin-bottom:18px;
}
.dt-kembali:hover{ color:#2563eb; }

.dt-layout{
    display:grid;
    grid-template-columns:minmax(0,1fr) 320px;
    gap:48px;
    align-items:start;
}

/* ===== Artikel ===== */
.dt-judul{
    font-size:38px;
    font-weight:600;
    line-height:1.2;
    color:var(--navy);
    margin:0 0 18px;
}

.dt-meta{
    display:flex;
    flex-wrap:wrap;
    align-items:center;
    gap:12px 26px;
    font-size:14px;
    color:#1f2937;
    margin-bottom:26px;
}
.dt-meta span{ display:inline-flex; align-items:center; gap:8px; }
.dt-meta i{ color:var(--kuning); font-size:17px; }

.dt-gambar{
    display:block;
    width:100%;
    max-height:520px;
    object-fit:cover;
    border-radius:4px;
    margin-bottom:28px;
}
.dt-gambar-kosong{
    height:300px;
    border-radius:4px;
    margin-bottom:28px;
    background:linear-gradient(135deg,#0b3a62,#2563eb 60%,#38bdf8);
}

.dt-video{
    display:block;
    width:100%;
    max-height:560px;
    background:#000;
    border-radius:4px;
    margin-bottom:28px;
}

.dt-isi{
    font-size:17px;
    line-height:1.85;
    color:#374151;
}

.dt-sumber{
    background:#fffbeb;
    border-left:4px solid var(--kuning);
    border-radius:8px;
    padding:14px 18px;
    margin-top:30px;
    font-size:14px;
    word-break:break-all;
}
.dt-sumber a{ color:var(--navy); font-weight:600; }

/* ===== Kolom kanan ===== */
.dt-aside{ position:sticky; top:20px; }

.dt-aside h4{
    font-size:24px;
    font-weight:600;
    color:var(--navy);
    margin:0;
    padding-bottom:14px;
    position:relative;
    border-bottom:1px solid var(--garis);
}
.dt-aside h4::after{
    content:"";
    position:absolute;
    left:0;
    bottom:-1px;
    width:160px;
    height:2px;
    background:var(--kuning);
}

.dt-item{
    display:block;
    padding:18px 0;
    border-bottom:1px solid var(--garis);
    text-decoration:none;
}
.dt-item:last-child{ border-bottom:0; }
.dt-item .judul{
    display:block;
    font-size:17px;
    font-weight:600;
    line-height:1.5;
    color:var(--navy);
    transition:color .2s;
}
.dt-item:hover .judul{ color:#2563eb; }
.dt-item .tgl{
    display:block;
    margin-top:6px;
    font-size:13px;
    font-weight:500;
    color:#9ca3af;
}

.dt-thumb{
    display:block;
    width:100%;
    aspect-ratio:16/9;
    object-fit:cover;
    border-radius:4px;
    margin-bottom:12px;
    transition:opacity .2s;
}
.dt-thumb-kosong{ background:linear-gradient(135deg,#0b3a62,#2563eb 60%,#38bdf8); }
.dt-item:hover .dt-thumb{ opacity:.88; }

.dt-item .ring{
    display:block;
    margin-top:8px;
    font-size:14px;
    line-height:1.6;
    color:#4b5563;
}
.dt-item .baca{
    display:inline-flex;
    align-items:center;
    gap:6px;
    margin-top:10px;
    font-size:13px;
    font-weight:700;
    color:var(--navy);
    transition:color .2s, gap .2s;
}
.dt-item:hover .baca{ color:#2563eb; gap:10px; }

.dt-kosong{ padding:18px 0; color:var(--abu); font-size:14px; }

@media (max-width:1100px){
    .dt{ padding:26px 24px 30px; }
    .dt-layout{ grid-template-columns:1fr; gap:36px; }
    .dt-aside{ position:static; }
    .dt-judul{ font-size:30px; }
}
</style>

<div class="d-flex">

<?php include '../sidebar_orang_tua.php'; ?>

<div class="content">

<div class="dt">

    <a href="index.php" class="dt-kembali">
        <i class="bi bi-arrow-left"></i> Kembali ke Informasi Parenting
    </a>

    <div class="dt-layout">

        <!-- ==================== ARTIKEL ==================== -->
        <article>

            <h1 class="dt-judul"><?= htmlspecialchars($data['judul']); ?></h1>

            <div class="dt-meta">
                <span><i class="bi bi-bookmark-fill"></i><?= htmlspecialchars($kategori); ?></span>
                <span><i class="bi bi-clock-fill"></i><?= htmlspecialchars(tgl_lengkap($data['tanggal_post'], $namaBulan, true)); ?></span>
                <span><i class="bi bi-person-fill"></i>Oleh : <?= htmlspecialchars($data['nama_penulis']); ?></span>
            </div>

            <?php if (!empty($data['video'])): ?>
                <?php
                $ekstVideo  = strtolower(pathinfo($data['video'], PATHINFO_EXTENSION));
                $tipeVideo  = ($ekstVideo === 'webm') ? 'video/webm' : 'video/mp4';
                ?>
                <video class="dt-video"
                       controls
                       preload="metadata"
                       <?= $foto ? 'poster="' . htmlspecialchars($foto) . '"' : ''; ?>>
                    <source src="../../uploads/parenting/video/<?= htmlspecialchars($data['video']); ?>"
                            type="<?= $tipeVideo; ?>">
                    Browser Anda tidak mendukung pemutar video.
                </video>
            <?php elseif ($foto): ?>
                <img src="<?= htmlspecialchars($foto); ?>"
                     alt="<?= htmlspecialchars($data['judul']); ?>"
                     class="dt-gambar">
            <?php else: ?>
                <div class="dt-gambar-kosong"></div>
            <?php endif; ?>

            <div class="dt-isi">
                <?= nl2br(htmlspecialchars($data['deskripsi'])); ?>
            </div>

            <?php if (!empty($data['sumber_link'])): ?>
            <div class="dt-sumber">
                <i class="bi bi-link-45deg"></i>
                Sumber bacaan lebih lanjut:
                <a href="<?= htmlspecialchars($data['sumber_link']); ?>"
                   target="_blank"
                   rel="noopener noreferrer">
                   <?= htmlspecialchars($data['sumber_link']); ?>
                </a>
            </div>
            <?php endif; ?>

        </article>

        <!-- ==================== ARTIKEL LAINNYA ==================== -->
        <aside class="dt-aside">

            <h4>Artikel Lainnya</h4>

            <?php if (count($terbaru) > 0): ?>

                <?php foreach ($terbaru as $t): ?>
                    <a href="detail.php?id=<?= (int) $t['id_parenting']; ?>" class="dt-item">

                        <?php if (!empty($t['foto'])): ?>
                            <img src="../../uploads/parenting/<?= htmlspecialchars($t['foto']); ?>"
                                 alt="<?= htmlspecialchars($t['judul']); ?>"
                                 class="dt-thumb"
                                 loading="lazy">
                        <?php else: ?>
                            <div class="dt-thumb dt-thumb-kosong"></div>
                        <?php endif; ?>

                        <span class="judul"><?= htmlspecialchars($t['judul']); ?></span>
                        <span class="tgl"><?= htmlspecialchars(tgl_lengkap($t['tanggal_post'], $namaBulan)); ?></span>
                        <span class="ring"><?= htmlspecialchars(ringkas_teks($t['deskripsi'], 90)); ?></span>
                        <span class="baca">Baca selengkapnya <i class="bi bi-arrow-right"></i></span>

                    </a>
                <?php endforeach; ?>

            <?php else: ?>

                <div class="dt-kosong">Belum ada artikel lainnya.</div>

            <?php endif; ?>

        </aside>

    </div>

</div>

</div>

</div>

<?php include '../../templates/footer.php'; ?>