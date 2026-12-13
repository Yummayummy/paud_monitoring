<?php

include '../../config/auth.php';
include '../../config/database.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// Pastikan orang tua sudah login

if (!isset($_SESSION['id_user'])) {
    echo "<script>
            alert('Anda harus login terlebih dahulu!');
            window.location='../../login.php';
          </script>";
    exit;
}

$id_user = $_SESSION['id_user'];

// Ambil data orang tua berdasarkan id_user yang login
$stmtOrtu = mysqli_prepare($conn, "SELECT * FROM orang_tua WHERE id_user = ?");
mysqli_stmt_bind_param($stmtOrtu, "i", $id_user);
mysqli_stmt_execute($stmtOrtu);
$resultOrtu = mysqli_stmt_get_result($stmtOrtu);
$ortu = mysqli_fetch_assoc($resultOrtu);

if (!$ortu) {
    echo "<script>
            alert('Data orang tua tidak ditemukan!');
            window.location='../dashboard.php';
          </script>";
    exit;
}

$id_ortu = $ortu['id_ortu'];


// Ambil semua anak milik orang tua ini
$stmtAnak = mysqli_prepare($conn, "SELECT id_siswa, nama_siswa FROM siswa WHERE id_ortu = ? ORDER BY nama_siswa");
mysqli_stmt_bind_param($stmtAnak, "i", $id_ortu);
mysqli_stmt_execute($stmtAnak);
$resultAnak = mysqli_stmt_get_result($stmtAnak);

$daftarAnak = [];
while ($row = mysqli_fetch_assoc($resultAnak)) {
    $daftarAnak[] = $row;
}

if (count($daftarAnak) === 0) {
    echo "<script>
            alert('Belum ada data anak yang terhubung dengan akun Anda!');
            window.location='../dashboard.php';
          </script>";
    exit;
}

// ------------------------------------------------------------------
// 4. Tentukan anak yang dipilih (default: anak pertama)
// ------------------------------------------------------------------
$id_siswa_dipilih = $daftarAnak[0]['id_siswa'];

if (isset($_GET['id_siswa'])) {
    $idCek = (int) $_GET['id_siswa'];
    foreach ($daftarAnak as $anak) {
        if ((int) $anak['id_siswa'] === $idCek) {
            $id_siswa_dipilih = $idCek;
            break;
        }
    }
}

$nama_anak_dipilih = '';
foreach ($daftarAnak as $anak) {
    if ((int) $anak['id_siswa'] === (int) $id_siswa_dipilih) {
        $nama_anak_dipilih = $anak['nama_siswa'];
        break;
    }
}

// ------------------------------------------------------------------
// 5. Tentukan bulan & tahun yang dipilih (default: bulan berjalan)
// ------------------------------------------------------------------
$bulanInput = isset($_GET['bulan']) && $_GET['bulan'] !== '' ? $_GET['bulan'] : date('Y-m');

if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $bulanInput)) {
    $bulanInput = date('Y-m');
}

list($tahunDipilih, $bulanDipilih) = explode('-', $bulanInput);

$tanggalAwal  = $bulanInput . '-01';
$tanggalAkhir = date('Y-m-t', strtotime($tanggalAwal));

$daftarNamaBulan = [
    '01' => 'Januari', '02' => 'Februari', '03' => 'Maret', '04' => 'April',
    '05' => 'Mei', '06' => 'Juni', '07' => 'Juli', '08' => 'Agustus',
    '09' => 'September', '10' => 'Oktober', '11' => 'November', '12' => 'Desember',
];
$labelBulan = $daftarNamaBulan[$bulanDipilih] . ' ' . $tahunDipilih;

// ------------------------------------------------------------------
// 6. Filter status dari kotak Draft / Terkirim (opsional)
// ------------------------------------------------------------------
$statusFilter = $_GET['status'] ?? '';
if (!in_array($statusFilter, ['draft', 'terkirim'], true)) {
    $statusFilter = '';
}

// Hitung jumlah per status untuk bulan ini (tidak terpengaruh filter)
$stmtHitung = mysqli_prepare($conn, "
    SELECT
        SUM(status = 'terkirim') AS total_terkirim,
        SUM(status IS NULL OR status <> 'terkirim') AS total_draft
    FROM jurnal_harian
    WHERE id_siswa = ?
      AND tanggal BETWEEN ? AND ?
");
mysqli_stmt_bind_param($stmtHitung, "iss", $id_siswa_dipilih, $tanggalAwal, $tanggalAkhir);
mysqli_stmt_execute($stmtHitung);
$hitung = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtHitung));

$totalTerkirim = (int) ($hitung['total_terkirim'] ?? 0);
$totalDraft    = (int) ($hitung['total_draft'] ?? 0);
$totalBulan    = $totalTerkirim + $totalDraft;

// ------------------------------------------------------------------
// 7. Ambil daftar jurnal (difilter status jika dipilih)
// ------------------------------------------------------------------
$kondisiStatus = '';
if ($statusFilter === 'terkirim') {
    $kondisiStatus = " AND status = 'terkirim'";
} elseif ($statusFilter === 'draft') {
    $kondisiStatus = " AND (status IS NULL OR status <> 'terkirim')";
}

$stmtJurnal = mysqli_prepare($conn, "
    SELECT id_jurnal, tanggal, kegiatan_belajar, jam_tidur, jam_bangun, ibadah, catatan_ortu, status
    FROM jurnal_harian
    WHERE id_siswa = ?
      AND tanggal BETWEEN ? AND ?
      $kondisiStatus
    ORDER BY tanggal DESC
");
mysqli_stmt_bind_param($stmtJurnal, "iss", $id_siswa_dipilih, $tanggalAwal, $tanggalAkhir);
mysqli_stmt_execute($stmtJurnal);
$resultJurnal = mysqli_stmt_get_result($stmtJurnal);

$totalEntri = mysqli_num_rows($resultJurnal);

function format_jam($jam)
{
    if (empty($jam) || $jam === '00:00:00') {
        return '-';
    }
    return date('H:i', strtotime($jam));
}

// Helper untuk membuat link kotak status
function url_status($id_siswa, $bulan, $status)
{
    $q = ['id_siswa' => $id_siswa, 'bulan' => $bulan];
    if ($status !== '') {
        $q['status'] = $status;
    }
    return '?' . http_build_query($q) . '#daftar-jurnal';
}

include '../../templates/header.php';

$namaHari   = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

function tanggal_id($tanggal)
{
    $bulan = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $t = strtotime($tanggal);

    return date('j', $t) . ' ' . $bulan[(int) date('n', $t)] . ' ' . date('Y', $t);
}

$tab = [
    ''         => ['Semua',    $totalBulan],
    'draft'    => ['Draft',    $totalDraft],
    'terkirim' => ['Terkirim', $totalTerkirim],
];
?>

<style>

.content{ background:#f6f7f9; min-height:100vh; padding:24px 28px 40px; min-width:0; }

.modal-box{ --utama:#1e3a5f; --teks:#1f2937; }
.jr-wrap{ --garis:#e3e6eb; --teks:#1f2937; --redup:#6b7280; --utama:#1e3a5f; max-width:1180px; margin:0 auto; color:var(--teks); font-size:14px; }

.jr-judul{ display:flex; justify-content:space-between; align-items:flex-end; flex-wrap:wrap; gap:12px; margin-bottom:18px; }
.jr-judul h2{ margin:0 0 4px; font-size:21px; font-weight:600; color:var(--teks); }
.jr-judul p{ margin:0; color:var(--redup); }

.jr-btn{ display:inline-block; padding:7px 14px; border:1px solid #cfd4dc; border-radius:6px; background:#fff; color:var(--teks); font-size:13px; font-weight:500; line-height:1.4; text-decoration:none; white-space:nowrap; cursor:pointer; }
.jr-btn:hover{ background:#f3f4f6; color:var(--teks); }
.jr-btn.utama{ background:var(--utama); border-color:var(--utama); color:#fff; }
.jr-btn.utama:hover{ background:#162c48; color:#fff; }
.jr-btn.bahaya{ color:#b91c1c; }
.jr-btn.bahaya:hover{ background:#fef2f2; color:#b91c1c; }
.jr-btn.kecil{ padding:4px 10px; font-size:12.5px; }

.jr-panel{ background:#fff; border:1px solid var(--garis); border-radius:8px; margin-bottom:16px; }

.jr-filter{ display:flex; flex-wrap:wrap; gap:12px; align-items:flex-end; padding:14px 18px; }
.jr-filter label{ display:block; margin-bottom:4px; font-size:12px; color:var(--redup); }
.jr-filter select, .jr-filter input{ height:36px; min-width:200px; padding:0 10px; border:1px solid #cfd4dc; border-radius:6px; background:#fff; color:var(--teks); }

/* Tab status */
.jr-tab{ display:flex; gap:4px; padding:0 18px; border-bottom:1px solid var(--garis); scroll-margin-top:20px; }
.jr-tab a{ padding:12px 12px 10px; border-bottom:2px solid transparent; color:var(--redup); text-decoration:none; font-weight:500; }
.jr-tab a:hover{ color:var(--teks); }
.jr-tab a.aktif{ color:var(--utama); border-bottom-color:var(--utama); }
.jr-tab span{ display:inline-block; min-width:22px; margin-left:6px; padding:0 6px; border-radius:10px; background:#eef0f3; color:#4b5563; font-size:12px; text-align:center; }

.jr-tabel{ width:100%; border-collapse:collapse; }
.jr-tabel th{ padding:9px 14px; background:#fafbfc; border-bottom:1px solid var(--garis); font-size:12px; font-weight:600; color:#4b5563; text-align:left; white-space:nowrap; }
.jr-tabel td{ padding:12px 14px; border-bottom:1px solid #eef0f3; vertical-align:top; line-height:1.5; }
.jr-tabel tbody tr:last-child td{ border-bottom:none; }
.jr-nowrap{ white-space:nowrap; }
.jr-redup{ color:var(--redup); font-size:12.5px; }

.jr-status{ display:inline-block; padding:2px 8px; border-radius:4px; font-size:12px; font-weight:600; }
.jr-status.draft{ background:#fef3c7; color:#92400e; }
.jr-status.terkirim{ background:#dcfce7; color:#166534; }

.jr-aksi{ display:flex; gap:6px; flex-wrap:nowrap; }

.jr-kosong{ padding:40px 20px; text-align:center; color:var(--redup); }

/* Tampilan HP: tiap jurnal menjadi satu blok */
@media(max-width:760px){
    .content{ padding:16px 14px 32px; }
    .jr-filter > div, .jr-filter select, .jr-filter input, .jr-filter button{ width:100%; min-width:0; }
    .jr-tabel thead{ display:none; }
    .jr-tabel, .jr-tabel tbody, .jr-tabel tr, .jr-tabel td{ display:block; width:100%; }
    .jr-tabel tr{ padding:10px 0; border-bottom:1px solid var(--garis); }
    .jr-tabel tr:last-child{ border-bottom:none; }
    .jr-tabel td{ display:flex; gap:12px; padding:4px 16px; border:none; }
    .jr-tabel td::before{ content:attr(data-label); flex:0 0 96px; color:var(--redup); font-size:12.5px; }
    .jr-tabel td > div{ min-width:0; overflow-wrap:anywhere; }
}

/* Pop up konfirmasi */
.modal-overlay{ position:fixed; inset:0; z-index:2000; display:flex; align-items:center; justify-content:center; padding:20px; background:rgba(17,24,39,.5); }
.modal-overlay[hidden]{ display:none; }
.modal-box{ width:100%; max-width:420px; padding:22px 24px; border-radius:8px; background:#fff; box-shadow:0 16px 40px rgba(0,0,0,.2); }
.modal-box h3{ margin:0 0 10px; font-size:17px; font-weight:600; color:#1f2937; }
.modal-box p{ margin:0 0 12px; font-size:14px; line-height:1.55; color:#4b5563; }
.modal-actions{ display:flex; justify-content:flex-end; gap:8px; margin-top:18px; }

</style>

<?php include '../../templates/navbar.php'; ?>

<div class="d-flex">

<?php include '../sidebar_orang_tua.php'; ?>

<div class="content flex-grow-1">
<div class="jr-wrap">

    <div class="jr-judul">
        <div>
            <h2>Jurnal Harian</h2>
            <p><?= htmlspecialchars($nama_anak_dipilih); ?> &middot; <?= htmlspecialchars($labelBulan); ?></p>
        </div>
        <a href="tambah.php?id_siswa=<?= (int) $id_siswa_dipilih ?>" class="jr-btn utama">+ Tambah Jurnal</a>
    </div>

    <form method="GET" class="jr-panel jr-filter">

        <?php if (count($daftarAnak) > 1): ?>
            <div>
                <label for="id_siswa">Nama anak</label>
                <select name="id_siswa" id="id_siswa">
                    <?php foreach ($daftarAnak as $anak): ?>
                        <option value="<?= (int) $anak['id_siswa'] ?>" <?= ((int) $anak['id_siswa'] === (int) $id_siswa_dipilih) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($anak['nama_siswa']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php else: ?>
            <input type="hidden" name="id_siswa" value="<?= (int) $id_siswa_dipilih ?>">
        <?php endif; ?>

        <div>
            <label for="bulan">Bulan</label>
            <input type="month" name="bulan" id="bulan" value="<?= htmlspecialchars($bulanInput) ?>">
        </div>

        <?php if ($statusFilter !== ''): ?>
            <input type="hidden" name="status" value="<?= htmlspecialchars($statusFilter) ?>">
        <?php endif; ?>

        <button type="submit" class="jr-btn utama" style="height:36px;">Tampilkan</button>
    </form>

    <div class="jr-panel" id="daftar-jurnal">

        <div class="jr-tab">
            <?php foreach ($tab as $kode => [$label, $jumlah]): ?>
                <a href="<?= htmlspecialchars(url_status($id_siswa_dipilih, $bulanInput, $kode)) ?>"
                   class="<?= $statusFilter === $kode ? 'aktif' : '' ?>">
                    <?= $label ?><span><?= (int) $jumlah ?></span>
                </a>
            <?php endforeach; ?>
        </div>

        <?php if ($totalEntri === 0): ?>

            <div class="jr-kosong">
                <?php if ($statusFilter !== ''): ?>
                    Tidak ada jurnal berstatus <?= $statusFilter === 'draft' ? 'Draft' : 'Terkirim' ?> pada bulan ini.
                <?php else: ?>
                    Belum ada jurnal pada bulan ini. Pilih &ldquo;Tambah Jurnal&rdquo; untuk mencatat kegiatan anak di rumah.
                <?php endif; ?>
            </div>

        <?php else: ?>

            <table class="jr-tabel">
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Kegiatan Belajar</th>
                        <th>Tidur &ndash; Bangun</th>
                        <th>Ibadah</th>
                        <th>Catatan Orang Tua</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                <?php while ($row = mysqli_fetch_assoc($resultJurnal)): ?>
                    <?php $terkirim = ($row['status'] ?? 'draft') === 'terkirim'; ?>
                    <tr>
                        <td class="jr-nowrap" data-label="Tanggal">
                            <div>
                                <strong><?= tanggal_id($row['tanggal']) ?></strong><br>
                                <span class="jr-redup"><?= $namaHari[(int) date('w', strtotime($row['tanggal']))] ?></span>
                            </div>
                        </td>
                        <td data-label="Kegiatan">
                            <div><?= $row['kegiatan_belajar'] ? nl2br(htmlspecialchars($row['kegiatan_belajar'])) : '-' ?></div>
                        </td>
                        <td class="jr-nowrap" data-label="Tidur">
                            <div><?= format_jam($row['jam_tidur']) ?> &ndash; <?= format_jam($row['jam_bangun']) ?></div>
                        </td>
                        <td data-label="Ibadah">
                            <div><?= !empty($row['ibadah']) ? htmlspecialchars($row['ibadah']) : '-' ?></div>
                        </td>
                        <td data-label="Catatan">
                            <div><?= $row['catatan_ortu'] ? nl2br(htmlspecialchars($row['catatan_ortu'])) : '-' ?></div>
                        </td>
                        <td data-label="Status">
                            <div><span class="jr-status <?= $terkirim ? 'terkirim' : 'draft' ?>"><?= $terkirim ? 'Terkirim' : 'Draft' ?></span></div>
                        </td>
                        <td data-label="Aksi">
                            <div class="jr-aksi">
                                <?php if (!$terkirim): ?>
                                    <a href="proses_kirim.php?id_jurnal=<?= (int) $row['id_jurnal'] ?>"
                                       class="jr-btn kecil utama btn-kirim"
                                       data-tanggal="<?= tanggal_id($row['tanggal']) ?>">Kirim</a>
                                <?php endif; ?>
                                <a href="edit.php?id_jurnal=<?= (int) $row['id_jurnal'] ?>" class="jr-btn kecil">Edit</a>
                                <a href="proses_hapus.php?id_jurnal=<?= (int) $row['id_jurnal'] ?>"
                                   class="jr-btn kecil bahaya"
                                   onclick="return confirm('Yakin ingin menghapus jurnal tanggal <?= tanggal_id($row['tanggal']) ?>?');">Hapus</a>
                            </div>
                        </td>
                    </tr>
                <?php endwhile; ?>
                </tbody>
            </table>

        <?php endif; ?>

    </div>

</div>
</div>
</div>

<div class="modal-overlay" id="modalKirim" hidden>
    <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="modalKirimJudul">
        <h3 id="modalKirimJudul">Kirim jurnal ke guru?</h3>
        <p>Anda akan mengirim jurnal tanggal <strong id="modalKirimTanggal"></strong>. Mohon periksa kembali isinya.</p>
        <p>Setelah dikirim, jurnal <strong>tidak dapat dikembalikan menjadi draft</strong>.</p>
        <div class="modal-actions">
            <button type="button" class="jr-btn" id="btnModalBatal">Periksa lagi</button>
            <button type="button" class="jr-btn utama" id="btnModalKirim">Ya, kirim</button>
        </div>
    </div>
</div>

<script>
(function () {
    var modal      = document.getElementById('modalKirim');
    var tglEl      = document.getElementById('modalKirimTanggal');
    var btnBatal   = document.getElementById('btnModalBatal');
    var btnKirim   = document.getElementById('btnModalKirim');
    var urlTujuan  = '';

    function tutup() {
        modal.hidden = true;
        urlTujuan = '';
    }

    document.querySelectorAll('a.btn-kirim[data-tanggal]').forEach(function (link) {
        link.addEventListener('click', function (e) {
            e.preventDefault();
            urlTujuan = link.getAttribute('href');
            tglEl.textContent = link.getAttribute('data-tanggal');
            modal.hidden = false;
            btnBatal.focus();
        });
    });

    btnBatal.addEventListener('click', tutup);

    modal.addEventListener('click', function (e) {
        if (e.target === modal) { tutup(); }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !modal.hidden) { tutup(); }
    });

    btnKirim.addEventListener('click', function () {
        if (urlTujuan) {
            btnKirim.disabled = true;
            window.location.href = urlTujuan;
        }
    });
})();
</script>

<?php include '../../templates/footer.php'; ?>