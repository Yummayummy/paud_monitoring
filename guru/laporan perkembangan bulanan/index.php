<?php
include '../../config/auth.php';
include '../../config/database.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$namaBulan = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
$infoAspek = [
    'kognitif'         => ['Kognitif', 'bi-lightbulb', '#2563eb', '#e8f0ff'],
    'motorik'          => ['Motorik', 'bi-person-walking', '#ea580c', '#fff0e3'],
    'sosial emosional' => ['Sosial Emosional', 'bi-emoji-smile', '#db2777', '#fdeaf3'],
    'agama'            => ['Agama', 'bi-stars', '#0d9488', '#e0f7f3'],
];
$infoCapaian = ['BB'=>'Belum Berkembang', 'MB'=>'Mulai Berkembang', 'BSH'=>'Berkembang Sesuai Harapan', 'BSB'=>'Berkembang Sangat Baik'];
$warna = ['BB'=>['#dc2626','#fee2e2'], 'MB'=>['#d97706','#fef3c7'], 'BSH'=>['#2563eb','#dbeafe'], 'BSB'=>['#16a34a','#dcfce7']];

function e($v) { return htmlspecialchars((string) $v); }

function q_rows($conn, $sql, $types = '', $params = []) {
    $st = mysqli_prepare($conn, $sql);
    if ($types !== '') mysqli_stmt_bind_param($st, $types, ...$params);
    mysqli_stmt_execute($st);
    $rows = mysqli_fetch_all(mysqli_stmt_get_result($st), MYSQLI_ASSOC);
    mysqli_stmt_close($st);
    return $rows;
}

function label_ym($ym) {
    global $namaBulan;
    if (!preg_match('/^(\d{4})-(\d{2})$/', (string) $ym, $m) || !isset($namaBulan[(int) $m[2]])) return '-';
    return $namaBulan[(int) $m[2]] . ' ' . $m[1];
}

function angka($a) {
    return ($a === null || $a === '') ? '' : rtrim(rtrim(number_format((float) $a, 2, '.', ''), '0'), '.');
}

function usia($lahir, $ym) {
    if (empty($lahir) || $lahir === '0000-00-00') return '';
    $l = new DateTime($lahir);
    $a = (new DateTime($ym . '-01'))->modify('last day of this month');
    if ($l > $a) return '';
    $d = $l->diff($a);
    return $d->y . ' Tahun ' . $d->m . ' Bulan';
}

// ===== Filter =====
$status = is_string($_GET['status'] ?? null) ? $_GET['status'] : '';
$cari   = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$bulan  = (int) ($_GET['bulan'] ?? 0);
$tahun  = (int) ($_GET['tahun'] ?? 0);
if ($bulan < 1 || $bulan > 12) $bulan = (int) date('n');
if ($tahun < 2000 || $tahun > 2100) $tahun = (int) date('Y');
$ymDipilih = sprintf('%04d-%02d', $tahun, $bulan);
$detailId = (int) ($_GET['detail'] ?? 0);
$ymGet    = is_string($_GET['ym'] ?? null) ? $_GET['ym'] : '';

function url_halaman($ubah = []) {
    global $bulan, $tahun, $cari;
    $p = array_merge(['q'=>$cari, 'bulan'=>$bulan, 'tahun'=>$tahun], $ubah);
    return 'index.php?' . http_build_query(array_filter($p, fn($v) => $v !== ''));
}

$siswa = [];
foreach (q_rows($conn, "SELECT * FROM siswa ORDER BY nama_siswa") as $s) $siswa[(int) $s['id_siswa']] = $s;
if (!isset($siswa[$detailId])) $detailId = 0;

// ===== Data =====
$lapBulan = $tampil = $perBulan = $perAspek = [];
$ymAktif = null;

if ($detailId === 0) {
    foreach (q_rows($conn, "SELECT id_siswa, aspek_perkembangan, capaian FROM laporan_perkembangan
        WHERE MONTH(bulan) = ? AND YEAR(bulan) = ? ORDER BY id_laporan", 'ii', [$bulan, $tahun]) as $r) {
        $lapBulan[$r['id_siswa']][strtolower(trim((string) $r['aspek_perkembangan']))] = $r['capaian'];
    }
    $tampil = $siswa;
} else {
    foreach (q_rows($conn, "SELECT *, DATE_FORMAT(bulan, '%Y-%m') AS ym FROM laporan_perkembangan
        WHERE id_siswa = ? ORDER BY bulan DESC, id_laporan", 'i', [$detailId]) as $r) {
        $perBulan[$r['ym'] ?? 'tanpa-bulan'][] = $r;
    }
    if (isset($perBulan[$ymGet])) $ymAktif = $ymGet;
    elseif (isset($perBulan[$ymDipilih])) $ymAktif = $ymDipilih;
    elseif ($perBulan) $ymAktif = array_key_first($perBulan);

    if ($ymAktif !== null) {
        foreach ($perBulan[$ymAktif] as $r) $perAspek[strtolower(trim((string) $r['aspek_perkembangan']))] = $r;
    }
}

$notif = [
    'tambah_sukses'   => ['Laporan perkembangan berhasil disimpan.', 'ok'],
    'edit_sukses'     => ['Perubahan laporan berhasil disimpan.', 'ok'],
    'hapus_sukses'    => ['Laporan berhasil dihapus.', 'ok'],
    'tidak_ditemukan' => ['Laporan tidak ditemukan atau sudah terhapus.', 'gagal'],
    'gagal'           => ['Aksi gagal dilakukan.', 'gagal'],
];

include '../../templates/header.php';
?>
<link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;700;800&display=swap" rel="stylesheet">
<style>
.content.guru-lap{background:#f7f9fc;min-height:100vh;padding:24px 28px 40px;min-width:0;font-family:'Nunito','Segoe UI',sans-serif;color:#1f2937}
.lap-wrap{max-width:1120px;margin:0 auto}
.lap-wrap h2{font-size:26px;font-weight:800;margin:0}
.redup{color:#6b7280;font-size:13px}
.popup{margin:auto;border:0;border-radius:18px;padding:28px 32px;width:min(340px,90vw);text-align:center;box-shadow:0 20px 50px rgba(0,0,0,.25)}
.popup::backdrop{background:rgba(15,23,42,.5)}
.popup>i{font-size:52px}
.popup h5{font-weight:800;margin:8px 0}
.kartu{background:#fff;border:1px solid #e8edf5;border-radius:16px;padding:14px 16px;margin-bottom:12px}
.tb{display:inline-flex;align-items:center;gap:6px;padding:9px 15px;border:0;border-radius:12px;background:#eef2f9;color:#374151;font-size:13.5px;font-weight:700;text-decoration:none;white-space:nowrap}
.tb:hover{background:#eef4ff;color:#2563eb}
.tb.biru,.tb.biru:hover{background:#2563eb;color:#fff}
.avatar{width:44px;height:44px;border-radius:14px;background:#eef4ff;color:#2563eb;font-weight:800;display:flex;align-items:center;justify-content:center}
.atas{display:flex;justify-content:space-between;flex-wrap:wrap;gap:10px;margin-bottom:14px}
.pil-bulan{display:flex;gap:8px;overflow-x:auto;padding-bottom:10px}
.lembar-bungkus{background:#eef2f9;border-radius:18px;padding:24px 16px;overflow-x:auto}
.lembar{max-width:820px;min-width:640px;margin:0 auto;background:#fff;border:1px solid #d5dcea;padding:46px 54px 40px;font-family:Georgia,'Times New Roman',serif;color:#111;font-size:14px}
.rp-judul{text-align:center;border-bottom:3px double #111;padding-bottom:14px;margin-bottom:22px}
.rp-judul h1{font-size:21px;font-weight:700;text-transform:uppercase;margin:6px 0}
.rp-id{width:100%;margin-bottom:22px}
.rp-id td{padding:3px 4px;vertical-align:top}
.rp-tabel{width:100%;border-collapse:collapse;margin-bottom:10px}
.rp-tabel th,.rp-tabel td{border:1px solid #111;padding:8px 9px;vertical-align:top}
.rp-tabel th{background:#f3f4f6;text-align:center;vertical-align:middle}
.rp-tabel td.cek{text-align:center;width:46px;font-weight:700;vertical-align:middle}
.rp-ttd{display:grid;grid-template-columns:1fr 1fr;gap:30px;text-align:center}
.rp-ttd div div{border-top:1px solid #111;width:78%;margin:74px auto 0}
.periode{display:flex;align-items:center;justify-content:space-between;gap:8px}
.judul-bulan{font-size:20px;font-weight:800}
.cari-bulan{display:flex;align-items:center;gap:10px;background:#fff;border:2px solid #2563eb;border-radius:16px;padding:6px 6px 6px 16px;margin-bottom:12px}
.cari-bulan i{color:#2563eb}
.cari-bulan input{flex:1;min-width:0;border:0;outline:0;font-size:15px;height:40px}
.legenda{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;margin-top:18px}
.legenda div{display:flex;align-items:center;gap:12px;padding:12px 14px;border-radius:14px;font-size:13px;font-weight:600}
.legenda b{background:#fff;border-radius:10px;min-width:46px;padding:6px 0;text-align:center}
.bar{height:10px;border-radius:9px;background:#e8edf5;overflow:hidden;margin-top:8px}
.bar div{height:100%;background:#16a34a}
.cari{width:100%;height:48px;border:1px solid #d5dcea;border-radius:14px;padding:0 16px;font-size:15px;margin-bottom:10px}
.tab{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px}
.siswa{display:flex;flex-wrap:wrap;align-items:center;gap:14px}
.siswa[hidden]{display:none}
.siswa .isi{flex:1;min-width:200px}
.label{display:inline-block;padding:2px 10px;border-radius:99px;font-size:12px;font-weight:800;margin-left:6px}
.nilai{display:inline-block;margin:6px 12px 0 0;font-size:12.5px;color:#4b5563}
.aksi{display:flex;gap:8px;flex-wrap:wrap}
.aksi .tb{min-height:42px}
@media print{
    nav,.navbar,.sidebar,aside,footer,.no-print{display:none!important}
    .content.guru-lap{padding:0!important;background:#fff!important}
    .lembar-bungkus{background:#fff;padding:0;overflow:visible}
    .lembar{border:0;max-width:none;min-width:0;padding:10mm 8mm}
    @page{size:A4;margin:12mm}
}
</style>

<?php include '../../templates/navbar.php'; ?>
<div class="d-flex">
<?php include '../../guru/sidebar_guru.php'; ?>
<div class="content guru-lap flex-grow-1">
<div class="lap-wrap">

<div class="no-print mb-3">
    <h2>Laporan Perkembangan Bulanan</h2>
    <div class="redup">Pilih bulan, lalu isi atau lihat laporan tiap siswa.</div>
</div>

<?php if (isset($notif[$status])): $ok = $notif[$status][1] === 'ok'; ?>
    <dialog id="popup" class="popup no-print">
        <i class="bi <?= $ok ? 'bi-check-circle-fill' : 'bi-x-circle-fill' ?>" style="color:<?= $ok ? '#16a34a' : '#dc2626' ?>"></i>
        <h5><?= $ok ? 'Berhasil' : 'Gagal' ?></h5>
        <p><?= e($notif[$status][0]) ?></p>
        <form method="dialog"><button class="tb biru">OK</button></form>
    </dialog>
    <script>
        document.getElementById('popup').showModal();
        // Hapus status dari alamat agar popup tidak muncul lagi saat refresh
        const alamat = new URL(location.href);
        alamat.searchParams.delete('status');
        history.replaceState(null, '', alamat);
    </script>
<?php endif; ?>

<?php if ($detailId === 0): ?>
<!-- ===================== DAFTAR SISWA ===================== -->
<?php
$baris = [];
$jumlah = ['kosong' => 0, 'lengkap' => 0];
foreach ($tampil as $id => $s) {
    $ada = array_filter(array_intersect_key($lapBulan[$id] ?? [], $infoAspek));
    $st  = count($ada) === count($infoAspek) ? 'lengkap' : 'kosong';
    $jumlah[$st]++;
    $baris[$id] = [$s, $ada, $st];
}
$persen = $siswa ? round($jumlah['lengkap'] / count($siswa) * 100) : 0;
$geser = function ($n) use ($bulan, $tahun) {
    $t = mktime(0, 0, 0, $bulan + $n, 1, $tahun);
    return url_halaman(['bulan' => date('n', $t), 'tahun' => date('Y', $t)]);
};
?>
<form id="formBulan" class="cari-bulan" data-tahun="<?= $tahun ?>">
    <i class="bi bi-search"></i>
    <input type="search" id="teksBulan" list="daftarBulan" autocomplete="off" placeholder="Cari bulan, contoh: November 2026">
    <datalist id="daftarBulan">
        <?php foreach ([$tahun, $tahun - 1] as $t): foreach ($namaBulan as $n): ?>
            <option value="<?= $n . ' ' . $t ?>"></option>
        <?php endforeach; endforeach; ?>
    </datalist>
    <button class="tb biru">Cari</button>
</form>
<div id="salahBulan" class="text-danger small mb-2" hidden>Bulan tidak dikenali. Contoh: Januari 2026.</div>

<div class="kartu">
    <div class="periode">
        <a class="tb" href="<?= e($geser(-1)) ?>" title="Bulan sebelumnya"><i class="bi bi-chevron-left"></i></a>
        <strong class="judul-bulan"><?= e(label_ym($ymDipilih)) ?></strong>
        <a class="tb" href="<?= e($geser(1)) ?>" title="Bulan berikutnya"><i class="bi bi-chevron-right"></i></a>
    </div>
    <div class="bar"><div style="width:<?= $persen ?>%"></div></div>
    <div class="redup text-center mt-2"><?= $jumlah['lengkap'] ?> dari <?= count($siswa) ?> siswa sudah lengkap</div>
</div>

<input type="search" id="cari" class="cari" placeholder="Ketik nama siswa..." value="<?= e($cari) ?>">

<div class="tab">
    <button type="button" class="tb biru" data-f="">Semua (<?= count($siswa) ?>)</button>
    <button type="button" class="tb" data-f="kosong">Belum diisi (<?= $jumlah['kosong'] ?>)</button>
    <button type="button" class="tb" data-f="lengkap">Lengkap (<?= $jumlah['lengkap'] ?>)</button>
</div>

<?php foreach ($baris as $id => [$s, $ada, $st]):
    $q = http_build_query(['id_siswa' => $id, 'bulan' => $ymDipilih]);
    [$teks, $fg, $bg] = [
        'kosong'  => ['Belum diisi', '#6b7280', '#eef2f9'],
        'lengkap' => ['Lengkap', '#15803d', '#dcfce7'],
    ][$st];
?>
    <div class="kartu siswa" data-nama="<?= e(mb_strtolower((string) $s['nama_siswa'])) ?>" data-st="<?= $st ?>">
        <div class="avatar"><?= e(mb_strtoupper(mb_substr(trim((string) $s['nama_siswa']), 0, 1))) ?></div>
        <div class="isi">
            <strong><?= e($s['nama_siswa']) ?></strong>
            <span class="label" style="color:<?= $fg ?>;background:<?= $bg ?>"><?= $teks ?></span>
            <div>
                <?php foreach ($ada as $k => $c): ?>
                    <span class="nilai"><?= $infoAspek[$k][0] ?> <b style="color:<?= $warna[$c][0] ?? '#374151' ?>"><?= e($c) ?></b></span>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="aksi">
            <a class="tb biru" href="<?= $ada ? 'edit.php' : 'tambah.php' ?>?<?= e($q) ?>">
                <i class="bi <?= $ada ? 'bi-pencil-square' : 'bi-plus-circle' ?>"></i> <?= $ada ? 'Edit Data' : 'Tambah Data' ?>
            </a>
            <a class="tb" href="<?= e(url_halaman(['detail' => $id])) ?>"><i class="bi bi-eye"></i> Lihat Detail</a>
        </div>
    </div>
<?php endforeach; ?>

<div id="kosong" class="kartu text-center py-4" hidden>Tidak ada siswa untuk ditampilkan.</div>

<div class="legenda">
    <?php foreach ($infoCapaian as $k => $ket): ?>
        <div style="background:<?= $warna[$k][1] ?>">
            <b style="color:<?= $warna[$k][0] ?>"><?= $k ?></b>
            <span><?= $ket ?></span>
        </div>
    <?php endforeach; ?>
</div>

<script>
document.getElementById('formBulan').onsubmit = function (ev) {
    ev.preventDefault();
    const nama = <?= json_encode(array_values($namaBulan)) ?>;
    const teks = document.getElementById('teksBulan').value.trim().toLowerCase();
    const [kata = '', tahun = this.dataset.tahun] = teks.split(/\s+/);
    const i = kata.length >= 3 ? nama.findIndex(n => n.toLowerCase().startsWith(kata)) : -1;
    const salah = i < 0 || !/^20\d\d$/.test(tahun);
    document.getElementById('salahBulan').hidden = !salah;
    if (!salah) location = 'index.php?bulan=' + (i + 1) + '&tahun=' + tahun;
};

(() => {
    const cari = document.getElementById('cari');
    const tombol = document.querySelectorAll('.tab button');
    let filter = '';
    function saring() {
        let tampil = 0;
        document.querySelectorAll('.siswa').forEach(el => {
            el.hidden = !el.dataset.nama.includes(cari.value.trim().toLowerCase()) || (filter !== '' && el.dataset.st !== filter);
            if (!el.hidden) tampil++;
        });
        document.getElementById('kosong').hidden = tampil > 0;
    }
    tombol.forEach(t => t.onclick = () => {
        filter = t.dataset.f;
        tombol.forEach(x => x.classList.toggle('biru', x === t));
        saring();
    });
    cari.oninput = saring;
    saring();
})();
</script>

<?php else: $s = $siswa[$detailId]; ?>
<!-- ============ LIHAT DETAIL: hanya lihat dan unduh ============ -->
<div class="atas no-print">
    <a class="tb" href="<?= e(url_halaman()) ?>"><i class="bi bi-arrow-left"></i> Kembali ke Daftar</a>
    <?php if ($ymAktif !== null): ?>
        <button type="button" class="tb biru" onclick="window.print()"><i class="bi bi-download"></i> Unduh Raport</button>
    <?php endif; ?>
</div>

<div class="kartu no-print">
    <strong><?= e($s['nama_siswa']) ?></strong>
    <div class="redup">NIS: <?= e(($s['nis'] ?? '') ?: '-') ?></div>
</div>

<div class="pil-bulan no-print">
    <?php foreach (array_keys($perBulan) as $ym): ?>
        <a class="tb <?= $ym === $ymAktif ? 'biru' : '' ?>" href="<?= e(url_halaman(['detail' => $detailId, 'ym' => $ym])) ?>"><?= e(label_ym($ym)) ?></a>
    <?php endforeach; ?>
</div>

<?php if ($ymAktif === null): ?>
    <div class="kartu text-center py-5">Belum ada laporan untuk <?= e($s['nama_siswa']) ?>.</div>
<?php else:
    $p = $perBulan[$ymAktif][0];
    $bb = angka($p['berat_badan']);
    $tb = angka($p['tinggi_badan']);
?>
<div class="lembar-bungkus"><div class="lembar">
    <div class="rp-judul">
        <div>PAUD LATANSA</div>
        <h1>Laporan Perkembangan Anak Didik Bulanan</h1>
        <i>Penilaian Bulan <?= e(label_ym($ymAktif)) ?></i>
    </div>

    <table class="rp-id">
        <tr><td>Nama Anak</td><td>: <b><?= e($s['nama_siswa']) ?></b></td><td>Bulan</td><td>: <b><?= e(label_ym($ymAktif)) ?></b></td></tr>
        <tr><td>NIS</td><td>: <b><?= e(($s['nis'] ?? '') ?: '-') ?></b></td><td>Semester</td><td>: <b><?= e($p['semester'] ?: '-') ?></b></td></tr>
        <tr><td>Usia</td><td>: <b><?= e(usia($s['tanggal_lahir'] ?? '', $ymAktif) ?: '-') ?></b></td><td>BB / TB</td><td>: <b><?= $bb !== '' ? $bb . ' kg' : '-' ?> / <?= $tb !== '' ? $tb . ' cm' : '-' ?></b></td></tr>
    </table>

    <table class="rp-tabel">
        <tr>
            <th rowspan="2">No</th><th rowspan="2">Aspek Perkembangan</th><th colspan="4">Capaian</th><th rowspan="2">Catatan Guru</th>
        </tr>
        <tr><?php foreach ($infoCapaian as $k => $ket): ?><th><?= $k ?></th><?php endforeach; ?></tr>
        <?php $no = 0; foreach ($infoAspek as $kunci => $g): $r = $perAspek[$kunci] ?? null; ?>
            <tr>
                <td><?= ++$no ?></td>
                <td><b><?= $g[0] ?></b></td>
                <?php foreach ($infoCapaian as $k => $ket): ?>
                    <td class="cek"><?= ($r['capaian'] ?? '') === $k ? '✓' : '' ?></td>
                <?php endforeach; ?>
                <td><?= $r ? nl2br(e(trim((string) $r['catatan_guru']) ?: 'Belum ada catatan.')) : 'Belum dinilai.' ?></td>
            </tr>
        <?php endforeach; ?>
    </table>

    <p><b>Keterangan:</b>
        <?php foreach ($infoCapaian as $k => $ket): ?><b><?= $k ?></b> = <?= $ket ?>&nbsp;&nbsp; <?php endforeach; ?>
    </p>

    <p class="text-end"><?= date('j') . ' ' . $namaBulan[(int) date('n')] . ' ' . date('Y') ?></p>

    <div class="rp-ttd">
        <div>Orang Tua / Wali<div>(............................)</div></div>
        <div>Guru Kelas<div>(............................)</div></div>
    </div>
</div></div>
<?php endif; ?>
<?php endif; ?>

</div>
</div>
</div>
<?php include '../../templates/footer.php'; ?>