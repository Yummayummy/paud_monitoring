<?php
include '../../config/auth.php';
include '../../config/database.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
date_default_timezone_set('Asia/Jakarta');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_absensi'])) {
    $_SESSION['csrf_absensi'] = bin2hex(random_bytes(32));
}

/* ==========================================================
   MENYESUAIKAN DIRI DENGAN TABEL absensi KAMU
   - Pilihan status dibaca dari enum kolom status_kehadiran
     (alpa / alpha, dan sakit hanya muncul kalau ada di enum)
   - Kolom jam (jam_masuk / jam_datang / jam) dipakai jika ada
========================================================== */
$enumStatus = [];
$qKol = mysqli_query($conn, "SHOW COLUMNS FROM absensi LIKE 'status_kehadiran'");
if ($kol = mysqli_fetch_assoc($qKol)) {
    if (preg_match_all("/'([^']+)'/", (string) $kol['Type'], $mm)) {
        $enumStatus = array_map('strtolower', $mm[1]);
    }
}

$nilaiAlpha = in_array('alpa', $enumStatus, true) ? 'alpa' : (in_array('alpha', $enumStatus, true) ? 'alpha' : 'alpha');
$adaSakit   = in_array('sakit', $enumStatus, true);

/* nilai di database => [label, warna] */
$pilihanStatus = ['hadir' => ['Hadir', '#059669']];
if ($adaSakit) { $pilihanStatus['sakit'] = ['Sakit', '#2563eb']; }
$pilihanStatus['izin']      = ['Izin', '#d97706'];
$pilihanStatus[$nilaiAlpha] = ['Alpa', '#dc2626'];

$kolomJam = '';
$qAll = mysqli_query($conn, "SHOW COLUMNS FROM absensi");
$namaKolom = [];
while ($k = mysqli_fetch_assoc($qAll)) {
    $namaKolom[] = strtolower($k['Field']);
}
foreach (['jam_masuk', 'jam_datang', 'jam'] as $kandidat) {
    if (in_array($kandidat, $namaKolom, true)) { $kolomJam = $kandidat; break; }
}

/* ---------- Tanggal ---------- */
$hariIni = date('Y-m-d');

function tanggal_valid($t)
{
    $d = DateTime::createFromFormat('Y-m-d', (string) $t);
    return $d && $d->format('Y-m-d') === $t;
}

$tanggal = $hariIni;
if (isset($_POST['tanggal']) && tanggal_valid($_POST['tanggal'])) {
    $tanggal = $_POST['tanggal'];
} elseif (isset($_GET['tanggal']) && tanggal_valid($_GET['tanggal'])) {
    $tanggal = $_GET['tanggal'];
}
if ($tanggal > $hariIni) {
    $tanggal = $hariIni;
}

/* ---------- Siswa ---------- */
$daftarSiswa = [];

$q = mysqli_query($conn, "SELECT * FROM siswa ORDER BY nama_siswa ASC");

while ($r = mysqli_fetch_assoc($q)) {
    $daftarSiswa[(int) $r['id_siswa']] = $r;
}

/* ---------- Mode absensi per siswa ---------- */
$idSiswaTerpilih = null;

$rawIdSiswa = $_POST['id_siswa'] ?? $_GET['id_siswa'] ?? '';

if ($rawIdSiswa !== '') {
    $idSiswaTerpilih = filter_var(
        $rawIdSiswa,
        FILTER_VALIDATE_INT
    );

    if (!$idSiswaTerpilih || !isset($daftarSiswa[$idSiswaTerpilih])) {
        http_response_code(404);
        exit('Data siswa tidak ditemukan.');
    }

    // Jika ID siswa dikirim, tampilkan siswa tersebut saja.
    $daftarSiswa = [
        $idSiswaTerpilih => $daftarSiswa[$idSiswaTerpilih]
    ];
}

/* ---------- Absensi yang sudah ada pada tanggal ini ---------- */
$sudah = [];   // id_siswa => [id_absensi, status, keterangan, jam]
$sqlAda = "SELECT id_absensi, id_siswa, status_kehadiran, keterangan"
        . ($kolomJam !== '' ? ", `$kolomJam` AS jam" : "")
        . " FROM absensi WHERE tanggal = ? ORDER BY id_absensi ASC";
$st = mysqli_prepare($conn, $sqlAda);
mysqli_stmt_bind_param($st, "s", $tanggal);
mysqli_stmt_execute($st);
$res = mysqli_stmt_get_result($st);
while ($r = mysqli_fetch_assoc($res)) {
    $sid = (int) $r['id_siswa'];
    if (!isset($sudah[$sid])) {
        $sudah[$sid] = [
            'id'    => (int) $r['id_absensi'],
            'status'=> strtolower((string) $r['status_kehadiran']),
            'ket'   => (string) ($r['keterangan'] ?? ''),
            'jam'   => isset($r['jam']) ? substr((string) $r['jam'], 0, 5) : '',
        ];
    }
}
mysqli_stmt_close($st);

/* ==========================================================
   SIMPAN (POST) — semua siswa yang statusnya dipilih
========================================================== */
$error = '';
$input = [];   // nilai yang dikirim (untuk ditampilkan lagi jika gagal)

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $postStatus = is_array($_POST['status'] ?? null) ? $_POST['status'] : [];
    $postKet    = is_array($_POST['ket'] ?? null)    ? $_POST['ket']    : [];
    $postJam    = is_array($_POST['jam'] ?? null)    ? $_POST['jam']    : [];

    foreach ($daftarSiswa as $sid => $s) {
        $input[$sid] = [
            'status' => strtolower((string) ($postStatus[$sid] ?? '')),
            'ket'    => trim((string) ($postKet[$sid] ?? '')),
            'jam'    => trim((string) ($postJam[$sid] ?? '')),
        ];
    }

    if (!hash_equals($_SESSION['csrf_absensi'], (string) ($_POST['csrf_token'] ?? ''))) {
        $error = 'Sesi formulir tidak valid. Silakan muat ulang halaman.';
    } else {
        $simpan = [];
        foreach ($input as $sid => $v) {
            if ($v['status'] === '') { continue; }

            if (!isset($pilihanStatus[$v['status']])) {
                $error = 'Status kehadiran tidak valid.'; break;
            }
            if (mb_strlen($v['ket']) > 255) {
                $error = 'Keterangan maksimal 255 karakter (' . $daftarSiswa[$sid]['nama_siswa'] . ').'; break;
            }
            if ($v['jam'] !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v['jam'])) {
                $error = 'Format jam tidak valid (' . $daftarSiswa[$sid]['nama_siswa'] . ').'; break;
            }
            $simpan[$sid] = $v;
        }

        if ($error === '' && count($simpan) === 0) {
            $error = 'Belum ada siswa yang dipilih statusnya.';
        }

        if ($error === '') {
            mysqli_begin_transaction($conn);
            try {
                foreach ($simpan as $sid => $v) {
                    $jam = $v['jam'] !== '' ? $v['jam'] . ':00' : null;

                    if (isset($sudah[$sid])) {
                        $sql = "UPDATE absensi SET status_kehadiran = ?, keterangan = ?"
                             . ($kolomJam !== '' ? ", `$kolomJam` = ?" : "")
                             . " WHERE id_absensi = ?";
                        $stU = mysqli_prepare($conn, $sql);
                        if ($kolomJam !== '') {
                            mysqli_stmt_bind_param($stU, "sssi", $v['status'], $v['ket'], $jam, $sudah[$sid]['id']);
                        } else {
                            mysqli_stmt_bind_param($stU, "ssi", $v['status'], $v['ket'], $sudah[$sid]['id']);
                        }
                    } else {
                        $sql = "INSERT INTO absensi (id_siswa, tanggal, status_kehadiran, keterangan"
                             . ($kolomJam !== '' ? ", `$kolomJam`" : "")
                             . ") VALUES (?, ?, ?, ?" . ($kolomJam !== '' ? ", ?" : "") . ")";
                        $stU = mysqli_prepare($conn, $sql);
                        if ($kolomJam !== '') {
                            mysqli_stmt_bind_param($stU, "issss", $sid, $tanggal, $v['status'], $v['ket'], $jam);
                        } else {
                            mysqli_stmt_bind_param($stU, "isss", $sid, $tanggal, $v['status'], $v['ket']);
                        }
                    }
                    mysqli_stmt_execute($stU);
                    mysqli_stmt_close($stU);
                }
                mysqli_commit($conn);
            } catch (Throwable $e) {
                mysqli_rollback($conn);

                $error = 'Gagal menyimpan absensi: ' . $e->getMessage();
            }

            if ($error === '') {
                $_SESSION['csrf_absensi'] = bin2hex(random_bytes(32));
                header('Location: index.php?tanggal=' . urlencode($tanggal));
                exit;
            }
        }
    }
}

/* nilai awal tiap siswa: hasil POST (jika gagal) atau data yang sudah tersimpan */
function nilai_siswa($sid, $input, $sudah)
{
    if (isset($input[$sid])) { return $input[$sid]; }
    if (isset($sudah[$sid])) {
        return ['status' => $sudah[$sid]['status'], 'ket' => $sudah[$sid]['ket'], 'jam' => $sudah[$sid]['jam']];
    }
    return ['status' => '', 'ket' => '', 'jam' => ''];
}

include '../../templates/header.php';
?>

<style>
.content{ background:#f5f6fa; min-height:100vh; padding:16px 22px 30px; }

.pa-judul{ display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; }
.pa-judul h2{ font-size:22px; font-weight:700; color:#1e2129; margin:0; }
.pa-judul p{ margin:2px 0 0; font-size:13px; color:#6b7280; }

.pa-bar{
    background:#fff;
    border:2px solid #000;
    border-radius:14px;
    padding:12px 16px;
    margin:14px 0;
    display:flex;
    flex-wrap:wrap;
    align-items:center;
    justify-content:space-between;
    gap:12px;
}

.pa-tgl{ display:flex; align-items:center; gap:10px; font-size:14px; font-weight:600; color:#374151; }
.pa-tgl input{ border:1.5px solid #d5d9e2; border-radius:10px; padding:7px 12px; font-size:14px; font-weight:600; }

.pa-aksi{ display:flex; flex-wrap:wrap; gap:10px; }

.btn-semua{
    border:1.5px solid #86d9b6;
    background:#ecfdf5;
    color:#047857;
    border-radius:10px;
    padding:8px 16px;
    font-size:13px;
    font-weight:700;
    cursor:pointer;
}
.btn-semua:hover{ background:#d1fae5; }

.btn-simpan{
    border:none;
    background:#059669;
    color:#fff;
    border-radius:10px;
    padding:9px 18px;
    font-size:14px;
    font-weight:700;
    cursor:pointer;
}
.btn-simpan:hover{ background:#047857; }
.btn-simpan:disabled{ opacity:.7; }

.btn-batal{
    display:inline-flex;
    align-items:center;
    border:1.5px solid #d5d9e2;
    background:#fff;
    color:#374151;
    border-radius:10px;
    padding:9px 18px;
    font-size:14px;
    font-weight:700;
    text-decoration:none;
}
.btn-batal:hover{ background:#f1f3f6; color:#1e2129; }

.pa-ringkas{ font-size:13px; color:#6b7280; margin:0 2px 10px; }

/* ---------- Baris siswa ---------- */
.pa-item{
    background:#fff;
    border:2px solid #000;
    border-radius:14px;
    padding:12px 16px;
    margin-bottom:10px;
    display:grid;
    grid-template-columns:minmax(200px,1.2fr) auto minmax(0,1.6fr);
    gap:14px;
    align-items:center;
}

.pa-siswa{ display:flex; align-items:center; gap:12px; min-width:0; }

.pa-avatar{
    width:42px;
    height:42px;
    border-radius:50%;
    background:#dbeafe;
    color:#2563eb;
    display:flex;
    align-items:center;
    justify-content:center;
    font-weight:700;
    flex-shrink:0;
}

.pa-nama{ font-weight:700; font-size:15px; color:#12151c; line-height:1.25; }
.pa-meta{ font-size:12px; color:#9ca3af; }

/* Tombol pilihan status (satu kelompok) */
.seg{
    display:inline-flex;
    background:#f4f6f9;
    border:1px solid #e5e8ee;
    border-radius:12px;
    padding:4px;
    gap:2px;
}

.seg label{ margin:0; cursor:pointer; }
.seg input{ position:absolute; opacity:0; pointer-events:none; }

.seg span{
    display:block;
    padding:7px 14px;
    border-radius:9px;
    font-size:13px;
    font-weight:600;
    color:#4b5563;
    transition:background .12s, color .12s;
}

.seg label:hover span{ background:#e8ebf1; }
.seg input:checked + span{ background:var(--w); color:#fff; box-shadow:0 1px 3px rgba(0,0,0,.2); }
.seg input:focus-visible + span{ outline:3px solid rgba(37,99,235,.35); }

.pa-isian{ display:flex; gap:8px; align-items:center; min-width:0; }

.pa-isian input[type=time]{
    width:118px;
    flex-shrink:0;
    border:1.5px solid #d5d9e2;
    border-radius:10px;
    padding:7px 10px;
    font-size:13px;
    font-weight:600;
}

.pa-isian input[type=text]{
    flex:1;
    min-width:0;
    border:1.5px solid #d5d9e2;
    border-radius:10px;
    padding:8px 12px;
    font-size:13px;
}

.pa-isian input:focus{ outline:none; border-color:#2563eb; }

.pa-bawah{
    display:flex;
    gap:10px;
    margin-top:16px;
}

@media(max-width:1100px){
    .pa-item{ grid-template-columns:1fr; }
}
</style>

<?php include '../../templates/navbar.php'; ?>

<div class="d-flex">

<?php include '../sidebar_guru.php'; ?>

<div class="content flex-grow-1">

    <div class="pa-judul">
        <div>
            <div class="small text-uppercase" style="color:#8a92a6;letter-spacing:.3px;">Kelola Absensi</div>
            <h2>Input Absensi Siswa</h2>
            <p>Pilih status kehadiran setiap siswa, tambahkan keterangan bila perlu, lalu simpan.</p>
        </div>
        <a href="index.php?tanggal=<?= urlencode($tanggal); ?>" class="btn-batal">Lihat Rekap Absensi</a>
    </div>

    <?php if ($error !== ''): ?>
        <div class="alert alert-danger mt-3 mb-0"><?= htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <form method="POST" action="tambah.php" id="formAbsensi">
        <input type="hidden" name="tanggal"
            value="<?= htmlspecialchars($tanggal, ENT_QUOTES, 'UTF-8'); ?>">

    <!-- CSRF TOKEN -->
    <input type="hidden" name="csrf_token"
        value="<?= htmlspecialchars($_SESSION['csrf_absensi'], ENT_QUOTES, 'UTF-8'); ?>">

    <!-- ID SISWA TERPILIH -->
    <?php if ($idSiswaTerpilih !== null): ?>
        <input type="hidden" name="id_siswa"
            value="<?= (int) $idSiswaTerpilih; ?>">
    <?php endif; ?>

        <!-- ===== Tanggal + tombol ===== -->
        <div class="pa-bar">

            <div class="pa-tgl">
                <label for="pilihTanggal" class="mb-0">Tanggal Presensi:</label>
                <input type="date" id="pilihTanggal" value="<?= htmlspecialchars($tanggal); ?>" max="<?= htmlspecialchars($hariIni); ?>">
            </div>

            <div class="pa-aksi">
                <button type="button" class="btn-semua" id="btnSemuaHadir">Tandai Semua Hadir</button>
                <button type="submit" class="btn-simpan btnSimpan">Simpan Presensi</button>
            </div>

        </div>

        <div class="pa-ringkas">
            <strong id="jmlTerisi">0</strong> dari <?= count($daftarSiswa); ?> siswa sudah dipilih statusnya
            <?php if (count($sudah) > 0): ?>
                &middot; <?= count($sudah); ?> siswa sudah tercatat pada tanggal ini (akan diperbarui jika disimpan)
            <?php endif; ?>
        </div>

        <!-- ===== Daftar siswa ===== -->
        <?php if (count($daftarSiswa) === 0): ?>

            <div class="pa-item" style="display:block;text-align:center;color:#8a92a6;">Belum ada data siswa.</div>

        <?php endif; ?>

        <?php foreach ($daftarSiswa as $sid => $s): ?>

            <?php
            $v = nilai_siswa($sid, $input, $sudah);
            $inisial = strtoupper(mb_substr((string) $s['nama_siswa'], 0, 1));
            $meta = [];
            if (!empty($s['kelompok'])) { $meta[] = $s['kelompok']; }
            $meta[] = 'NIS: ' . (($s['nis'] ?? '') !== '' ? $s['nis'] : '-');
            ?>

            <div class="pa-item">

                <div class="pa-siswa">
                    <div class="pa-avatar"><?= htmlspecialchars($inisial); ?></div>
                    <div style="min-width:0;">
                        <div class="pa-nama"><?= htmlspecialchars($s['nama_siswa']); ?></div>
                        <div class="pa-meta"><?= htmlspecialchars(implode(' • ', $meta)); ?></div>
                    </div>
                </div>

                <div class="seg" role="radiogroup" aria-label="Status <?= htmlspecialchars($s['nama_siswa']); ?>">
                    <?php foreach ($pilihanStatus as $nilai => $info): ?>
                        <label style="--w:<?= $info[1]; ?>;">
                            <input type="radio" class="rd-status" name="status[<?= (int) $sid; ?>]"
                                   value="<?= htmlspecialchars($nilai); ?>" <?= $v['status'] === $nilai ? 'checked' : ''; ?>>
                            <span><?= htmlspecialchars($info[0]); ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>

                <div class="pa-isian">
                    <?php if ($kolomJam !== ''): ?>
                        <input type="time" name="jam[<?= (int) $sid; ?>]" value="<?= htmlspecialchars($v['jam']); ?>" title="Jam kedatangan">
                    <?php endif; ?>
                    <input type="text" name="ket[<?= (int) $sid; ?>]" maxlength="255"
                           value="<?= htmlspecialchars($v['ket']); ?>" placeholder="Keterangan (opsional)">
                </div>

            </div>

        <?php endforeach; ?>

        <div class="pa-bawah">
            <button type="submit" class="btn-simpan btnSimpan">Simpan</button>
            <a href="index.php?tanggal=<?= urlencode($tanggal); ?>" class="btn-batal">Batal</a>
        </div>

    </form>

</div>
</div>

<script>
(function () {
    var form   = document.getElementById('formAbsensi');
    var tgl    = document.getElementById('pilihTanggal');
    var jumlah = document.getElementById('jmlTerisi');

    function hitung() {
        var n = 0;
        form.querySelectorAll('.pa-item').forEach(function (item) {
            if (item.querySelector('.rd-status:checked')) { n++; }
        });
        jumlah.textContent = n;
    }

    form.addEventListener('change', function (e) {
        if (e.target.classList.contains('rd-status')) { hitung(); }
    });

    /* Tandai semua hadir */
    document.getElementById('btnSemuaHadir').addEventListener('click', function () {
        form.querySelectorAll('.rd-status[value="hadir"]').forEach(function (r) { r.checked = true; });
        hitung();
    });

    /* Ganti tanggal -> muat ulang data tanggal itu */
    tgl.addEventListener('change', function () {
        if (tgl.value) {
            var url = 'tambah.php?tanggal=' + encodeURIComponent(tgl.value);

            <?php if ($idSiswaTerpilih !== null): ?>
                url += '&id_siswa=<?= (int) $idSiswaTerpilih; ?>';
            <?php endif; ?>

            window.location.href = url;
        }
    });

    /* Cegah klik ganda */
    form.addEventListener('submit', function () {
        document.querySelectorAll('.btnSimpan').forEach(function (b) { b.disabled = true; });
    });

    hitung();
})();
</script>

<?php include '../../templates/footer.php'; ?>