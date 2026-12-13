<?php

include '../../config/auth.php';
include '../../config/database.php';

// ======================================================
// FILTER: TANGGAL + KATA KUNCI TEMA
// ======================================================

$tanggalFilter = trim($_GET['tanggal'] ?? '');
$kataKunci = trim($_GET['q'] ?? '');

// Validasi format tanggal (YYYY-MM-DD)
$cekTanggal = DateTime::createFromFormat('!Y-m-d', $tanggalFilter);

if (!$cekTanggal || $cekTanggal->format('Y-m-d') !== $tanggalFilter) {
    $tanggalFilter = '';
}

$kataKunci = mb_substr($kataKunci, 0, 100);

$sql = "
    SELECT k.*, g.nama_guru
    FROM kegiatan_pembelajaran k
    LEFT JOIN guru g ON k.id_guru = g.id_guru
    WHERE 1 = 1
";

$tipe = '';
$param = [];

if ($tanggalFilter !== '') {
    $sql .= " AND DATE(k.tanggal) = ?";
    $tipe .= 's';
    $param[] = $tanggalFilter;
}

if ($kataKunci !== '') {
    $sql .= " AND (k.tema LIKE ? OR k.deskripsi LIKE ?)";
    $tipe .= 'ss';
    $like = '%' . $kataKunci . '%';
    $param[] = $like;
    $param[] = $like;
}

$sql .= " ORDER BY k.tanggal DESC";

$stmt = mysqli_prepare($conn, $sql);

if ($tipe !== '') {
    mysqli_stmt_bind_param($stmt, $tipe, ...$param);
}

mysqli_stmt_execute($stmt);
$query = mysqli_stmt_get_result($stmt);

$total_data = mysqli_num_rows($query);
$adaFilter = ($tanggalFilter !== '' || $kataKunci !== '');

// ======================================================
// FUNGSI FORMAT
// ======================================================

function tanggal_indo($tanggal, $denganHari = false)
{
    $bulan = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
    ];
    $hari = [
        1 => 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu',
    ];

    $ts = strtotime($tanggal);
    $hasil = (int) date('j', $ts) . ' ' . $bulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);

    return $denganHari ? $hari[(int) date('N', $ts)] . ', ' . $hasil : $hasil;
}

function ringkas($teks, $batas = 120)
{
    $teks = trim(preg_replace('/\s+/', ' ', strip_tags((string) $teks)));

    if (mb_strlen($teks) <= $batas) {
        return $teks;
    }

    return rtrim(mb_substr($teks, 0, $batas)) . '...';
}

include '../../templates/header.php';

?>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>
.kg {
    --ink: #0f2342;
    --muted: #5b6b85;
    --line: #dbe4f1;
    --bg: #f2f6fc;
    --surface: #ffffff;
    --primary: #2563eb;
    --primary-dark: #1e40af;
    --primary-soft: #e3ecff;

    background: var(--bg);
    min-height: 100vh;
    padding: 28px 32px 56px;
    min-width: 0;
    overflow-x: hidden;
    color: var(--ink);
    font-family: 'Plus Jakarta Sans', system-ui, -apple-system, 'Segoe UI', sans-serif;
}

.kg *, .kg *::before, .kg *::after { box-sizing: border-box; }

/* ---------- HERO ---------- */
.kg-hero {
    background: linear-gradient(120deg, var(--primary-dark), var(--primary));
    color: #fff;
    border-radius: 20px;
    padding: 28px 32px;
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 16px;
    flex-wrap: wrap;
    margin-bottom: 20px;
}

.kg-hero small { display: block; font-size: 13px; opacity: .8; margin-bottom: 6px; }
.kg-hero h2 { margin: 0; font-size: 26px; font-weight: 800; letter-spacing: -0.01em; }
.kg-hero p { margin: 6px 0 0; font-size: 14px; opacity: .85; }

.kg-chip {
    background: rgba(255,255,255,.16);
    border: 1px solid rgba(255,255,255,.28);
    border-radius: 14px;
    padding: 10px 18px;
    font-size: 13px;
    line-height: 1.35;
}
.kg-chip b { display: block; font-size: 22px; font-weight: 800; }

/* ---------- FILTER ---------- */
.kg-filter {
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: 16px;
    padding: 16px 20px;
    display: flex;
    flex-wrap: wrap;
    gap: 14px;
    align-items: flex-end;
    margin-bottom: 18px;
}

.kg-field { display: flex; flex-direction: column; gap: 6px; flex: 1 1 200px; }
.kg-field label { font-size: 13px; font-weight: 600; }

.kg-field input {
    width: 100%;
    padding: 10px 14px;
    border: 1px solid #c7d3e6;
    border-radius: 12px;
    font: inherit;
    font-size: 14px;
    color: var(--ink);
    background: #fbfcff;
}

.kg-field input:focus {
    outline: none;
    border-color: var(--primary);
    box-shadow: 0 0 0 4px rgba(37,99,235,.15);
    background: #fff;
}

.kg-btn {
    font: inherit;
    font-size: 14px;
    font-weight: 700;
    padding: 11px 22px;
    border-radius: 12px;
    border: 1.5px solid transparent;
    cursor: pointer;
    text-decoration: none;
    display: inline-block;
    transition: background .15s;
}
.kg-btn:focus-visible { outline: 3px solid rgba(37,99,235,.35); outline-offset: 2px; }
.kg-btn.utama { background: var(--primary); color: #fff; }
.kg-btn.utama:hover { background: var(--primary-dark); color: #fff; }
.kg-btn.pucat { background: #fff; color: var(--primary-dark); border-color: #b9ccf3; }
.kg-btn.pucat:hover { background: var(--primary-soft); }

.kg-info {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
    background: var(--primary-soft);
    color: var(--primary-dark);
    border-radius: 12px;
    padding: 12px 16px;
    font-size: 14px;
    margin-bottom: 18px;
}
.kg-info a { color: var(--primary-dark); font-weight: 700; }

/* ---------- GRID KARTU ---------- */
.kg-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
    gap: 20px;
}

.kg-card {
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: 18px;
    overflow: hidden;
    display: flex;
    flex-direction: column;
    transition: box-shadow .2s, border-color .2s;
}
.kg-card:hover { border-color: #a9c0f0; box-shadow: 0 10px 28px rgba(37,99,235,.12); }

.kg-thumb {
    position: relative;
    display: block;
    width: 100%;
    height: 200px;
    padding: 0;
    border: 0;
    background: #e8eef9;
    cursor: zoom-in;
    overflow: hidden;
}
.kg-thumb img { width: 100%; height: 100%; object-fit: cover; display: block; transition: transform .3s; }
.kg-card:hover .kg-thumb img { transform: scale(1.04); }
.kg-thumb:focus-visible { outline: 3px solid rgba(37,99,235,.5); outline-offset: -3px; }

.kg-thumb.kosong { cursor: default; display: flex; align-items: center; justify-content: center; color: #8aa3d6; font-size: 14px; font-weight: 600; }
.kg-thumb.kosong img { display: none; }

.kg-tgl {
    position: absolute;
    top: 12px;
    left: 12px;
    background: var(--primary);
    color: #fff;
    font-size: 12px;
    font-weight: 700;
    padding: 5px 12px;
    border-radius: 99px;
}

.kg-zoom {
    position: absolute;
    right: 12px;
    bottom: 12px;
    background: rgba(15,35,66,.72);
    color: #fff;
    font-size: 12px;
    font-weight: 600;
    padding: 4px 10px;
    border-radius: 99px;
}
.kg-thumb.kosong .kg-zoom { display: none; }

.kg-body { padding: 18px 20px 20px; display: flex; flex-direction: column; flex: 1; }

.kg-title {
    margin: 0 0 8px;
    font-size: 17px;
    font-weight: 800;
    line-height: 1.35;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.kg-desc {
    margin: 0 0 14px;
    font-size: 14px;
    line-height: 1.6;
    color: var(--muted);
    display: -webkit-box;
    -webkit-line-clamp: 3;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.kg-foot {
    margin-top: auto;
    padding-top: 14px;
    border-top: 1px solid #ebf0f8;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
}

.kg-guru { font-size: 13px; color: var(--muted); display: flex; align-items: center; gap: 8px; min-width: 0; }
.kg-guru span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.kg-guru i { color: var(--primary); }

.kg-detail {
    font: inherit;
    font-size: 13px;
    font-weight: 700;
    color: var(--primary-dark);
    background: var(--primary-soft);
    border: 0;
    border-radius: 10px;
    padding: 8px 14px;
    cursor: pointer;
    white-space: nowrap;
}
.kg-detail:hover { background: #d3e1ff; }
.kg-detail:focus-visible { outline: 3px solid rgba(37,99,235,.35); outline-offset: 2px; }

.kg-kosong {
    text-align: center;
    padding: 64px 20px;
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: 18px;
    color: var(--muted);
}
.kg-kosong i { font-size: 46px; color: #93b4f2; display: block; margin-bottom: 12px; }
.kg-kosong h5 { margin: 0 0 6px; font-size: 18px; font-weight: 800; color: var(--ink); }
.kg-kosong p { margin: 0; font-size: 14px; }

/* ---------- MODAL DETAIL ---------- */
.kg-overlay {
    position: fixed;
    inset: 0;
    background: rgba(15,35,66,.6);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    z-index: 2000;
}
.kg-overlay[hidden] { display: none; }

.kg-modal {
    background: #fff;
    border-radius: 22px;
    width: 100%;
    max-width: 880px;
    max-height: calc(100vh - 40px);
    overflow: hidden;
    display: grid;
    grid-template-columns: 1.05fr 1fr;
    position: relative;
    box-shadow: 0 24px 60px rgba(15,35,66,.3);
    font-family: 'Plus Jakarta Sans', system-ui, sans-serif;
    color: #0f2342;
}

.kg-modal-foto {
    background: #e8eef9;
    min-height: 280px;
    position: relative;
}
.kg-modal-foto button {
    display: block;
    width: 100%;
    height: 100%;
    padding: 0;
    border: 0;
    background: transparent;
    cursor: zoom-in;
}
.kg-modal-foto img { width: 100%; height: 100%; object-fit: cover; display: block; }
.kg-modal-foto .kg-zoom { pointer-events: none; }
.kg-modal-foto.kosong { display: flex; align-items: center; justify-content: center; color: #8aa3d6; font-weight: 600; font-size: 14px; }
.kg-modal-foto.kosong button { display: none; }

.kg-modal-isi { padding: 28px 28px 24px; overflow-y: auto; }

.kg-modal-tgl {
    display: inline-block;
    background: var(--primary-soft);
    color: var(--primary-dark);
    font-size: 13px;
    font-weight: 700;
    padding: 5px 12px;
    border-radius: 99px;
    margin-bottom: 12px;
}

.kg-modal-isi h3 { margin: 0 0 6px; font-size: 22px; font-weight: 800; line-height: 1.3; padding-right: 36px; }
.kg-modal-guru { font-size: 14px; color: var(--muted); margin-bottom: 16px; }
.kg-modal-guru b { color: var(--ink); }

.kg-modal-teks {
    font-size: 14px;
    line-height: 1.75;
    color: #33476a;
    white-space: pre-line;
    overflow-wrap: anywhere;
}

.kg-tutup {
    position: absolute;
    top: 14px;
    right: 14px;
    width: 36px;
    height: 36px;
    border-radius: 50%;
    border: 0;
    background: rgba(255,255,255,.95);
    color: #0f2342;
    font-size: 20px;
    line-height: 1;
    cursor: pointer;
    box-shadow: 0 2px 8px rgba(15,35,66,.2);
    z-index: 2;
}
.kg-tutup:hover { background: #fff; color: var(--primary); }
.kg-tutup:focus-visible { outline: 3px solid rgba(37,99,235,.5); }

/* ---------- LIGHTBOX FOTO ---------- */
.kg-lightbox {
    position: fixed;
    inset: 0;
    background: rgba(8,16,32,.92);
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 24px;
    z-index: 3000;
    cursor: zoom-out;
}
.kg-lightbox[hidden] { display: none; }
.kg-lightbox img {
    max-width: 100%;
    max-height: calc(100vh - 110px);
    border-radius: 12px;
    box-shadow: 0 10px 40px rgba(0,0,0,.5);
    cursor: default;
}
.kg-lightbox p { color: #e5ecfb; font-size: 14px; margin: 14px 0 0; text-align: center; font-family: 'Plus Jakarta Sans', system-ui, sans-serif; }
.kg-lightbox .kg-tutup { position: fixed; top: 18px; right: 18px; }

/* ---------- RESPONSIVE ---------- */
@media (max-width: 760px) {
    .kg { padding: 16px 12px 40px; }
    .kg-hero { padding: 22px 20px; }
    .kg-hero h2 { font-size: 21px; }
    .kg-grid { grid-template-columns: 1fr; }
    .kg-btn { flex: 1 1 100%; text-align: center; }
    .kg-modal { grid-template-columns: 1fr; overflow-y: auto; }
    .kg-modal-foto { min-height: 220px; max-height: 260px; }
    .kg-modal-isi { overflow: visible; padding: 22px 20px; }
}
</style>

<?php include '../../templates/navbar.php'; ?>

<div class="d-flex">

<?php include '../sidebar_orang_tua.php'; ?>

<div class="content kg flex-grow-1">

    <!-- HEADER -->
    <div class="kg-hero">
        <div>
            <small>Portal Orang Tua</small>
            <h2>Kegiatan Pembelajaran</h2>
        </div>
    </div>

    <!-- PENCARIAN -->
    <form method="GET" class="kg-filter">

        <div class="kg-field">
            <label for="tanggal">Tanggal kegiatan</label>
            <input type="date" name="tanggal" id="tanggal" value="<?= htmlspecialchars($tanggalFilter) ?>">
        </div>

        <div class="kg-field">
            <label for="q">Cari tema atau isi kegiatan</label>
            <input type="text" name="q" id="q" maxlength="100"
                   placeholder="Contoh: mewarnai, outing class"
                   value="<?= htmlspecialchars($kataKunci) ?>">
        </div>

        <button type="submit" class="kg-btn utama">Cari kegiatan</button>

        <?php if ($adaFilter): ?>
            <a href="<?= htmlspecialchars(strtok($_SERVER['REQUEST_URI'], '?')) ?>" class="kg-btn pucat">Reset</a>
        <?php endif; ?>

    </form>

    <?php if ($adaFilter): ?>
        <div class="kg-info">
            <span>
                Menampilkan <strong><?= (int) $total_data ?></strong> kegiatan
                <?php if ($tanggalFilter !== ''): ?>
                    pada <strong><?= htmlspecialchars(tanggal_indo($tanggalFilter, true)) ?></strong>
                <?php endif; ?>
                <?php if ($kataKunci !== ''): ?>
                    dengan kata kunci <strong>&ldquo;<?= htmlspecialchars($kataKunci) ?>&rdquo;</strong>
                <?php endif; ?>
            </span>
        </div>
    <?php endif; ?>

    <?php if ($total_data > 0): ?>

    <div class="kg-grid">

    <?php while ($data = mysqli_fetch_assoc($query)) : ?>

        <?php
        $fotoUrl = !empty($data['foto'])
            ? '../../uploads/kegiatan/' . rawurlencode($data['foto'])
            : '';
        $namaGuru = $data['nama_guru'] ?? 'Guru';
        $tglLabel = tanggal_indo($data['tanggal'], true);
        ?>

        <article class="kg-card"
                 data-tema="<?= htmlspecialchars($data['tema']) ?>"
                 data-tanggal="<?= htmlspecialchars($tglLabel) ?>"
                 data-guru="<?= htmlspecialchars($namaGuru) ?>"
                 data-foto="<?= htmlspecialchars($fotoUrl) ?>"
                 data-deskripsi="<?= htmlspecialchars(trim(strip_tags((string) $data['deskripsi']))) ?>">

            <button type="button"
                    class="kg-thumb <?= $fotoUrl === '' ? 'kosong' : '' ?>"
                    data-aksi="foto"
                    aria-label="Perbesar foto <?= htmlspecialchars($data['tema']) ?>"
                    <?= $fotoUrl === '' ? 'disabled' : '' ?>>

                <?php if ($fotoUrl !== ''): ?>
                    <img src="<?= htmlspecialchars($fotoUrl) ?>"
                         alt="<?= htmlspecialchars($data['tema']) ?>"
                         loading="lazy"
                         onerror="this.parentNode.classList.add('kosong');this.parentNode.disabled=true;">
                <?php endif; ?>

                <?php if ($fotoUrl === ''): ?>Tidak ada foto<?php endif; ?>

                <span class="kg-tgl"><?= date('d M Y', strtotime($data['tanggal'])) ?></span>
                <span class="kg-zoom">Klik untuk memperbesar</span>
            </button>

            <div class="kg-body">

                <h3 class="kg-title"><?= htmlspecialchars($data['tema']) ?></h3>

                <p class="kg-desc"><?= htmlspecialchars(ringkas($data['deskripsi'])) ?></p>

                <div class="kg-foot">
                    <div class="kg-guru">
                        <i class="bi bi-person-badge"></i>
                        <span><?= htmlspecialchars($namaGuru) ?></span>
                    </div>

                    <button type="button" class="kg-detail" data-aksi="detail">Lihat detail</button>
                </div>

            </div>

        </article>

    <?php endwhile; ?>

    </div>

    <?php elseif ($adaFilter): ?>

    <div class="kg-kosong">
        <i class="bi bi-search"></i>
        <h5>Kegiatan tidak ditemukan</h5>
        <p>Coba pilih tanggal lain atau ubah kata kunci pencarian.</p>
    </div>

    <?php else: ?>

    <div class="kg-kosong">
        <i class="bi bi-journal-richtext"></i>
        <h5>Belum ada kegiatan pembelajaran</h5>
        <p>Kegiatan yang dicatat guru akan muncul di sini.</p>
    </div>

    <?php endif; ?>

</div>

</div>

<!-- ==================== DETAIL KEGIATAN ==================== -->
<div class="kg-overlay" id="kgModal" hidden>
    <div class="kg-modal" role="dialog" aria-modal="true" aria-labelledby="kgModalJudul">

        <button type="button" class="kg-tutup" data-aksi="tutup-modal" aria-label="Tutup detail">&times;</button>

        <div class="kg-modal-foto" id="kgModalFoto">
            <button type="button" data-aksi="foto-modal" aria-label="Perbesar foto">
                <img src="" alt="" id="kgModalImg">
                <span class="kg-zoom">Klik foto untuk memperbesar</span>
            </button>
            <span class="kg-modal-nofoto" id="kgModalNoFoto" hidden>Tidak ada foto</span>
        </div>

        <div class="kg-modal-isi">
            <span class="kg-modal-tgl" id="kgModalTgl"></span>
            <h3 id="kgModalJudul"></h3>
            <div class="kg-modal-guru">Dicatat oleh <b id="kgModalGuru"></b></div>
            <div class="kg-modal-teks" id="kgModalTeks"></div>
        </div>

    </div>
</div>

<!-- ==================== FOTO UKURAN PENUH ==================== -->
<div class="kg-lightbox" id="kgLightbox" hidden>
    <button type="button" class="kg-tutup" data-aksi="tutup-foto" aria-label="Tutup foto">&times;</button>
    <img src="" alt="" id="kgLightboxImg">
    <p id="kgLightboxCap"></p>
</div>

<script>
(function () {
    var modal    = document.getElementById('kgModal');
    var lightbox = document.getElementById('kgLightbox');
    var lbImg    = document.getElementById('kgLightboxImg');
    var lbCap    = document.getElementById('kgLightboxCap');

    var modalFoto = document.getElementById('kgModalFoto');
    var modalImg  = document.getElementById('kgModalImg');
    var pemicu    = null;
    var dataAktif = null;

    function kunciScroll(kunci) {
        document.body.style.overflow = kunci ? 'hidden' : '';
    }

    function bukaFoto(url, judul) {
        if (!url) { return; }
        lbImg.src = url;
        lbImg.alt = judul;
        lbCap.textContent = judul;
        lightbox.hidden = false;
        kunciScroll(true);
        lightbox.querySelector('.kg-tutup').focus();
    }

    function tutupFoto() {
        lightbox.hidden = true;
        lbImg.src = '';
        if (modal.hidden) { kunciScroll(false); }
    }

    function bukaDetail(kartu, tombol) {
        dataAktif = {
            tema: kartu.dataset.tema,
            foto: kartu.dataset.foto
        };
        pemicu = tombol;

        document.getElementById('kgModalJudul').textContent = kartu.dataset.tema;
        document.getElementById('kgModalTgl').textContent   = kartu.dataset.tanggal;
        document.getElementById('kgModalGuru').textContent  = kartu.dataset.guru;
        document.getElementById('kgModalTeks').textContent  =
            kartu.dataset.deskripsi || 'Belum ada deskripsi untuk kegiatan ini.';

        if (kartu.dataset.foto) {
            modalFoto.classList.remove('kosong');
            modalImg.src = kartu.dataset.foto;
            modalImg.alt = kartu.dataset.tema;
            document.getElementById('kgModalNoFoto').hidden = true;
        } else {
            modalFoto.classList.add('kosong');
            modalImg.removeAttribute('src');
            document.getElementById('kgModalNoFoto').hidden = false;
        }

        modal.hidden = false;
        kunciScroll(true);
        modal.querySelector('.kg-tutup').focus();
    }

    function tutupDetail() {
        modal.hidden = true;
        kunciScroll(false);
        if (pemicu) { pemicu.focus(); }
    }

    document.addEventListener('click', function (e) {
        var el = e.target.closest('[data-aksi]');

        if (el) {
            var aksi  = el.dataset.aksi;
            var kartu = el.closest('.kg-card');

            if (aksi === 'foto' && kartu) {
                bukaFoto(kartu.dataset.foto, kartu.dataset.tema);
            } else if (aksi === 'detail' && kartu) {
                bukaDetail(kartu, el);
            } else if (aksi === 'foto-modal' && dataAktif) {
                bukaFoto(dataAktif.foto, dataAktif.tema);
            } else if (aksi === 'tutup-modal') {
                tutupDetail();
            } else if (aksi === 'tutup-foto') {
                tutupFoto();
            }
            return;
        }

        // Klik area gelap di luar kotak
        if (e.target === lightbox) { tutupFoto(); }
        else if (e.target === modal) { tutupDetail(); }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') { return; }

        if (!lightbox.hidden) { tutupFoto(); }
        else if (!modal.hidden) { tutupDetail(); }
    });
})();
</script>

<?php include '../../templates/footer.php'; ?>