<?php

include '../../config/auth.php';
include '../../config/database.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if (!isset($_SESSION['id_user'])) {
    echo "<script>
            alert('Anda harus login terlebih dahulu!');
            window.location='../../login.php';
          </script>";
    exit;
}

$id_user = $_SESSION['id_user'];

// Ambil data orang tua
$stmtOrtu = mysqli_prepare($conn, "SELECT * FROM orang_tua WHERE id_user = ?");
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

// Cek apakah fitur Ramadan sedang aktif
$stmtRamadan = mysqli_prepare($conn, "
    SELECT status_aktif
    FROM pengaturan_fitur
    WHERE nama_fitur = 'ramadan'
    LIMIT 1
");

mysqli_stmt_execute($stmtRamadan);

$pengaturanRamadan = mysqli_fetch_assoc(
    mysqli_stmt_get_result($stmtRamadan)
);

$ramadanAktif = $pengaturanRamadan
    && (int) $pengaturanRamadan['status_aktif'] === 1;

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

// Tentukan anak yang dipilih (wajib milik orang tua ini)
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

$pesanError = $_GET['error'] ?? '';

include '../../templates/header.php';
?>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>
.jf {
    --ink: #0f2342;
    --muted: #5b6b85;
    --line: #dbe4f1;
    --bg: #f2f6fc;
    --surface: #ffffff;
    --primary: #2563eb;
    --primary-dark: #1e40af;
    --primary-soft: #e3ecff;
    --gold: #b45309;
    --gold-soft: #fef3c7;
    --gold-line: #f3d98b;

    background: var(--bg);
    min-height: 100vh;
    padding: 28px 40px 56px;
    min-width: 0;
    overflow-x: hidden;
    color: var(--ink);
    font-family: 'Plus Jakarta Sans', system-ui, -apple-system, 'Segoe UI', sans-serif;
}

.jf *, .jf *::before, .jf *::after { box-sizing: border-box; }

.jf-wrap { width: 100%; max-width: none; margin: 0; }

/* Grid dua kolom di layar lebar */
.jf-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 16px;
    align-items: start;
}
.jf-grid > .jf-card { margin-bottom: 0; }
.jf-grid > .full { grid-column: 1 / -1; }
@media (max-width: 900px) {
    .jf-grid { grid-template-columns: 1fr; }
}


/* ---------- HERO ---------- */
.jf-hero {
    background: linear-gradient(120deg, var(--primary-dark), var(--primary));
    color: #fff;
    border-radius: 20px;
    padding: 26px 30px;
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 16px;
    flex-wrap: wrap;
    margin-bottom: 20px;
}

.jf-hero small { display: block; font-size: 13px; opacity: .8; margin-bottom: 6px; }
.jf-hero h2 { margin: 0; font-size: 26px; font-weight: 800; letter-spacing: -0.01em; }
.jf-hero p { margin: 6px 0 0; font-size: 14px; opacity: .85; }

.jf-back {
    background: rgba(255,255,255,.16);
    border: 1px solid rgba(255,255,255,.3);
    color: #fff;
    text-decoration: none;
    font-size: 14px;
    font-weight: 600;
    padding: 9px 16px;
    border-radius: 10px;
    white-space: nowrap;
}
.jf-back:hover { background: rgba(255,255,255,.26); color: #fff; }

.jf-alert {
    background: #fef2f2;
    border: 1px solid #fecaca;
    color: #b91c1c;
    padding: 12px 16px;
    border-radius: 12px;
    font-size: 14px;
    font-weight: 500;
    margin-bottom: 16px;
}

/* ---------- KARTU SEKSI ---------- */
.jf-card {
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: 18px;
    padding: 22px 26px;
    margin-bottom: 16px;
}

.jf-card-head { margin-bottom: 18px; }
.jf-card-head h3 { margin: 0 0 3px; font-size: 17px; font-weight: 800; }
.jf-card-head p { margin: 0; font-size: 13px; color: var(--muted); }

.jf-card.ramadan {
    background: #fffdf5;
    border-color: var(--gold-line);
}
.jf-card.ramadan .jf-card-head h3 { color: var(--gold); }

/* ---------- FIELD ---------- */
.jf-group { margin-bottom: 18px; }
.jf-group:last-child { margin-bottom: 0; }

.jf-group > label,
.jf-label {
    display: block;
    font-size: 14px;
    font-weight: 600;
    margin-bottom: 8px;
}

.jf-group input[type="text"],
.jf-group input[type="date"],
.jf-group input[type="time"],
.jf-group select,
.jf-group textarea {
    width: 100%;
    padding: 11px 14px;
    border: 1px solid #c7d3e6;
    border-radius: 12px;
    font: inherit;
    font-size: 14px;
    color: var(--ink);
    background: #fbfcff;
    transition: border-color .15s, box-shadow .15s;
}

.jf-group input:disabled { background: #eef2f9; color: var(--muted); }

.jf-group input:focus,
.jf-group select:focus,
.jf-group textarea:focus {
    outline: none;
    border-color: var(--primary);
    box-shadow: 0 0 0 4px rgba(37,99,235,.15);
    background: #fff;
}

.jf-group textarea { resize: vertical; min-height: 92px; line-height: 1.5; }

.jf-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 16px;
}

.jf-hint { font-size: 12px; color: var(--muted); margin-top: 6px; line-height: 1.5; }

/* ---------- PILIHAN (ibadah, sahur, tarawih) ---------- */
.jf-choices {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
    gap: 10px;
}

.jf-choices label {
    position: relative;
    display: flex;
    align-items: center;
    gap: 10px;
    min-height: 46px;
    padding: 10px 14px;
    background: #f9fbff;
    border: 1.5px solid var(--line);
    border-radius: 12px;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    margin: 0;
    transition: border-color .15s, background .15s;
}

.jf-choices label:hover { border-color: #9db8ee; }

.jf-choices input {
    width: 18px;
    height: 18px;
    margin: 0;
    flex: 0 0 18px;
    accent-color: var(--primary);
}

.jf-choices label:has(input:checked) {
    background: var(--primary-soft);
    border-color: var(--primary);
    color: var(--primary-dark);
}

.jf-choices label:has(input:focus-visible) {
    outline: 3px solid rgba(37,99,235,.35);
    outline-offset: 2px;
}

.jf-card.ramadan .jf-choices label:has(input:checked) {
    background: var(--gold-soft);
    border-color: var(--gold);
    color: var(--gold);
}
.jf-card.ramadan .jf-choices input { accent-color: var(--gold); }

.jf-card.ramadan .jf-split {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px 24px;
}
@media (max-width: 900px) {
    .jf-card.ramadan .jf-split { grid-template-columns: 1fr; }
}

/* ---------- TOMBOL AKSI ---------- */
.jf-actions {
    position: sticky;
    bottom: 12px;
    z-index: 5;
    background: rgba(255,255,255,.94);
    backdrop-filter: blur(6px);
    border: 1px solid var(--line);
    border-radius: 16px;
    padding: 14px 18px;
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    align-items: center;
    box-shadow: 0 8px 24px rgba(15,35,66,.08);
}

.jf-actions .spacer { flex: 1; }

.jf-btn {
    font: inherit;
    font-size: 14px;
    font-weight: 700;
    padding: 11px 22px;
    border-radius: 12px;
    cursor: pointer;
    text-decoration: none;
    display: inline-block;
    border: 1.5px solid transparent;
    transition: background .15s, border-color .15s;
}

.jf-btn:focus-visible { outline: 3px solid rgba(37,99,235,.35); outline-offset: 2px; }

.jf-btn.kirim { background: var(--primary); color: #fff; }
.jf-btn.kirim:hover { background: var(--primary-dark); }

.jf-btn.draft { background: #fff; color: var(--primary-dark); border-color: #b9ccf3; }
.jf-btn.draft:hover { background: var(--primary-soft); }

.jf-btn.batal { background: transparent; color: var(--muted); }
.jf-btn.batal:hover { color: var(--ink); background: #eef2f9; }

/* ---------- RESPONSIVE ---------- */
@media (max-width: 640px) {
    .jf { padding: 16px 12px 48px; }
    .jf-hero { padding: 22px 20px; }
    .jf-hero h2 { font-size: 21px; }
    .jf-card { padding: 18px 16px; }
    .jf-row { grid-template-columns: 1fr; }
    .jf-actions .spacer { display: none; }
    .jf-btn { flex: 1 1 100%; text-align: center; }
}
</style>

<?php include '../../templates/navbar.php'; ?>

<div class="content jf">

<div class="jf-wrap">

    <!-- HEADER -->
    <div class="jf-hero">
        <div>
            <small>Jurnal Harian</small>
            <h2>Tambah Jurnal Hari Ini</h2>
            <p>Isi kegiatan anak di rumah. Anda bisa menyimpannya sebagai draft dulu.</p>
        </div>

        <a href="index.php" class="jf-back">&larr; Kembali ke Jurnal Harian</a>
    </div>

    <?php if ($pesanError === 'kosong'): ?>
        <div class="jf-alert">Tanggal wajib diisi.</div>
    <?php elseif ($pesanError === 'anak_invalid'): ?>
        <div class="jf-alert">Data anak tidak valid.</div>
    <?php elseif ($pesanError === 'gagal'): ?>
        <div class="jf-alert">Gagal menyimpan jurnal. Silakan coba lagi.</div>
    <?php endif; ?>

    <form method="POST" action="proses_tambah.php" id="formJurnal">

    <div class="jf-grid">

        <!-- ANAK DAN TANGGAL -->
        <section class="jf-card">
            <div class="jf-card-head">
                <h3>Anak dan tanggal</h3>
                <p>Pilih anak dan tanggal jurnal.</p>
            </div>

            <?php if (count($daftarAnak) > 1): ?>
                <div class="jf-group">
                    <label for="id_siswa">Nama anak</label>
                    <select name="id_siswa" id="id_siswa" required>
                        <?php foreach ($daftarAnak as $anak): ?>
                            <option value="<?= (int) $anak['id_siswa'] ?>"
                                <?= ((int) $anak['id_siswa'] === (int) $id_siswa_dipilih) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($anak['nama_siswa']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php else: ?>
                <input type="hidden" name="id_siswa" value="<?= (int) $id_siswa_dipilih ?>">
                <div class="jf-group">
                    <label>Nama anak</label>
                    <input type="text" value="<?= htmlspecialchars($daftarAnak[0]['nama_siswa']) ?>" disabled>
                </div>
            <?php endif; ?>

            <div class="jf-group">
                <label for="tanggal">Tanggal</label>
                <input type="date" name="tanggal" id="tanggal" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required>
                <div class="jf-hint">Jika jurnal untuk tanggal ini sudah pernah diisi, Anda akan diarahkan ke halaman edit.</div>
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
                <textarea name="kegiatan_belajar" id="kegiatan_belajar" placeholder="Contoh: Membaca buku cerita, berhitung 1-10, mewarnai gambar hewan"></textarea>
            </div>

            <div class="jf-row">
                <div class="jf-group">
                    <label for="jam_tidur">Jam tidur malam</label>
                    <input type="time" name="jam_tidur" id="jam_tidur">
                </div>
                <div class="jf-group">
                    <label for="jam_bangun">Jam bangun pagi</label>
                    <input type="time" name="jam_bangun" id="jam_bangun">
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
                <label><input type="checkbox" name="ibadah[]" value="Subuh"> Subuh</label>
                <label><input type="checkbox" name="ibadah[]" value="Dzuhur"> Dzuhur</label>
                <label><input type="checkbox" name="ibadah[]" value="Ashar"> Ashar</label>
                <label><input type="checkbox" name="ibadah[]" value="Maghrib"> Maghrib</label>
                <label><input type="checkbox" name="ibadah[]" value="Isya"> Isya</label>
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
                    <option value="berpuasa">Berpuasa</option>
                    <option value="belajar_berpuasa">Belajar Berpuasa</option>
                    <option value="tidak_berpuasa">Tidak Berpuasa</option>
                </select>
            </div>

            <div class="jf-split">
            <div class="jf-group">
                <span class="jf-label">Sahur</span>
                <div class="jf-choices">
                    <label><input type="radio" name="sahur" value="ya"> Sahur</label>
                    <label><input type="radio" name="sahur" value="tidak"> Tidak sahur</label>
                </div>
            </div>

            <div class="jf-group">
                <span class="jf-label">Salat tarawih</span>
                <div class="jf-choices">
                    <label><input type="radio" name="tarawih" value="masjid"> Di masjid</label>
                    <label><input type="radio" name="tarawih" value="rumah"> Di rumah</label>
                    <label><input type="radio" name="tarawih" value="tidak"> Tidak tarawih</label>
                </div>
            </div>
            </div>

            <div class="jf-group">
                <label for="baca_quran">Kegiatan membaca Al-Qur'an</label>

                <input type="text"
                    name="baca_quran"
                    id="baca_quran"
                    placeholder="Contoh: Membaca Iqra halaman 5 atau Al-Qur'an 2 halaman">

                <div class="jf-hint">Isi kegiatan membaca Al-Qur'an atau Iqra anak.</div>
            </div>

            <div class="jf-group">
                <label for="catatan_ramadan">Catatan kegiatan Ramadan</label>

                <textarea name="catatan_ramadan"
                        id="catatan_ramadan"
                        placeholder="Contoh: Anak mengikuti kegiatan berbuka bersama keluarga"></textarea>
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
                <textarea name="catatan_ortu" id="catatan_ortu" aria-label="Catatan orang tua" placeholder="Contoh: mood anak, kesehatan, atau hal penting lainnya"></textarea>
            </div>
        </section>

    </div>

        <!-- AKSI -->
        <div class="jf-actions">
            <button type="submit" name="aksi" value="draft" class="jf-btn draft">
                Simpan sebagai draft
            </button>

            <button type="button" id="btnKirimJurnal" class="jf-btn kirim">
                Kirim jurnal
            </button>

            <span class="spacer"></span>

            <a href="index.php" class="jf-btn batal">Batal</a>
        </div>

    </form>

</div>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const form = document.getElementById('formJurnal');
    const tombolKirim = document.getElementById('btnKirimJurnal');

    tombolKirim.addEventListener('click', function () {

        const konfirmasi = confirm(
            'Periksa kembali data jurnal sebelum dikirim.\n\nApakah Anda yakin ingin mengirim jurnal ini?'
        );

        if (konfirmasi) {

            const inputAksi = document.createElement('input');

            inputAksi.type = 'hidden';
            inputAksi.name = 'aksi';
            inputAksi.value = 'kirim';

            form.appendChild(inputAksi);

            form.submit();
        }

    });

});
</script>

<?php include '../../templates/footer.php'; ?>