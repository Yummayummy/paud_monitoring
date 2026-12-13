<?php
/**
 * ========================================================================
 * PORTAL ORANG TUA - JURNAL HARIAN (FORM EDIT)
 * ========================================================================
 */

include '../../config/auth.php';
include '../../config/database.php';

date_default_timezone_set('Asia/Jakarta');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if (!isset($_SESSION['id_user'])) {
    echo "<script>
            alert('Anda harus login terlebih dahulu!');
            window.location='../../login.php';
          </script>";
    exit;
}

$id_user = $_SESSION['id_user'];

// Ambil id_ortu
$stmtOrtu = mysqli_prepare($conn, "SELECT id_ortu FROM orang_tua WHERE id_user = ?");
mysqli_stmt_bind_param($stmtOrtu, "i", $id_user);
mysqli_stmt_execute($stmtOrtu);
$ortu = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtOrtu));

if (!$ortu) {
    echo "<script>
            alert('Data orang tua tidak ditemukan!');
            window.location='../dashboard.php';
          </script>";
    exit;
}

$id_ortu = $ortu['id_ortu'];

// ------------------------------------------------------------------
// Ambil id_jurnal dari URL
// ------------------------------------------------------------------
$id_jurnal = isset($_GET['id_jurnal']) ? (int) $_GET['id_jurnal'] : 0;

if ($id_jurnal <= 0) {
    echo "<script>
            alert('Jurnal tidak ditemukan!');
            window.location='index.php';
          </script>";
    exit;
}

// ------------------------------------------------------------------
// PENTING: JOIN ke tabel siswa untuk memastikan jurnal ini benar-benar
// milik anak dari orang tua yang sedang login
// ------------------------------------------------------------------
$stmtJurnal = mysqli_prepare($conn, "
    SELECT j.*, s.nama_siswa
    FROM jurnal_harian j
    JOIN siswa s ON s.id_siswa = j.id_siswa
    WHERE j.id_jurnal = ? AND s.id_ortu = ?
");
mysqli_stmt_bind_param($stmtJurnal, "ii", $id_jurnal, $id_ortu);
mysqli_stmt_execute($stmtJurnal);
$jurnal = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtJurnal));

if (!$jurnal) {
    echo "<script>
            alert('Jurnal tidak ditemukan atau bukan milik Anda!');
            window.location='index.php';
          </script>";
    exit;
}

// Cek apakah fitur Ramadan sedang aktif
$stmtRamadan = mysqli_prepare($conn, "
    SELECT status_aktif
    FROM pengaturan_fitur
    WHERE nama_fitur = 'ramadan'
    LIMIT 1
");
mysqli_stmt_execute($stmtRamadan);
$pengaturanRamadan = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtRamadan));

$ramadanAktif = $pengaturanRamadan
    && (int) $pengaturanRamadan['status_aktif'] === 1;

// Status jurnal: jika sudah terkirim, tidak bisa dikembalikan ke draft
$sudahTerkirim = ($jurnal['status'] ?? 'draft') === 'terkirim';

$pesanError = $_GET['error'] ?? '';

// Pecah string ibadah tersimpan (mis. "Subuh, Isya") jadi array untuk pre-check checkbox
$ibadahTersimpan = array_map('trim', explode(',', $jurnal['ibadah'] ?? ''));

function ibadah_dicentang($nama, $ibadahTersimpan)
{
    return in_array($nama, $ibadahTersimpan, true);
}

function jam_value($jam)
{
    if (empty($jam) || $jam === '00:00:00') {
        return '';
    }
    return date('H:i', strtotime($jam));
}

// Menandai pilihan yang sudah tersimpan
function terpilih($nilaiTersimpan, $nilai, $atribut = 'selected')
{
    return ((string) $nilaiTersimpan === (string) $nilai) ? $atribut : '';
}

include '../../templates/header.php';
?>

<style>
.jf { --garis:#e3e6eb; --teks:#1f2937; --redup:#6b7280; --utama:#1e3a5f;
    background:#f6f7f9; min-height:100vh; padding:24px 28px 40px; min-width:0; color:var(--teks); font-size:14px; }
.jf *, .jf *::before, .jf *::after { box-sizing:border-box; }
.jf-wrap { max-width:900px; margin:0 auto; }

/* Judul halaman */
.jf-hero { display:flex; justify-content:space-between; align-items:flex-end; flex-wrap:wrap; gap:12px; margin-bottom:18px; }
.jf-hero small { display:block; margin-bottom:2px; font-size:12.5px; color:var(--redup); }
.jf-hero h2 { margin:0; font-size:21px; font-weight:600; color:var(--teks); }
.jf-hero p { margin:4px 0 0; color:var(--redup); }
.jf-back { padding:7px 14px; border:1px solid #cfd4dc; border-radius:6px; background:#fff; color:var(--teks); font-size:13px; font-weight:500; text-decoration:none; }
.jf-back:hover { background:#f3f4f6; color:var(--teks); }
.jf-badge { display:inline-block; margin-left:8px; padding:2px 8px; border-radius:4px; font-size:12px; font-weight:600; vertical-align:middle; }
.jf-badge.draft { background:#fef3c7; color:#92400e; }
.jf-badge.terkirim { background:#dcfce7; color:#166534; }

/* Pemberitahuan */
.jf-alert, .jf-danger { margin-bottom:16px; padding:12px 16px; border:1px solid #fecaca; border-radius:6px; background:#fef2f2; color:#991b1b; line-height:1.55; }
.jf-danger-icon { display:none; }
.jf-danger strong { display:block; }

/* Satu panel formulir, tiap bagian dipisah garis */
.jf-fieldset { border:0; margin:0; padding:0; min-width:0; }
.jf-grid { margin-bottom:16px; border:1px solid var(--garis); border-radius:8px; background:#fff; }
.jf-card { display:grid; grid-template-columns:220px minmax(0,1fr); column-gap:24px; align-content:start; padding:20px; border-bottom:1px solid var(--garis); }
.jf-card:last-child { border-bottom:none; }
.jf-card > * { grid-column:2; min-width:0; }
.jf-card > .jf-card-head { grid-column:1; grid-row:1 / span 8; }
.jf-card-head h3 { margin:0 0 4px; font-size:14px; font-weight:600; color:var(--teks); }
.jf-card-head p { margin:0; font-size:12.5px; line-height:1.5; color:var(--redup); }

/* Isian */
.jf-group { margin-bottom:14px; }
.jf-group:last-child { margin-bottom:0; }
.jf-group > label, .jf-label { display:block; margin-bottom:5px; font-size:13px; font-weight:500; }
.jf-group input[type="text"], .jf-group input[type="date"], .jf-group input[type="time"], .jf-group select, .jf-group textarea {
    width:100%; min-height:38px; padding:8px 11px; border:1px solid #cfd4dc; border-radius:6px; background:#fff; color:var(--teks); font:inherit; }
.jf-group textarea { min-height:88px; resize:vertical; line-height:1.5; }
.jf-group input:focus, .jf-group select:focus, .jf-group textarea:focus { outline:none; border-color:var(--utama); box-shadow:0 0 0 3px rgba(30,58,95,.15); }
.jf-row { display:grid; grid-template-columns:1fr 1fr; gap:14px; }
.jf-hint { margin-top:5px; font-size:12px; color:var(--redup); }

/* Pilihan centang dan radio */
.jf-choices { display:flex; flex-wrap:wrap; gap:8px; }
.jf-choices label { display:flex; align-items:center; gap:8px; margin:0; min-height:38px; padding:6px 14px; border:1px solid #cfd4dc; border-radius:6px; cursor:pointer; }
.jf-choices input { width:16px; height:16px; margin:0; accent-color:var(--utama); }
.jf-choices label:has(input:checked) { border-color:var(--utama); background:#eef2f7; font-weight:500; }
.jf-choices label:has(input:focus-visible) { outline:2px solid var(--utama); outline-offset:2px; }
.jf-split { display:grid; gap:14px; margin-bottom:14px; }

/* Isian terkunci */
.jf-fieldset:disabled input, .jf-fieldset:disabled select, .jf-fieldset:disabled textarea { background:#f3f4f6; color:var(--redup); cursor:not-allowed; }
.jf-fieldset:disabled .jf-choices label { cursor:not-allowed; opacity:.7; }

/* Tombol */
.jf-actions { position:sticky; bottom:12px; z-index:5; display:flex; flex-wrap:wrap; align-items:center; gap:8px; padding:12px 16px; border:1px solid var(--garis); border-radius:8px; background:#fff; box-shadow:0 4px 14px rgba(0,0,0,.06); }
.jf-actions .spacer { flex:1; }
.jf-actions .kirim { order:3; }
.jf-actions .draft { order:2; }
.jf-actions .spacer { order:1; }
.jf-actions .batal { order:0; }
.jf-btn { display:inline-block; padding:8px 18px; border:1px solid #cfd4dc; border-radius:6px; background:#fff; color:var(--teks); font:inherit; font-size:13px; font-weight:500; text-decoration:none; cursor:pointer; }
.jf-btn:hover { background:#f3f4f6; color:var(--teks); }
.jf-btn.kirim { background:var(--utama); border-color:var(--utama); color:#fff; }
.jf-btn.kirim:hover { background:#162c48; color:#fff; }
.jf-btn.batal { border-color:transparent; color:var(--redup); }

/* Pop up */
.jf-modal { position:fixed; inset:0; z-index:2000; display:flex; align-items:center; justify-content:center; padding:20px; background:rgba(17,24,39,.5); }
.jf-modal[hidden] { display:none; }
.jf-modal-box { --utama:#1e3a5f; --teks:#1f2937; width:100%; max-width:420px; padding:22px 24px; border-radius:8px; background:#fff; color:#1f2937; box-shadow:0 16px 40px rgba(0,0,0,.2); }
.jf-modal-box h3 { margin:0 0 10px; font-size:17px; font-weight:600; }
.jf-modal-box p { margin:0 0 12px; font-size:14px; line-height:1.55; color:#4b5563; }
.jf-modal-actions { display:flex; flex-wrap:wrap; justify-content:flex-end; gap:8px; margin-top:18px; }

@media (max-width:700px) {
    .jf { padding:16px 12px 32px; }
    .jf-card { display:block; padding:16px; }
    .jf-card-head { margin-bottom:12px; }
    .jf-row { grid-template-columns:1fr; }
    .jf-actions { position:static; flex-direction:column; align-items:stretch; }
    .jf-actions .spacer { display:none; }
    .jf-actions .kirim { order:0; }
    .jf-actions .draft { order:1; }
    .jf-actions .batal { order:2; }
    .jf-btn { text-align:center; }
}
</style>

<?php include '../../templates/navbar.php'; ?>

<div class="content jf">

<div class="jf-wrap">

    <!-- HEADER -->
    <div class="jf-hero">
        <div>
            <small>Jurnal Harian</small>
            <h2>
                Edit Jurnal — <?= htmlspecialchars($jurnal['nama_siswa']) ?>
                <?php if ($sudahTerkirim): ?>
                    <span class="jf-badge terkirim">Terkirim</span>
                <?php else: ?>
                    <span class="jf-badge draft">Draft</span>
                <?php endif; ?>
            </h2>
            <p><?= $sudahTerkirim ? 'Jurnal ini sudah dikirim ke guru dan hanya bisa dilihat.' : 'Perbarui isi jurnal. Pastikan data sudah benar sebelum dikirim.' ?></p>
        </div>

        <a href="index.php?id_siswa=<?= (int) $jurnal['id_siswa'] ?>" class="jf-back">&larr; Kembali ke Jurnal Harian</a>
    </div>

    <?php if ($pesanError === 'kosong'): ?>
        <div class="jf-alert">Tanggal wajib diisi.</div>
    <?php elseif ($pesanError === 'gagal'): ?>
        <div class="jf-alert">Gagal memperbarui jurnal. Silakan coba lagi.</div>
    <?php endif; ?>

    <?php if ($sudahTerkirim): ?>
        <div class="jf-danger" role="alert">
            <span class="jf-danger-icon">!</span>
            <div>
                <strong>Jurnal sudah dikirim dan tidak dapat diubah.</strong>
                Jurnal ini sudah diterima guru<?php if (!empty($jurnal['waktu_kirim'])): ?>
                pada <?= date('d M Y, H:i', strtotime($jurnal['waktu_kirim'])) ?> WIB<?php endif; ?>.
                Isi di bawah hanya bisa dilihat.
            </div>
        </div>
    <?php endif; ?>

    <form method="POST" action="proses_edit.php" id="formEdit">

        <input type="hidden" name="id_jurnal" value="<?= (int) $jurnal['id_jurnal'] ?>">

        <fieldset class="jf-fieldset" <?= $sudahTerkirim ? 'disabled' : '' ?>>

        <div class="jf-grid">

        <!-- TANGGAL -->
        <section class="jf-card">
            <div class="jf-card-head">
                <h3>Anak dan tanggal</h3>
                <p>Jurnal untuk <?= htmlspecialchars($jurnal['nama_siswa']) ?>.</p>
            </div>

            <div class="jf-group">
                <label for="tanggal">Tanggal</label>
                <input type="date" name="tanggal" id="tanggal"
                       value="<?= htmlspecialchars($jurnal['tanggal']) ?>"
                       max="<?= date('Y-m-d') ?>" required>
            </div>
        </section>

        <!-- KEGIATAN DAN TIDUR -->
        <section class="jf-card">
            <div class="jf-card-head">
                <h3>Kegiatan dan waktu tidur</h3>
                <p>Ceritakan kegiatan belajar dan pola tidur anak.</p>
            </div>

            <div class="jf-group">
                <label for="kegiatan_belajar">Kegiatan belajar di rumah</label>
                <textarea name="kegiatan_belajar" id="kegiatan_belajar"><?= htmlspecialchars($jurnal['kegiatan_belajar'] ?? '') ?></textarea>
            </div>

            <div class="jf-row">
                <div class="jf-group">
                    <label for="jam_tidur">Jam tidur malam</label>
                    <input type="time" name="jam_tidur" id="jam_tidur" value="<?= jam_value($jurnal['jam_tidur']) ?>">
                </div>
                <div class="jf-group">
                    <label for="jam_bangun">Jam bangun pagi</label>
                    <input type="time" name="jam_bangun" id="jam_bangun" value="<?= jam_value($jurnal['jam_bangun']) ?>">
                </div>
            </div>
        </section>

        <!-- IBADAH -->
        <section class="jf-card full">
            <div class="jf-card-head">
                <h3>Ibadah</h3>
                <p>Centang salat yang dikerjakan anak hari ini.</p>
            </div>

            <div class="jf-choices">
                <label><input type="checkbox" name="ibadah[]" value="Subuh" <?= ibadah_dicentang('Subuh', $ibadahTersimpan) ? 'checked' : '' ?>> Subuh</label>
                <label><input type="checkbox" name="ibadah[]" value="Dzuhur" <?= ibadah_dicentang('Dzuhur', $ibadahTersimpan) ? 'checked' : '' ?>> Dzuhur</label>
                <label><input type="checkbox" name="ibadah[]" value="Ashar" <?= ibadah_dicentang('Ashar', $ibadahTersimpan) ? 'checked' : '' ?>> Ashar</label>
                <label><input type="checkbox" name="ibadah[]" value="Maghrib" <?= ibadah_dicentang('Maghrib', $ibadahTersimpan) ? 'checked' : '' ?>> Maghrib</label>
                <label><input type="checkbox" name="ibadah[]" value="Isya" <?= ibadah_dicentang('Isya', $ibadahTersimpan) ? 'checked' : '' ?>> Isya</label>
            </div>
        </section>

        <?php if ($ramadanAktif): ?>

        <!-- AKTIVITAS RAMADAN -->
        <section class="jf-card ramadan full">
            <div class="jf-card-head">
                <h3>Aktivitas Ramadan</h3>
                <p>Bagian ini muncul selama fitur Ramadan aktif.</p>
            </div>

            <div class="jf-group">
                <label for="status_puasa">Status puasa anak</label>

                <select name="status_puasa" id="status_puasa">
                    <option value="">-- Pilih status puasa --</option>
                    <option value="berpuasa" <?= terpilih($jurnal['status_puasa'] ?? '', 'berpuasa') ?>>Berpuasa</option>
                    <option value="belajar_berpuasa" <?= terpilih($jurnal['status_puasa'] ?? '', 'belajar_berpuasa') ?>>Belajar Berpuasa</option>
                    <option value="tidak_berpuasa" <?= terpilih($jurnal['status_puasa'] ?? '', 'tidak_berpuasa') ?>>Tidak Berpuasa</option>
                </select>
            </div>

            <div class="jf-split">
                <div class="jf-group">
                    <span class="jf-label">Sahur</span>
                    <div class="jf-choices">
                        <label><input type="radio" name="sahur" value="ya" <?= terpilih($jurnal['sahur'] ?? '', 'ya', 'checked') ?>> Sahur</label>
                        <label><input type="radio" name="sahur" value="tidak" <?= terpilih($jurnal['sahur'] ?? '', 'tidak', 'checked') ?>> Tidak sahur</label>
                    </div>
                </div>

                <div class="jf-group">
                    <span class="jf-label">Salat tarawih</span>
                    <div class="jf-choices">
                        <label><input type="radio" name="tarawih" value="masjid" <?= terpilih($jurnal['tarawih'] ?? '', 'masjid', 'checked') ?>> Di masjid</label>
                        <label><input type="radio" name="tarawih" value="rumah" <?= terpilih($jurnal['tarawih'] ?? '', 'rumah', 'checked') ?>> Di rumah</label>
                        <label><input type="radio" name="tarawih" value="tidak" <?= terpilih($jurnal['tarawih'] ?? '', 'tidak', 'checked') ?>> Tidak tarawih</label>
                    </div>
                </div>
            </div>

            <div class="jf-group">
                <label for="baca_quran">Kegiatan membaca Al-Qur'an</label>

                <input type="text"
                    name="baca_quran"
                    id="baca_quran"
                    value="<?= htmlspecialchars($jurnal['baca_quran'] ?? '') ?>"
                    placeholder="Contoh: Membaca Iqra halaman 5 atau Al-Qur'an 2 halaman">

                <div class="jf-hint">Isi kegiatan membaca Al-Qur'an atau Iqra anak.</div>
            </div>

            <div class="jf-group">
                <label for="catatan_ramadan">Catatan kegiatan Ramadan</label>

                <textarea name="catatan_ramadan"
                        id="catatan_ramadan"
                        placeholder="Contoh: Anak mengikuti kegiatan berbuka bersama keluarga"><?= htmlspecialchars($jurnal['catatan_ramadan'] ?? '') ?></textarea>
            </div>
        </section>

        <?php endif; ?>

        <!-- CATATAN ORANG TUA -->
        <section class="jf-card full">
            <div class="jf-card-head">
                <h3>Catatan orang tua</h3>
                <p>Opsional. Tulis hal yang perlu diketahui guru.</p>
            </div>

            <div class="jf-group">
                <textarea name="catatan_ortu" id="catatan_ortu" aria-label="Catatan orang tua"><?= htmlspecialchars($jurnal['catatan_ortu'] ?? '') ?></textarea>
            </div>
        </section>

        </div>

        </fieldset>

        <!-- AKSI (hanya untuk draft; jurnal terkirim cukup memakai tombol kembali di banner) -->
        <?php if (!$sudahTerkirim): ?>
        <div class="jf-actions">
            <button type="submit" name="aksi" value="draft" class="jf-btn draft">Simpan sebagai draft</button>
            <button type="button" id="btnKirim" class="jf-btn kirim">Kirim jurnal</button>

            <span class="spacer"></span>

            <a href="index.php?id_siswa=<?= (int) $jurnal['id_siswa'] ?>" class="jf-btn batal">Batal</a>
        </div>
        <?php endif; ?>

    </form>

</div>

</div>

<?php if (!$sudahTerkirim): ?>

<!-- ==================== POP UP KONFIRMASI KIRIM ==================== -->

<div class="jf-modal" id="modalKirim" hidden>
    <div class="jf-modal-box" role="dialog" aria-modal="true" aria-labelledby="modalKirimJudul">

        <h3 id="modalKirimJudul">Kirim jurnal ke guru?</h3>

        <p>
            Periksa kembali seluruh isi jurnal (tanggal, kegiatan belajar,
            jam tidur dan bangun, ibadah, serta catatan) sebelum dikirim.
        </p>

        <p class="jf-modal-warn">
            <strong>Perhatian:</strong> Setelah dikirim, jurnal
            <strong>tidak dapat dikembalikan menjadi draft</strong>.
        </p>

        <div class="jf-modal-actions">
            <button type="button" class="jf-btn draft" id="btnModalBatal">Periksa lagi</button>
            <button type="button" class="jf-btn kirim" id="btnModalKirim">Ya, kirim sekarang</button>
        </div>

    </div>
</div>

<script>
(function () {
    var form      = document.getElementById('formEdit');
    var btnKirim  = document.getElementById('btnKirim');
    var modal     = document.getElementById('modalKirim');
    var btnBatal  = document.getElementById('btnModalBatal');
    var btnYa     = document.getElementById('btnModalKirim');

    function tutup() { modal.hidden = true; }

    btnKirim.addEventListener('click', function () {
        // Pastikan isian wajib (tanggal) sudah valid sebelum menampilkan pop up
        if (!form.reportValidity()) { return; }
        modal.hidden = false;
        btnBatal.focus();
    });

    btnBatal.addEventListener('click', tutup);

    modal.addEventListener('click', function (e) {
        if (e.target === modal) { tutup(); }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !modal.hidden) { tutup(); }
    });

    btnYa.addEventListener('click', function () {
        // form.submit() tidak membawa nilai tombol, jadi aksi dikirim lewat hidden input
        var aksi = document.createElement('input');
        aksi.type  = 'hidden';
        aksi.name  = 'aksi';
        aksi.value = 'kirim';
        form.appendChild(aksi);

        btnYa.disabled = true;
        form.submit();
    });
})();
</script>

<?php endif; ?>

<?php include '../../templates/footer.php'; ?>