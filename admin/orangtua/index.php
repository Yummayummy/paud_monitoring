<?php

include '../../config/auth.php';
include '../../config/database.php';

$cari = trim($_GET['cari'] ?? '');
$like = '%' . $cari . '%';

$st = mysqli_prepare($conn, "
    SELECT o.id_ortu, o.nama_ortu, o.jenis_kelamin, o.nik, o.pekerjaan, o.alamat, o.no_hp,
           GROUP_CONCAT(s.nama_siswa ORDER BY s.nama_siswa SEPARATOR ', ') AS anak
    FROM orang_tua o
    LEFT JOIN siswa s ON s.id_ortu = o.id_ortu
    GROUP BY o.id_ortu, o.nama_ortu, o.jenis_kelamin, o.nik, o.pekerjaan, o.alamat, o.no_hp
    HAVING o.nama_ortu LIKE ? OR o.nik LIKE ? OR o.no_hp LIKE ? OR anak LIKE ?
    ORDER BY o.nama_ortu
");
mysqli_stmt_bind_param($st, 'ssss', $like, $like, $like, $like);
mysqli_stmt_execute($st);
$ortu = mysqli_stmt_get_result($st);

$jumlah = mysqli_num_rows($ortu);

$pesan = [
    'tersimpan' => 'Data orang tua berhasil disimpan.',
    'ditambah'  => 'Data orang tua berhasil ditambahkan.',
    'diubah'    => 'Data orang tua berhasil diubah.',
][$_GET['msg'] ?? ''] ?? '';

// Ubah jenis kelamin (L/P) menjadi peran Ayah / Ibu
function peranOrtu($jk)
{
    $jk = strtolower(trim((string) $jk));

    if (in_array($jk, ['l', 'laki-laki', 'laki laki', 'pria'], true)) {
        return 'Ayah';
    }

    if (in_array($jk, ['p', 'perempuan', 'wanita'], true)) {
        return 'Ibu';
    }

    return '';
}

include '../../templates/header.php';

?>

<style>
    .tabel-ortu{ font-size:14px; }

    .tabel-ortu thead th{
        background:#f1f4fb;
        color:#4b5563;
        font-size:12px;
        font-weight:700;
        text-transform:uppercase;
        letter-spacing:.3px;
        white-space:nowrap;
        vertical-align:middle;
    }

    .tabel-ortu td{ vertical-align:middle; }

    .tabel-ortu .kol-nama{ font-weight:600; color:#1e2129; min-width:160px; }
    .tabel-ortu .kol-nik{ white-space:nowrap; font-variant-numeric:tabular-nums; }
    .tabel-ortu .kol-hp{ white-space:nowrap; }

    /* alamat panjang dipotong 2 baris, teks lengkap muncul saat kursor diarahkan */
    .tabel-ortu .kol-alamat{ min-width:200px; max-width:260px; }
    .tabel-ortu .alamat-potong{
        display:-webkit-box;
        -webkit-line-clamp:2;
        -webkit-box-orient:vertical;
        overflow:hidden;
        line-height:1.4;
    }

    /* nama anak tampil sebagai label per anak */
    .tabel-ortu .kol-anak{ min-width:170px; }
    .badge-anak{
        display:inline-block;
        background:#e8efff;
        color:#1d4ed8;
        border-radius:999px;
        padding:3px 10px;
        margin:0 4px 4px 0;
        font-size:12px;
        font-weight:600;
        white-space:nowrap;
    }

    /* NIK belum 16 digit */
    .nik-kurang{ color:#dc2626; font-weight:600; }
    .nik-kurang small{ display:block; font-weight:600; font-size:11px; }

    .info-jumlah{ font-size:13px; color:#6b7280; margin-bottom:8px; }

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
        background:#dcfce7;
        color:#16a34a;
        display:flex;
        align-items:center;
        justify-content:center;
        font-size:36px;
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

<div class="content flex-grow-1" style="min-width:0;">

    <div class="card shadow border-0">

        <div class="card-body">

            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
                <h3 class="mb-0">Data Orang Tua</h3>
                <a href="tambah.php" class="btn btn-primary">+ Tambah Orang Tua</a>
            </div>

            <form method="GET" class="mb-3">
                <div class="input-group">
                    <input type="text" name="cari" class="form-control"
                           placeholder="Cari nama orang tua, NIK, no HP, atau nama anak"
                           value="<?= htmlspecialchars($cari) ?>">
                    <button class="btn btn-outline-secondary">Cari</button>
                    <?php if ($cari !== '') : ?>
                        <a href="index.php" class="btn btn-outline-danger">Reset</a>
                    <?php endif; ?>
                </div>
            </form>

            <div class="info-jumlah">
                <?php if ($cari !== '') : ?>
                    Ditemukan <strong><?= (int) $jumlah ?></strong> data untuk
                    "<?= htmlspecialchars($cari) ?>"
                <?php else : ?>
                    Total <strong><?= (int) $jumlah ?></strong> orang tua
                <?php endif; ?>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle tabel-ortu">
                    <thead>
                        <tr>
                            <th class="text-center" style="width:60px">No</th>
                            <th>Nama Orang Tua</th>
                            <th>Jenis Kelamin</th>
                            <th>NIK</th>
                            <th>Pekerjaan</th>
                            <th>No HP</th>
                            <th>Alamat</th>
                            <th>Nama Anak</th>
                            <th class="text-center" style="width:90px">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>

                    <?php $no = 1; ?>
                    <?php if ($jumlah === 0) : ?>
                        <tr>
                            <td colspan="9" class="text-center text-muted py-4">
                                Data orang tua tidak ditemukan.
                            </td>
                        </tr>
                    <?php endif; ?>

                    <?php while ($o = mysqli_fetch_assoc($ortu)) : ?>
                        <?php
                        $peran = peranOrtu($o['jenis_kelamin'] ?? '');
                        $nik   = trim((string) ($o['nik'] ?? ''));
                        $alamat = trim((string) ($o['alamat'] ?? ''));
                        $daftarAnak = trim((string) ($o['anak'] ?? '')) !== ''
                            ? explode(', ', $o['anak'])
                            : [];
                        ?>
                        <tr>
                            <td class="text-center"><?= $no++ ?></td>

                            <td class="kol-nama"><?= htmlspecialchars($o['nama_ortu'] ?? '') ?></td>

                            <td class="text-nowrap">
                                <?php if ($peran === 'Ayah') : ?>
                                    <span class="badge bg-primary">Laki-laki (Ayah)</span>
                                <?php elseif ($peran === 'Ibu') : ?>
                                    <span class="badge" style="background:#d6336c;">Perempuan (Ibu)</span>
                                <?php else : ?>
                                    <span class="text-muted">Belum diisi</span>
                                <?php endif; ?>
                            </td>

                            <td class="kol-nik">
                                <?php if ($nik === '') : ?>
                                    <span class="text-muted">-</span>
                                <?php elseif (strlen($nik) < 16) : ?>
                                    <span class="nik-kurang">
                                        <?= htmlspecialchars($nik) ?>
                                        <small>Kurang <?= 16 - strlen($nik) ?> digit</small>
                                    </span>
                                <?php else : ?>
                                    <?= htmlspecialchars($nik) ?>
                                <?php endif; ?>
                            </td>

                            <td><?= htmlspecialchars($o['pekerjaan'] ?: '-') ?></td>

                            <td class="kol-hp"><?= htmlspecialchars($o['no_hp'] ?: '-') ?></td>

                            <td class="kol-alamat">
                                <?php if ($alamat !== '') : ?>
                                    <div class="alamat-potong" title="<?= htmlspecialchars($alamat) ?>">
                                        <?= htmlspecialchars($alamat) ?>
                                    </div>
                                <?php else : ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>

                            <td class="kol-anak">
                                <?php if ($daftarAnak) : ?>
                                    <?php foreach ($daftarAnak as $namaAnak) : ?>
                                        <span class="badge-anak"><?= htmlspecialchars($namaAnak) ?></span>
                                    <?php endforeach; ?>
                                <?php else : ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>

                            <td class="text-center">
                                <a href="edit.php?id=<?= (int) $o['id_ortu'] ?>"
                                   class="btn btn-sm btn-warning">
                                    Edit
                                </a>
                            </td>
                        </tr>
                    <?php endwhile; ?>

                    </tbody>
                </table>
            </div>

        </div>

    </div>

</div>

</div>

<?php if ($pesan) : ?>
    <div class="popup-overlay" id="popupNotif" role="dialog" aria-modal="true">
        <div class="popup-kotak">
            <div class="popup-ikon">&#10003;</div>
            <h5>Berhasil</h5>
            <p><?= htmlspecialchars($pesan) ?></p>
            <button type="button" class="btn btn-primary" id="popupTutup">OK</button>
        </div>
    </div>

    <script>
        (function () {
            var popup = document.getElementById('popupNotif');
            var tutup = document.getElementById('popupTutup');
            var timer = setTimeout(tutupPopup, 3000);   // otomatis tertutup setelah 3 detik

            function tutupPopup() {
                clearTimeout(timer);
                if (popup) popup.style.display = 'none';
            }

            tutup.addEventListener('click', tutupPopup);
            popup.addEventListener('click', function (e) { if (e.target === popup) tutupPopup(); });
            document.addEventListener('keydown', function (e) { if (e.key === 'Escape') tutupPopup(); });

            // hapus ?msg= dari alamat supaya popup tidak muncul lagi saat halaman di-refresh
            if (window.history && history.replaceState) {
                var url = new URL(window.location.href);
                url.searchParams.delete('msg');
                history.replaceState(null, '', url.pathname + url.search + url.hash);
            }
        })();
    </script>
<?php endif; ?>

<?php include '../../templates/footer.php'; ?>