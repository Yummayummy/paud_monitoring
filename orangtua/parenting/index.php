<?php

include '../../config/auth.php';
include '../../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* ==========================================================
   Kolom "kelompok_usia" (mis. 1-3 Tahun) bersifat opsional.
   Jika kolomnya ada di tabel parenting, badge usia + filter
   usia akan tampil otomatis.
========================================================== */
$adaUsia = false;
$qKol = mysqli_query($conn, "SHOW COLUMNS FROM parenting LIKE 'kelompok_usia'");
if ($qKol && mysqli_num_rows($qKol) > 0) {
    $adaUsia = true;
}

$query = mysqli_query($conn, "
    SELECT *
    FROM parenting
    WHERE status = 'published'
    ORDER BY tanggal_post DESC
");

$artikel       = [];
$hitungKat     = [];
$daftarUsia    = [];

while ($row = mysqli_fetch_assoc($query)) {

    $kat = trim((string) ($row['kategori'] ?? ''));
    $row['_kat'] = $kat !== '' ? $kat : 'Umum';

    $usia = $adaUsia ? trim((string) ($row['kelompok_usia'] ?? '')) : '';
    $row['_usia'] = $usia;

    $hitungKat[$row['_kat']] = ($hitungKat[$row['_kat']] ?? 0) + 1;
    if ($usia !== '') {
        $daftarUsia[$usia] = true;
    }

    $artikel[] = $row;
}

ksort($hitungKat);
$daftarUsia = array_keys($daftarUsia);
natsort($daftarUsia);

$totalArtikel = count($artikel);

$namaBulan = [
    1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
];

function tgl_panjang($tanggal, $namaBulan)
{
    $ts = $tanggal ? strtotime($tanggal) : false;
    return $ts ? date('j', $ts) . ' ' . $namaBulan[(int) date('n', $ts)] . ' ' . date('Y', $ts) : '';
}

function menit_baca($teks)
{
    $kata = preg_split('/\s+/', trim(strip_tags((string) $teks)), -1, PREG_SPLIT_NO_EMPTY);
    return max(1, (int) ceil(count($kata) / 200));
}

function ringkas($teks, $panjang)
{
    $plain = trim(preg_replace('/\s+/', ' ', strip_tags((string) $teks)));
    $out   = mb_substr($plain, 0, $panjang);
    return mb_strlen($plain) > $panjang ? rtrim($out) . '...' : $out;
}

/* Kunci penyimpanan "Tersimpan" per akun (disimpan di browser) */
$kunciSimpan = 'parenting_tersimpan_' . (int) ($_SESSION['id_user'] ?? 0);

include '../../templates/header.php';
include '../../templates/navbar.php';

?>

<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>
.pk{
    --oren:#e8760a;
    --oren-muda:#f59e0b;
    --garis:#e5e7eb;
    --redup:#6b7280;
    --teks:#111827;
    font-family:'Plus Jakarta Sans','Segoe UI',sans-serif;
    color:var(--teks);
}
.pk *{ font-family:inherit; }
.pk a{ color:inherit; text-decoration:none; }

/* ===== Panel pencarian ===== */
.pk-panel{
    background:#fff;
    border:1px solid var(--garis);
    border-radius:20px;
    padding:18px 20px 16px;
    margin-bottom:22px;
}

.pk-baris{ display:flex; gap:12px; align-items:center; flex-wrap:wrap; }

.pk-cari{
    position:relative;
    flex:1;
    min-width:260px;
}
.pk-cari i{ position:absolute; left:16px; top:50%; transform:translateY(-50%); color:#9ca3af; }
.pk-cari input{
    width:100%;
    height:46px;
    border:1px solid var(--garis);
    border-radius:14px;
    background:#fff;
    padding:0 16px 0 44px;
    font-size:14.5px;
    color:var(--teks);
}
.pk-cari input:focus{ outline:none; border-color:var(--oren); box-shadow:0 0 0 3px rgba(232,118,10,.15); }

.pk-usia{
    height:46px;
    border:1px solid var(--garis);
    border-radius:14px;
    background:#fff;
    padding:0 14px;
    font-size:13.5px;
    font-weight:600;
    color:#374151;
}

.pk-tersimpan{
    height:46px;
    display:inline-flex;
    align-items:center;
    gap:8px;
    border:1px solid var(--garis);
    border-radius:14px;
    background:#f6f7f9;
    padding:0 18px;
    font-size:13.5px;
    font-weight:600;
    color:#374151;
    cursor:pointer;
    white-space:nowrap;
}
.pk-tersimpan:hover{ background:#eceef2; }
.pk-tersimpan.aktif{ background:#fff3e2; border-color:var(--oren-muda); color:#b45309; }

/* ===== Chip topik ===== */
.pk-chips{ display:flex; flex-wrap:wrap; gap:10px; margin-top:16px; }

.pk-chip{
    border:0;
    background:#f1f3f6;
    color:#374151;
    border-radius:999px;
    padding:9px 18px;
    font-size:13px;
    font-weight:700;
    cursor:pointer;
    transition:background .15s, color .15s;
}
.pk-chip:hover{ background:#e5e8ee; }
.pk-chip.aktif{ background:var(--oren); color:#fff; }

/* ===== Grid kartu ===== */
.pk-grid{
    display:grid;
    grid-template-columns:repeat(3,minmax(0,1fr));
    gap:26px;
}

.pk-kartu{
    position:relative;
    background:#fff;
    border:1px solid var(--garis);
    border-radius:20px;
    overflow:hidden;
    display:flex;
    flex-direction:column;
    transition:box-shadow .2s, transform .2s;
}
.pk-kartu:hover{ box-shadow:0 14px 30px rgba(17,24,39,.10); transform:translateY(-2px); }

.pk-foto{
    position:relative;
    aspect-ratio:2/1;
    background:#eef0f4;
    overflow:hidden;
}
.pk-foto img,
.pk-foto .pk-kosongfoto{ display:block; width:100%; height:100%; object-fit:cover; }
.pk-kosongfoto{ background:linear-gradient(135deg,#f59e0b,#e8760a 55%,#c2410c); }

.pk-badges{
    position:absolute;
    top:12px;
    left:12px;
    display:flex;
    gap:6px;
    z-index:2;
    flex-wrap:wrap;
    max-width:calc(100% - 70px);
}
.pk-badge{
    border-radius:8px;
    padding:5px 10px;
    font-size:10.5px;
    font-weight:800;
    letter-spacing:.06em;
    text-transform:uppercase;
}
.pk-badge.kat{ background:rgba(255,255,255,.92); color:#9a3412; }
.pk-badge.usia{ background:rgba(55,65,81,.88); color:#fff; letter-spacing:.02em; text-transform:none; }

.pk-simpan{
    position:absolute;
    top:12px;
    right:12px;
    z-index:4;
    width:38px;
    height:38px;
    border:0;
    border-radius:12px;
    background:rgba(255,255,255,.92);
    color:#4b5563;
    display:flex;
    align-items:center;
    justify-content:center;
    font-size:16px;
    cursor:pointer;
    transition:background .15s, color .15s;
}
.pk-simpan:hover{ background:#fff; }
.pk-simpan.aktif{ background:var(--oren-muda); color:#fff; }

.pk-isi{ padding:18px 22px 22px; display:flex; flex-direction:column; flex:1; }

.pk-meta{
    display:flex;
    align-items:center;
    gap:10px;
    font-size:12px;
    color:var(--redup);
    margin-bottom:12px;
}
.pk-meta .titik{ opacity:.7; }

.pk-judul{
    font-size:18px;
    font-weight:800;
    line-height:1.4;
    margin:0 0 10px;
    color:#0f172a;
}
/* link seluruh kartu */
.pk-judul a::after{ content:''; position:absolute; inset:0; z-index:1; }
.pk-kartu:hover .pk-judul a{ color:var(--oren); }

.pk-desc{
    font-size:13.5px;
    line-height:1.65;
    color:#4b5563;
    margin:0;
}

.pk-kosong{
    display:none;
    text-align:center;
    padding:70px 20px;
    color:var(--redup);
    background:#fff;
    border:1px solid var(--garis);
    border-radius:20px;
}
.pk-kosong.tampil{ display:block; }
.pk-kosong i{ font-size:40px; display:block; margin-bottom:12px; opacity:.55; }
.pk-kosong h5{ font-weight:800; color:var(--teks); margin-bottom:6px; }

@media (max-width:1200px){ .pk-grid{ grid-template-columns:repeat(2,minmax(0,1fr)); } }
@media (max-width:760px){ .pk-grid{ grid-template-columns:1fr; } }
</style>

<div class="d-flex">

<?php include '../sidebar_orang_tua.php'; ?>

<div class="content flex-grow-1">

<div class="pk">

<?php if ($totalArtikel > 0): ?>

    <!-- ===== Cari + filter ===== -->
    <div class="pk-panel">

        <div class="pk-baris">

            <div class="pk-cari">
                <i class="bi bi-search"></i>
                <input type="text" id="pkCari" autocomplete="off"
                       placeholder="Cari artikel seputar gizi, stimulasi bicara, motorik...">
            </div>

            <?php if ($adaUsia && count($daftarUsia) > 0): ?>
                <select id="pkUsia" class="pk-usia" aria-label="Kelompok usia">
                    <option value="">Semua Kelompok Usia</option>
                    <?php foreach ($daftarUsia as $u): ?>
                        <option value="<?= htmlspecialchars($u); ?>"><?= htmlspecialchars($u); ?></option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>

            <button type="button" class="pk-tersimpan" id="pkTersimpan">
                <i class="bi bi-bookmark"></i> Tersimpan (<span id="pkJmlSimpan">0</span>)
            </button>

        </div>

        <div class="pk-chips">
            <button type="button" class="pk-chip aktif" data-kat="">Semua Topik (<?= (int) $totalArtikel; ?>)</button>
            <?php foreach ($hitungKat as $kat => $jml): ?>
                <button type="button" class="pk-chip" data-kat="<?= htmlspecialchars($kat); ?>">
                    <?= htmlspecialchars($kat); ?>
                </button>
            <?php endforeach; ?>
        </div>

    </div>

    <!-- ===== Kartu artikel ===== -->
    <div class="pk-grid" id="pkGrid">

    <?php foreach ($artikel as $a): ?>

        <?php
        $foto   = !empty($a['foto']) ? '../../uploads/parenting/' . $a['foto'] : '';
        $cariTx = strtolower($a['judul'] . ' ' . $a['_kat'] . ' ' . strip_tags((string) $a['deskripsi']) . ' ' . ($a['nama_penulis'] ?? ''));
        ?>

        <article class="pk-kartu"
                 data-id="<?= (int) $a['id_parenting']; ?>"
                 data-kat="<?= htmlspecialchars($a['_kat']); ?>"
                 data-usia="<?= htmlspecialchars($a['_usia']); ?>"
                 data-cari="<?= htmlspecialchars(mb_strtolower($cariTx)); ?>">

            <div class="pk-foto">

                <?php if ($foto !== ''): ?>
                    <img src="<?= htmlspecialchars($foto); ?>" alt="<?= htmlspecialchars($a['judul']); ?>" loading="lazy">
                <?php else: ?>
                    <div class="pk-kosongfoto"></div>
                <?php endif; ?>

                <div class="pk-badges">
                    <span class="pk-badge kat"><?= htmlspecialchars($a['_kat']); ?></span>
                    <?php if ($a['_usia'] !== ''): ?>
                        <span class="pk-badge usia"><?= htmlspecialchars($a['_usia']); ?></span>
                    <?php endif; ?>
                </div>

                <button type="button" class="pk-simpan" title="Simpan artikel" aria-label="Simpan artikel">
                    <i class="bi bi-bookmark-fill"></i>
                </button>

            </div>

            <div class="pk-isi">

                <div class="pk-meta">
                    <span><i class="bi bi-clock"></i> <?= menit_baca($a['deskripsi']); ?> menit baca</span>
                    <span class="titik">&bull;</span>
                    <span><?= htmlspecialchars(tgl_panjang($a['tanggal_post'], $namaBulan)); ?></span>
                </div>

                <h3 class="pk-judul">
                    <a href="detail.php?id=<?= (int) $a['id_parenting']; ?>"><?= htmlspecialchars($a['judul']); ?></a>
                </h3>

                <p class="pk-desc"><?= htmlspecialchars(ringkas($a['deskripsi'], 150)); ?></p>

            </div>

        </article>

    <?php endforeach; ?>

    </div>

    <div class="pk-kosong" id="pkKosong">
        <i class="bi bi-search"></i>
        <h5 id="pkKosongJudul">Artikel tidak ditemukan</h5>
        <div id="pkKosongIsi">Coba kata kunci lain atau pilih topik yang berbeda.</div>
    </div>

<?php else: ?>

    <div class="pk-kosong tampil">
        <i class="bi bi-journal-richtext"></i>
        <h5>Belum ada artikel parenting</h5>
        <div>Artikel baru akan muncul di sini setelah dipublikasikan.</div>
    </div>

<?php endif; ?>

</div>

</div>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    var kartu = document.querySelectorAll('.pk-kartu');
    if (!kartu.length) { return; }

    var input   = document.getElementById('pkCari');
    var usiaSel = document.getElementById('pkUsia');
    var chips   = document.querySelectorAll('.pk-chip');
    var btnSimp = document.getElementById('pkTersimpan');
    var jmlSimp = document.getElementById('pkJmlSimpan');
    var kosong  = document.getElementById('pkKosong');

    var KUNCI = <?= json_encode($kunciSimpan); ?>;
    var kat = '';
    var hanyaSimpan = false;
    var simpan = [];

    /* ---------- Tersimpan (disimpan di browser) ---------- */
    try { simpan = JSON.parse(localStorage.getItem(KUNCI) || '[]') || []; } catch (e) { simpan = []; }

    var idAda = {};
    kartu.forEach(function (k) { idAda[k.dataset.id] = true; });
    simpan = simpan.filter(function (id) { return idAda[id]; });

    function tulisSimpan() {
        try { localStorage.setItem(KUNCI, JSON.stringify(simpan)); } catch (e) {}
        jmlSimp.textContent = simpan.length;
    }

    function tandaiSimpan() {
        kartu.forEach(function (k) {
            var aktif = simpan.indexOf(k.dataset.id) !== -1;
            k.querySelector('.pk-simpan').classList.toggle('aktif', aktif);
        });
    }

    /* ---------- Filter ---------- */
    function terapkan() {
        var q    = input.value.trim().toLowerCase();
        var usia = usiaSel ? usiaSel.value : '';
        var n    = 0;

        kartu.forEach(function (k) {
            var cocok =
                (kat === ''  || k.dataset.kat === kat) &&
                (usia === '' || k.dataset.usia === usia) &&
                (q === ''    || k.dataset.cari.indexOf(q) !== -1) &&
                (!hanyaSimpan || simpan.indexOf(k.dataset.id) !== -1);

            k.style.display = cocok ? '' : 'none';
            if (cocok) { n++; }
        });

        var judul = document.getElementById('pkKosongJudul');
        var isi   = document.getElementById('pkKosongIsi');

        if (hanyaSimpan && simpan.length === 0) {
            judul.textContent = 'Belum ada artikel tersimpan';
            isi.textContent   = 'Klik ikon penanda di pojok foto artikel untuk menyimpannya.';
        } else {
            judul.textContent = 'Artikel tidak ditemukan';
            isi.textContent   = 'Coba kata kunci lain atau pilih topik yang berbeda.';
        }

        kosong.classList.toggle('tampil', n === 0);
    }

    kartu.forEach(function (k) {
        k.querySelector('.pk-simpan').addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();

            var i = simpan.indexOf(k.dataset.id);
            if (i === -1) { simpan.push(k.dataset.id); } else { simpan.splice(i, 1); }

            tulisSimpan();
            tandaiSimpan();
            if (hanyaSimpan) { terapkan(); }
        });
    });

    btnSimp.addEventListener('click', function () {
        hanyaSimpan = !hanyaSimpan;
        btnSimp.classList.toggle('aktif', hanyaSimpan);
        terapkan();
    });

    input.addEventListener('input', terapkan);
    if (usiaSel) { usiaSel.addEventListener('change', terapkan); }

    chips.forEach(function (c) {
        c.addEventListener('click', function () {
            chips.forEach(function (x) { x.classList.remove('aktif'); });
            this.classList.add('aktif');
            kat = this.dataset.kat;
            terapkan();
        });
    });

    tulisSimpan();
    tandaiSimpan();
    terapkan();
});
</script>

<?php include '../../templates/footer.php'; ?>