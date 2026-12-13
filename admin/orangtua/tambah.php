<?php

include '../../config/auth.php';
include '../../config/database.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// Hanya tampilkan siswa yang belum terhubung dengan orang tua.
$siswa = mysqli_fetch_all(mysqli_query($conn, "
    SELECT id_siswa, nama_siswa, nis
    FROM siswa
    WHERE id_ortu IS NULL OR id_ortu = 0
    ORDER BY nama_siswa ASC
"), MYSQLI_ASSOC);

$errors = [
    'kosong'   => 'Nama orang tua dan NIK wajib diisi.',
    'nik'      => 'NIK harus terdiri dari 16 digit angka.',
    'nik_ada'  => 'NIK sudah terdaftar.',
    'hp'       => 'Nomor HP tidak valid.',
    'email'    => 'Format email tidak valid.',
    'email_ada'=> 'Email sudah digunakan.',
    'akun'     => 'Username dan password wajib diisi. Password minimal 6 karakter.',
    'user_ada' => 'Username sudah digunakan.',
    'anak'     => 'Pilih minimal satu siswa yang akan dihubungkan.',
    'siswa'    => 'Salah satu siswa sudah terhubung dengan orang tua lain atau tidak ditemukan.',
    'gagal'    => 'Data gagal disimpan. Silakan coba lagi.',
];

$error = $errors[$_GET['error'] ?? ''] ?? '';

include '../../templates/header.php';

?>

<style>
    /* ---------- Pop up notifikasi di tengah layar ---------- */
    .popup-overlay{
        position:fixed;
        inset:0;
        background:rgba(17,24,39,.45);
        display:flex;
        align-items:center;
        justify-content:center;
        padding:16px;
        z-index:2000;
        animation:popup-fade .2s ease;
    }
    .popup-kotak{
        background:#fff;
        border-radius:18px;
        padding:30px 28px 24px;
        width:100%;
        max-width:380px;
        text-align:center;
        box-shadow:0 20px 50px rgba(0,0,0,.25);
        animation:popup-naik .25s ease;
    }
    .popup-ikon{
        width:68px;
        height:68px;
        margin:0 auto 14px;
        border-radius:50%;
        background:#fee2e2;
        color:#dc2626;
        display:flex;
        align-items:center;
        justify-content:center;
        font-size:34px;
        font-weight:700;
    }
    .popup-kotak h5{ margin:0 0 6px; font-size:19px; font-weight:700; color:#1e2129; }
    .popup-kotak p{ margin:0 0 18px; color:#6b7280; font-size:14px; }
    .popup-kotak .btn{ min-width:110px; }

    @keyframes popup-fade{ from{ opacity:0; } to{ opacity:1; } }
    @keyframes popup-naik{ from{ opacity:0; transform:translateY(12px) scale(.96); } to{ opacity:1; transform:none; } }
</style>

<?php include '../../templates/navbar.php'; ?>

<div class="d-flex">

    <?php include '../../templates/sidebar_admin.php'; ?>

    <div class="content">

        <div class="card shadow border-0">
            <div class="card-body">

                <h3 class="mb-4">Tambah Orang Tua</h3>

                <form action="proses_tambah.php" method="POST" id="formTambahOrtu" autocomplete="off">

                    <h5 class="mb-3">Data Orang Tua / Wali</h5>

                    <div class="mb-3">
                        <label>Nama Orang Tua</label>
                        <input type="text"
                               name="nama_ortu"
                               class="form-control"
                               maxlength="100"
                               required>
                    </div>

                    <div class="mb-3">
                        <label>Jenis Kelamin</label>
                        <select name="jenis_kelamin" class="form-control" required>
                            <option value="">-- Pilih Jenis Kelamin --</option>
                            <option value="L">Laki-laki</option>
                            <option value="P">Perempuan</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label>NIK</label>
                        <input type="text"
                               name="nik"
                               id="nik"
                               class="form-control"
                               maxlength="16"
                               minlength="16"
                               inputmode="numeric"
                               pattern="[0-9]{16}"
                               required>

                        <div id="pesanNik" class="text-danger small mt-1"
                             style="display:none;"></div>
                    </div>

                    <div class="mb-3">
                        <label>Pekerjaan</label>
                        <input type="text"
                               name="pekerjaan"
                               class="form-control"
                               maxlength="50">
                    </div>

                    <div class="mb-3">
                        <label>No HP</label>
                        <input type="text"
                               name="no_hp"
                               class="form-control"
                               maxlength="20">
                    </div>

                    <div class="mb-3">
                        <label>Alamat</label>
                        <textarea name="alamat"
                                  class="form-control"
                                  rows="3"></textarea>
                    </div>

                    <hr>

                    <h5 class="mb-3">Hubungkan dengan Siswa</h5>

                    <?php if (count($siswa) === 0) : ?>

                        <div class="alert alert-warning">
                            Belum ada siswa yang tersedia untuk dihubungkan.
                            Tambahkan siswa terlebih dahulu atau periksa
                            hubungan orang tua yang sudah ada.
                        </div>

                    <?php else : ?>

                        <div class="mb-3">
                            <label>Nama Anak / Siswa</label>

                            <input type="text"
                                   id="cariAnak"
                                   class="form-control mb-2"
                                   placeholder="Cari nama atau NIS siswa...">

                            <div class="border rounded p-2"
                                 style="max-height: 240px; overflow-y: auto;">

                                <?php foreach ($siswa as $s) : ?>

                                    <div class="form-check anak-item">
                                        <input class="form-check-input anak-cb"
                                               type="checkbox"
                                               name="id_siswa[]"
                                               id="anak<?= (int) $s['id_siswa'] ?>"
                                               value="<?= (int) $s['id_siswa'] ?>">
                                        <label class="form-check-label"
                                               for="anak<?= (int) $s['id_siswa'] ?>">
                                            <?= htmlspecialchars($s['nama_siswa']) ?>
                                            (NIS: <?= htmlspecialchars($s['nis'] ?? '-') ?>)
                                        </label>
                                    </div>

                                <?php endforeach; ?>

                            </div>

                            <small class="text-muted">
                                Centang minimal satu siswa yang merupakan anak
                                dari orang tua ini.
                            </small>

                            <div id="pesanAnak" class="text-danger small mt-1"
                                 style="display:none;">
                                Pilih minimal satu siswa.
                            </div>
                        </div>

                    <?php endif; ?>

                    <button type="submit"
                            class="btn btn-primary"
                            <?= count($siswa) === 0 ? 'disabled' : '' ?>>
                        Simpan
                    </button>

                    <a href="index.php" class="btn btn-secondary">
                        Kembali
                    </a>

                </form>

            </div>
        </div>

    </div>

</div>

<script>
    (function () {
        var cari = document.getElementById('cariAnak');
        var form = document.getElementById('formTambahOrtu');

        if (!cari) return;

        // Filter daftar siswa
        cari.addEventListener('input', function () {
            var q = this.value.toLowerCase();
            document.querySelectorAll('.anak-item').forEach(function (el) {
                el.style.display = el.textContent.toLowerCase().indexOf(q) > -1 ? '' : 'none';
            });
        });

        // Wajib centang minimal satu siswa
        form.addEventListener('submit', function (e) {
            var dipilih = document.querySelectorAll('.anak-cb:checked').length;
            var pesan = document.getElementById('pesanAnak');

            if (dipilih === 0) {
                e.preventDefault();
                pesan.style.display = 'block';
                pesan.scrollIntoView({ behavior: 'smooth', block: 'center' });
            } else {
                pesan.style.display = 'none';
            }
        });
    })();
</script>

<script>
    // NIK: kolom merah saat sedang diisi (belum 16 digit angka),
    // pesan peringatan hanya muncul jika submit gagal.
    (function () {
        var nik   = document.getElementById('nik');
        var pesan = document.getElementById('pesanNik');
        var form  = document.getElementById('formTambahOrtu');

        if (!nik || !pesan) return;

        // Mengembalikan teks peringatan, atau '' jika NIK sudah benar
        function cekNik() {
            var v = nik.value.trim();

            if (v.length === 0)      return 'NIK wajib diisi (16 digit angka).';
            if (!/^[0-9]+$/.test(v)) return 'NIK hanya boleh berisi angka.';
            if (v.length < 16)       return 'NIK kurang ' + (16 - v.length) + ' digit, lengkapi NIK anda!';

            return '';
        }

        // Saat mengisi: hanya warna merah pada kolom, tanpa pesan
        function warnai() {
            var kosong = nik.value.trim().length === 0;

            if (!kosong && cekNik() !== '') {
                nik.classList.add('is-invalid');
            } else {
                nik.classList.remove('is-invalid');
            }

            // jika sudah benar, pesan (bila sebelumnya muncul) ikut hilang
            if (cekNik() === '') {
                pesan.style.display = 'none';
            }
        }

        // Saat submit gagal: tampilkan pesan + merahkan kolom
        function peringatkan() {
            var teks = cekNik();

            if (teks) {
                pesan.textContent = teks;
                pesan.style.display = 'block';
                nik.classList.add('is-invalid');
            }

            return teks === '';
        }

        nik.addEventListener('input', warnai);
        nik.addEventListener('invalid', peringatkan);   // validasi browser menolak saat klik Simpan

        form.addEventListener('submit', function (e) {
            if (!peringatkan()) {
                e.preventDefault();
                nik.focus();
            }
        });
    })();
</script>

<?php if ($error) : ?>
    <div class="popup-overlay" id="popupNotif" role="alertdialog" aria-modal="true">
        <div class="popup-kotak">
            <div class="popup-ikon">&#10005;</div>
            <h5>Data Belum Tersimpan</h5>
            <p><?= htmlspecialchars($error) ?></p>
            <button type="button" class="btn btn-primary" id="popupTutup">OK</button>
        </div>
    </div>

    <script>
        (function () {
            var popup = document.getElementById('popupNotif');
            var tutup = document.getElementById('popupTutup');

            function tutupPopup() {
                popup.style.display = 'none';
            }

            tutup.addEventListener('click', tutupPopup);
            popup.addEventListener('click', function (e) { if (e.target === popup) tutupPopup(); });
            document.addEventListener('keydown', function (e) { if (e.key === 'Escape') tutupPopup(); });
            tutup.focus();

            // hapus ?error= dari alamat supaya popup tidak muncul lagi saat halaman di-refresh
            if (window.history && history.replaceState) {
                var url = new URL(window.location.href);
                url.searchParams.delete('error');
                history.replaceState(null, '', url.pathname + url.search + url.hash);
            }
        })();
    </script>
<?php endif; ?>

<?php include '../../templates/footer.php'; ?>