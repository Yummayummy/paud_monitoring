<?php
include '../config/auth.php';
include '../config/database.php';

$id_user = (int)($_SESSION['id_user'] ?? 0);

/* =========================
   FUNGSI UMUR ANAK
========================= */
function umurAnak($tanggal_lahir) {
    if (empty($tanggal_lahir) || $tanggal_lahir == '0000-00-00') {
        return 'Belum diisi';
    }

    try {
        $lahir = new DateTimeImmutable($tanggal_lahir);
        $sekarang = new DateTimeImmutable('today');

        if ($lahir > $sekarang) {
            return 'Tanggal lahir tidak valid';
        }

        $umur = $lahir->diff($sekarang);

        return $umur->y . ' tahun ' . $umur->m . ' bulan';

    } catch (Throwable $e) {
        return 'Belum diisi';
    }
}

/* =========================
   TANGGAL INDONESIA
========================= */
$hari = [
    1 => 'Senin', 'Selasa', 'Rabu', 'Kamis',
    'Jumat', 'Sabtu', 'Minggu'
];

$bulan = [
    1 => 'Januari', 'Februari', 'Maret', 'April',
    'Mei', 'Juni', 'Juli', 'Agustus',
    'September', 'Oktober', 'November', 'Desember'
];

$tanggal_hari_ini =
    $hari[(int)date('N')] . ', ' .
    date('d') . ' ' .
    $bulan[(int)date('n')] . ' ' .
    date('Y');

/* =========================
   INISIAL DATA
========================= */
$ortu = null;
$anak = [];
$anak_terpilih = null;

$nama_ortu = '';
$gelar_ortu = '';
$jumlah_anak = 0;

$persen_kehadiran = 0;
$jumlah_hadir = 0;
$total_absensi = 0;
$artikel = [];

// Laporan & draft jurnal
$jumlah_draft_jurnal = 0;
$draft_jurnal = [];
$label_bulan_ini = '';
$label_semester = '';

$error = '';

/* =========================
   AMBIL DATA ORANG TUA
========================= */
try {
    $stmt = mysqli_prepare(
        $conn,
        "SELECT id_ortu, nama_ortu, jenis_kelamin
         FROM orang_tua
         WHERE id_user = ?
         LIMIT 1"
    );

    if (!$stmt) {
        throw new Exception('Query orang tua gagal.');
    }

    mysqli_stmt_bind_param($stmt, 'i', $id_user);
    mysqli_stmt_execute($stmt);

    $ortu = mysqli_fetch_assoc(
        mysqli_stmt_get_result($stmt)
    );

    mysqli_stmt_close($stmt);

    if ($ortu) {
        $nama_ortu = $ortu['nama_ortu'] ?? '';

        // Gelar sesuai jenis kelamin: laki-laki = Ayah, perempuan = Ibu
        $jk_ortu = strtolower(trim((string)($ortu['jenis_kelamin'] ?? '')));

        if (in_array($jk_ortu, ['l', 'laki-laki', 'laki laki', 'pria'], true)) {
            $gelar_ortu = 'Ayah';
        } elseif (in_array($jk_ortu, ['p', 'perempuan', 'wanita'], true)) {
            $gelar_ortu = 'Ibu';
        }
    }

} catch (Throwable $e) {
    $error = $e->getMessage();
}

/* =========================
   AMBIL DATA ANAK
========================= */
if ($ortu) {

    $id_ortu = (int)$ortu['id_ortu'];

    try {

        $stmt = mysqli_prepare(
            $conn,
            "SELECT
                id_siswa,
                nama_siswa,
                nis,
                jenis_kelamin,
                tanggal_lahir
             FROM siswa
             WHERE id_ortu = ?
             ORDER BY nama_siswa"
        );

        if (!$stmt) {
            throw new Exception('Query data siswa gagal.');
        }

        mysqli_stmt_bind_param($stmt, 'i', $id_ortu);
        mysqli_stmt_execute($stmt);

        $anak = mysqli_fetch_all(
            mysqli_stmt_get_result($stmt),
            MYSQLI_ASSOC
        );

        mysqli_stmt_close($stmt);

    } catch (Throwable $e) {
        $error = $e->getMessage();
        $anak = [];
    }

    $jumlah_anak = count($anak);

    /* =========================
       PILIH ANAK
    ========================= */

    $id_anak_diminta = isset($_GET['id_siswa'])
        ? (int)$_GET['id_siswa']
        : 0;

    foreach ($anak as $data_anak) {

        if (
            (int)$data_anak['id_siswa'] === $id_anak_diminta
        ) {
            $anak_terpilih = $data_anak;
            break;
        }
    }

    // Default anak pertama
    if (!$anak_terpilih && !empty($anak)) {
        $anak_terpilih = $anak[0];
    }

    /* =========================
       DATA ANAK TERPILIH
    ========================= */

    if ($anak_terpilih) {

        $id_siswa = (int)$anak_terpilih['id_siswa'];

        $umur_anak = umurAnak(
            $anak_terpilih['tanggal_lahir'] ?? ''
        );

        $nama_anak = $anak_terpilih['nama_siswa'] ?? '';

        $inisial_anak = strtoupper(
            mb_substr($nama_anak, 0, 1)
        );

        $kata_nama = preg_split('/\s+/', trim($nama_anak));

        if (count($kata_nama) > 1) {
            $inisial_anak .= strtoupper(
                mb_substr(end($kata_nama), 0, 1)
            );
        }

        /* =========================
           DATA ABSENSI
        ========================= */

        try {

            $stmt = mysqli_prepare(
                $conn,
                "SELECT
                    SUM(
                        CASE
                            WHEN LOWER(status_kehadiran) = 'hadir'
                            THEN 1 ELSE 0
                        END
                    ) AS hadir,
                    COUNT(*) AS total
                 FROM absensi
                 WHERE id_siswa = ?
                 AND MONTH(tanggal) = MONTH(CURDATE())
                 AND YEAR(tanggal) = YEAR(CURDATE())"
            );

            if ($stmt) {

                mysqli_stmt_bind_param(
                    $stmt,
                    'i',
                    $id_siswa
                );

                mysqli_stmt_execute($stmt);

                $data_absensi = mysqli_fetch_assoc(
                    mysqli_stmt_get_result($stmt)
                );

                $jumlah_hadir = (int)(
                    $data_absensi['hadir'] ?? 0
                );

                $total_absensi = (int)(
                    $data_absensi['total'] ?? 0
                );

                if ($total_absensi > 0) {
                    $persen_kehadiran = round(
                        ($jumlah_hadir / $total_absensi) * 100
                    );
                }

                mysqli_stmt_close($stmt);
            }

        } catch (Throwable $e) {
            $persen_kehadiran = 0;
        }

        /* =========================
           LABEL LAPORAN
        ========================= */

        $bulan_angka = (int)date('n');
        $tahun_angka = (int)date('Y');

        $label_bulan_ini = $bulan[$bulan_angka] . ' ' . $tahun_angka;

        if ($bulan_angka >= 7) {
            $label_semester = 'Semester Ganjil ' . $tahun_angka . '/' . ($tahun_angka + 1);
        } else {
            $label_semester = 'Semester Genap ' . ($tahun_angka - 1) . '/' . $tahun_angka;
        }

        /* =========================
           DRAFT JURNAL HARIAN
           (belum dikirim)
        ========================= */

        try {

            $stmt = mysqli_prepare(
                $conn,
                "SELECT id_jurnal, tanggal
                 FROM jurnal_harian
                 WHERE id_siswa = ?
                 AND LOWER(status) = 'draft'
                 ORDER BY tanggal DESC"
            );

            if ($stmt) {

                mysqli_stmt_bind_param($stmt, 'i', $id_siswa);
                mysqli_stmt_execute($stmt);

                $draft_jurnal = mysqli_fetch_all(
                    mysqli_stmt_get_result($stmt),
                    MYSQLI_ASSOC
                );

                $jumlah_draft_jurnal = count($draft_jurnal);

                mysqli_stmt_close($stmt);
            }

        } catch (Throwable $e) {
            $draft_jurnal = [];
            $jumlah_draft_jurnal = 0;
        }
    }
}

/* =========================
   ARTIKEL PARENTING TERBARU
========================= */
try {

    $result = mysqli_query(
        $conn,
        "SELECT judul, kategori, tanggal_post
         FROM parenting
         WHERE status = 'published'
         ORDER BY tanggal_post DESC
         LIMIT 3"
    );

    if ($result) {
        $artikel = mysqli_fetch_all($result, MYSQLI_ASSOC);
    }

} catch (Throwable $e) {
    error_log('Artikel parenting: ' . $e->getMessage());
}

/* =========================
   DATA TAMBAHAN DASHBOARD
========================= */
function ambilData($conn, $sql, $id = null) {
    try {
        $stmt = mysqli_prepare($conn, $sql);
        if ($id !== null) {
            mysqli_stmt_bind_param($stmt, 'i', $id);
        }
        mysqli_stmt_execute($stmt);
        $rows = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
        mysqli_stmt_close($stmt);
        return $rows;
    } catch (Throwable $e) {
        error_log('Dashboard orang tua: ' . $e->getMessage());
        return [];
    }
}

$total_parenting = (int)(ambilData(
    $conn,
    "SELECT COUNT(*) AS total FROM parenting WHERE status = 'published'"
)[0]['total'] ?? 0);

// Kegiatan pembelajaran terbaru (berlaku untuk semua siswa)
$kegiatan = ambilData(
    $conn,
    "SELECT tanggal, tema, deskripsi
     FROM kegiatan_pembelajaran
     ORDER BY tanggal DESC, id_kegiatan DESC
     LIMIT 3"
);

$fitur = ambilData(
    $conn,
    "SELECT status_aktif FROM pengaturan_fitur WHERE nama_fitur = 'ramadan'"
);
$ramadan_aktif = !empty($fitur[0]['status_aktif']);

$jurnal_terakhir = null;
$pola_tidur = [];
$capaian_terbaru = [];
$grafik = [];

if ($anak_terpilih) {
    $id_siswa = (int)$anak_terpilih['id_siswa'];

    $jurnal_terakhir = ambilData(
        $conn,
        "SELECT tanggal, kegiatan_belajar, ibadah,
                status_puasa, baca_quran, catatan_ramadan
         FROM jurnal_harian
         WHERE id_siswa = ? AND status = 'terkirim'
         ORDER BY tanggal DESC, id_jurnal DESC
         LIMIT 1",
        $id_siswa
    )[0] ?? null;

    // 7 catatan tidur terakhir
    $tidur = ambilData(
        $conn,
        "SELECT tanggal, jam_tidur, jam_bangun
         FROM jurnal_harian
         WHERE id_siswa = ? AND status = 'terkirim'
           AND jam_tidur IS NOT NULL AND jam_bangun IS NOT NULL
         ORDER BY tanggal DESC, id_jurnal DESC
         LIMIT 7",
        $id_siswa
    );

    foreach (array_reverse($tidur) as $t) {
        $menit = (int)((strtotime($t['jam_bangun']) - strtotime($t['jam_tidur'])) / 60);
        if ($menit < 0) {
            $menit += 1440; // melewati tengah malam
        }
        $pola_tidur[] = [
            'tanggal' => date('d/m', strtotime($t['tanggal'])),
            'jam'     => substr($t['jam_tidur'], 0, 5) . ' - ' . substr($t['jam_bangun'], 0, 5),
            'durasi'  => intdiv($menit, 60) . 'j ' . ($menit % 60) . 'm',
            'persen'  => min(100, round($menit / 720 * 100)), // skala 12 jam
        ];
    }

    // Perkembangan: BB=1, MB=2, BSH=3, BSB=4
    $laporan = ambilData(
        $conn,
        "SELECT bulan, aspek_perkembangan, capaian
         FROM laporan_perkembangan
         WHERE id_siswa = ?
         ORDER BY bulan, id_laporan",
        $id_siswa
    );

    $nilai = ['BB' => 1, 'MB' => 2, 'BSH' => 3, 'BSB' => 4];
    $per_bulan = [];

    foreach ($laporan as $l) {
        if (!isset($nilai[$l['capaian']])) {
            continue;
        }
        $per_bulan[$l['bulan']][] = $nilai[$l['capaian']];
        $capaian_terbaru[$l['aspek_perkembangan']] = $l['capaian'];
    }

    foreach (array_slice($per_bulan, -6, null, true) as $bln => $n) {
        $waktu = strtotime($bln);
        $rata = array_sum($n) / count($n);
        $grafik[] = [
            'label' => $waktu
                ? substr($bulan[(int)date('n', $waktu)], 0, 3) . ' ' . date('y', $waktu)
                : $bln,
            'rata'  => number_format($rata, 1, ',', ''),
            'persen'=> round($rata / 4 * 100),
        ];
    }
}

include '../templates/header.php';
include '../templates/navbar.php';
?>

<div class="d-flex">

<?php include 'sidebar_orang_tua.php'; ?>

<main class="content dashboard-orang-tua">

<style>
.dashboard-orang-tua {
    --biru: #2f6fe4;
    --biru-muda: #edf3fe;
    --teks: #1f2a3d;
    --abu: #667085;
    --garis: #e6eaf2;

    width: 100%;
    min-width: 0;
    padding: 28px;
    background: #f6f8fb;
    color: var(--teks);
    font-family: 'Poppins', 'Segoe UI', sans-serif;
}
.dashboard-orang-tua * { box-sizing: border-box; }
.dashboard-orang-tua h1,
.dashboard-orang-tua h2,
.dashboard-orang-tua p { margin: 0; }
.dashboard-orang-tua a { text-decoration: none; }

.do-wrap { max-width: 1100px; margin: 0 auto; display: grid; gap: 20px; }

.do-title { font-size: 24px; font-weight: 600; }
.do-muted { color: var(--abu); font-size: 14px; }

.do-card {
    background: #fff;
    border: 1px solid var(--garis);
    border-radius: 14px;
    padding: 20px;
    min-width: 0;
}

/* Pilihan anak */
.do-tabs { display: flex; flex-wrap: wrap; gap: 8px; }
.do-tab {
    padding: 8px 16px;
    border: 1px solid var(--garis);
    border-radius: 999px;
    background: #fff;
    color: var(--abu);
    font-size: 14px;
}
.do-tab.active { background: var(--biru); border-color: var(--biru); color: #fff; }

/* Profil + kehadiran */
.do-profile {
    display: grid;
    grid-template-columns: minmax(0,1.4fr) minmax(0,1fr);
    gap: 24px;
    align-items: center;
}
.do-child { display: flex; align-items: center; gap: 16px; min-width: 0; }
.do-avatar {
    width: 56px; height: 56px; flex: 0 0 56px;
    display: grid; place-items: center;
    border-radius: 50%;
    background: var(--biru-muda);
    color: var(--biru);
    font-weight: 600;
}
.do-name { font-size: 18px; font-weight: 600; overflow-wrap: anywhere; }
.do-attend { border-left: 1px solid var(--garis); padding-left: 24px; }
.do-attend-top { display: flex; justify-content: space-between; align-items: baseline; gap: 10px; }
.do-percent { font-size: 26px; font-weight: 600; }
.do-bar { height: 8px; margin: 6px 0 10px; border-radius: 99px; background: var(--biru-muda); overflow: hidden; }
.do-bar span { display: block; height: 100%; background: var(--biru); }
.dashboard-orang-tua .do-link { color: var(--biru); font-size: 14px; font-weight: 500; }

/* Menu cepat */
.do-menu { display: grid; grid-template-columns: repeat(3,minmax(0,1fr)); gap: 14px; }
.dashboard-orang-tua .do-item { display: flex; gap: 14px; align-items: flex-start; color: var(--teks); }
.dashboard-orang-tua .do-item:hover { border-color: var(--biru); color: var(--teks); }
.do-icon {
    width: 40px; height: 40px; flex: 0 0 40px;
    display: grid; place-items: center;
    border-radius: 10px;
    background: var(--biru-muda);
    color: var(--biru);
    font-size: 18px;
}
.do-item.warning .do-icon { background: #fff4e0; color: #b36b00; }
.do-item-title { display: block; font-weight: 600; font-size: 15px; }
.do-item .do-muted { display: block; font-size: 13px; }

/* Ringkasan */
.do-stats { display: grid; grid-template-columns: repeat(3,minmax(0,1fr)); gap: 14px; }
.do-stat { padding: 16px 20px; }
.do-stat strong { display: block; font-size: 22px; font-weight: 600; }

/* Dua kolom */
.do-grid { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: 20px; }

/* Grafik */
.do-chart { display: flex; align-items: flex-end; gap: 14px; height: 150px; margin: 12px 0; }
.do-col { flex: 1; height: 100%; display: flex; flex-direction: column; justify-content: flex-end; align-items: center; font-size: 12px; color: var(--abu); }
.do-col span { width: 100%; max-width: 36px; background: var(--biru); border-radius: 6px 6px 0 0; }
.do-chips { display: flex; flex-wrap: wrap; gap: 8px; }
.do-chip { padding: 4px 10px; border-radius: 8px; background: var(--biru-muda); font-size: 12px; text-transform: capitalize; }
.do-sleep { display: grid; grid-template-columns: 44px minmax(0,1fr) 62px; gap: 10px; align-items: center; margin-top: 10px; font-size: 13px; }
.do-sleep .do-bar { margin: 0; }
.do-text { font-size: 14px; overflow-wrap: anywhere; }

/* Parenting */
.do-head { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 6px; }
.do-head h2 { font-size: 17px; font-weight: 600; }
.do-article { padding: 14px 0; border-top: 1px solid var(--garis); }
.do-article:last-child { padding-bottom: 0; }
.do-article-title { font-weight: 500; font-size: 15px; overflow-wrap: anywhere; }
.do-empty { padding: 20px 0 4px; text-align: center; }

.dashboard-orang-tua a:focus-visible { outline: 2px solid var(--biru); outline-offset: 2px; }

@media (max-width: 900px) {
    .do-menu, .do-profile, .do-grid, .do-stats { grid-template-columns: 1fr; }
    .do-attend { border-left: 0; border-top: 1px solid var(--garis); padding: 16px 0 0; }
}
@media (max-width: 560px) {
    .dashboard-orang-tua { padding: 16px; }
    .do-title { font-size: 20px; }
}
</style>

<div class="do-wrap">

<?php if ($error !== ''):
    error_log('Dashboard orang tua: ' . $error);
?>

    <div class="alert alert-danger">
        Terjadi kesalahan saat mengambil data. Silakan hubungi admin sekolah.
    </div>

<?php elseif (!$ortu): ?>

    <div class="alert alert-warning">
        Data orang tua belum ditemukan. Silakan hubungi admin sekolah.
    </div>

<?php else: ?>

    <header>
        <h1 class="do-title">
            Selamat datang,
            <?= htmlspecialchars(trim($gelar_ortu . ' ' . $nama_ortu) ?: 'Orang Tua') ?>
        </h1>
        <p class="do-muted"><?= htmlspecialchars($tanggal_hari_ini) ?></p>
    </header>

    <?php if ($jumlah_anak > 1): ?>
        <nav class="do-tabs" aria-label="Pilih anak">
            <?php foreach ($anak as $data_anak):
                $aktif = (int)$data_anak['id_siswa'] === (int)$anak_terpilih['id_siswa'];
            ?>
                <a
                    class="do-tab <?= $aktif ? 'active' : '' ?>"
                    href="?id_siswa=<?= (int)$data_anak['id_siswa'] ?>"
                    <?= $aktif ? 'aria-current="page"' : '' ?>
                ><?= htmlspecialchars($data_anak['nama_siswa'] ?? '') ?></a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>

    <section class="do-stats">
        <div class="do-card do-stat">
            <span class="do-muted">Anak terdaftar</span>
            <strong><?= (int)$jumlah_anak ?></strong>
        </div>
        <div class="do-card do-stat">
            <span class="do-muted">Umur anak</span>
            <strong><?= htmlspecialchars($anak_terpilih ? $umur_anak : '-') ?></strong>
        </div>
        <div class="do-card do-stat">
            <span class="do-muted">Materi parenting</span>
            <strong><?= (int)$total_parenting ?></strong>
        </div>
    </section>

    <?php if ($anak_terpilih):
        $q_siswa = '?id_siswa=' . (int)$anak_terpilih['id_siswa'];
        $tgl_lahir = $anak_terpilih['tanggal_lahir'] ?? '';
    ?>

        <section class="do-card do-profile">

            <div class="do-child">
                <div class="do-avatar"><?= htmlspecialchars($inisial_anak) ?></div>
                <div>
                    <div class="do-name"><?= htmlspecialchars($nama_anak) ?></div>
                    <div class="do-muted">
                        NIS <?= htmlspecialchars($anak_terpilih['nis'] ?? '-') ?>
                        · <?= htmlspecialchars($anak_terpilih['jenis_kelamin'] ?? '-') ?>
                    </div>
                    <div class="do-muted">
                        Tanggal lahir:
                        <?= !empty($tgl_lahir) && $tgl_lahir !== '0000-00-00'
                            ? htmlspecialchars(date('d-m-Y', strtotime($tgl_lahir)))
                            : 'Belum diisi' ?>
                    </div>
                </div>
            </div>

            <div class="do-attend">
                <div class="do-attend-top">
                    <span class="do-muted">Kehadiran bulan ini</span>
                    <span class="do-percent">
                        <?= $total_absensi > 0 ? (int)$persen_kehadiran . '%' : '-' ?>
                    </span>
                </div>
                <div class="do-bar"><span style="width: <?= (int)$persen_kehadiran ?>%"></span></div>
                <div class="do-attend-top">
                    <span class="do-muted">
                        <?= $total_absensi > 0
                            ? "Hadir $jumlah_hadir dari $total_absensi hari"
                            : 'Belum ada catatan' ?>
                    </span>
                    <a class="do-link" href="absensi/index.php<?= $q_siswa ?>">Lihat absensi</a>
                </div>
            </div>

        </section>

        <section class="do-menu">

            <a class="do-card do-item" href="laporan perkembangan bulanan/index.php<?= $q_siswa ?>">
                <span class="do-icon"><i class="bi bi-bar-chart"></i></span>
                <span>
                    <span class="do-item-title">Laporan Bulanan</span>
                    <span class="do-muted"><?= htmlspecialchars($label_bulan_ini) ?></span>
                </span>
            </a>

            <a class="do-card do-item" href="laporan perkembangan semester/index.php<?= $q_siswa ?>">
                <span class="do-icon"><i class="bi bi-journal-bookmark"></i></span>
                <span>
                    <span class="do-item-title">Laporan Semester</span>
                    <span class="do-muted"><?= htmlspecialchars($label_semester) ?></span>
                </span>
            </a>

            <a class="do-card do-item <?= $jumlah_draft_jurnal > 0 ? 'warning' : '' ?>" href="jurnal harian/index.php<?= $q_siswa ?>">
                <span class="do-icon"><i class="bi bi-pencil-square"></i></span>
                <span>
                    <span class="do-item-title">Draft Jurnal Harian</span>
                    <span class="do-muted">
                        <?php if ($jumlah_draft_jurnal > 0): ?>
                            <?= (int)$jumlah_draft_jurnal ?> belum dikirim, terakhir
                            <?= htmlspecialchars(date('d-m-Y', strtotime($draft_jurnal[0]['tanggal']))) ?>
                        <?php else: ?>
                            Tidak ada draft
                        <?php endif; ?>
                    </span>
                </span>
            </a>

        </section>

        <div class="do-grid">

            <section class="do-card">
                <div class="do-head">
                    <h2>Grafik Perkembangan</h2>
                    <a class="do-link" href="laporan bulanan/index.php<?= $q_siswa ?>">Detail</a>
                </div>
                <?php if ($grafik): ?>
                    <p class="do-muted">Rata-rata capaian per bulan (1 = BB, 4 = BSB)</p>
                    <div class="do-chart">
                        <?php foreach ($grafik as $g): ?>
                            <div class="do-col">
                                <b><?= $g['rata'] ?></b>
                                <span style="height: <?= (int)($g['persen'] * 0.7) ?>%"></span>
                                <?= htmlspecialchars($g['label']) ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="do-chips">
                        <?php foreach ($capaian_terbaru as $aspek => $capaian): ?>
                            <span class="do-chip"><?= htmlspecialchars($aspek) ?>: <b><?= htmlspecialchars($capaian) ?></b></span>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="do-empty do-muted">Belum ada laporan perkembangan.</p>
                <?php endif; ?>
            </section>

            <section class="do-card">
                <div class="do-head"><h2>Pola Tidur</h2></div>
                <?php if ($pola_tidur): ?>
                    <?php foreach ($pola_tidur as $p): ?>
                        <div class="do-sleep" title="<?= htmlspecialchars($p['jam']) ?>">
                            <span class="do-muted"><?= htmlspecialchars($p['tanggal']) ?></span>
                            <div>
                                <div class="do-bar"><span style="width: <?= (int)$p['persen'] ?>%"></span></div>
                                <small class="do-muted"><?= htmlspecialchars($p['jam']) ?></small>
                            </div>
                            <b><?= htmlspecialchars($p['durasi']) ?></b>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="do-empty do-muted">Belum ada catatan tidur.</p>
                <?php endif; ?>
            </section>

            <section class="do-card">
                <div class="do-head">
                    <h2>Jurnal Harian Terakhir</h2>
                    <a class="do-link" href="jurnal harian/index.php<?= $q_siswa ?>">Lihat semua</a>
                </div>
                <?php if ($jurnal_terakhir): ?>
                    <article class="do-article">
                        <div class="do-muted"><?= htmlspecialchars(date('d-m-Y', strtotime($jurnal_terakhir['tanggal']))) ?></div>
                        <p class="do-text"><?= htmlspecialchars($jurnal_terakhir['kegiatan_belajar'] ?? '-') ?></p>
                        <p class="do-text"><b>Ibadah:</b> <?= htmlspecialchars($jurnal_terakhir['ibadah'] ?? '-') ?></p>
                    </article>
                    <?php
                    $isian_ramadan = [
                        'Puasa'           => ucfirst(str_replace('_', ' ', $jurnal_terakhir['status_puasa'] ?? '')),
                        "Baca Qur'an"     => $jurnal_terakhir['baca_quran'] ?? '',
                        'Catatan Ramadan' => $jurnal_terakhir['catatan_ramadan'] ?? '',
                    ];
                    $isian_ramadan = array_filter($isian_ramadan, 'strlen');
                    ?>
                    <?php if ($ramadan_aktif && $isian_ramadan): ?>
                        <div class="do-article">
                            <?php foreach ($isian_ramadan as $label => $isi): ?>
                                <p class="do-text"><b><?= htmlspecialchars($label) ?>:</b> <?= htmlspecialchars($isi) ?></p>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <p class="do-empty do-muted">Belum ada jurnal terkirim.</p>
                <?php endif; ?>
            </section>

            <section class="do-card">
                <div class="do-head">
                    <h2>Kegiatan Pembelajaran</h2>
                    <a class="do-link" href="kegiatan pembelajaran/index.php">Lihat semua</a>
                </div>
                <?php if ($kegiatan): ?>
                    <?php foreach ($kegiatan as $k): ?>
                        <article class="do-article">
                            <div class="do-article-title"><?= htmlspecialchars($k['tema'] ?? '-') ?></div>
                            <div class="do-muted"><?= htmlspecialchars(date('d-m-Y', strtotime($k['tanggal'] ?? 'today'))) ?></div>
                            <p class="do-text"><?= htmlspecialchars(mb_strimwidth($k['deskripsi'] ?? '', 0, 100, '...')) ?></p>
                        </article>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="do-empty do-muted">Belum ada kegiatan.</p>
                <?php endif; ?>
            </section>

        </div>

    <?php else: ?>

        <div class="do-card do-empty do-muted">
            Belum ada data anak yang terhubung dengan akun ini.
        </div>

    <?php endif; ?>

    <section class="do-card">

        <div class="do-head">
            <h2>Informasi untuk Orang Tua</h2>
            <a class="do-link" href="parenting/index.php">Lihat semua</a>
        </div>

        <?php if ($artikel): ?>
            <?php foreach ($artikel as $a): ?>
                <article class="do-article">
                    <div class="do-article-title"><?= htmlspecialchars($a['judul'] ?? '') ?></div>
                    <div class="do-muted">
                        <?= htmlspecialchars($a['kategori'] ?? 'Parenting') ?>
                        <?php if (!empty($a['tanggal_post'])): ?>
                            · <?= htmlspecialchars(date('d-m-Y', strtotime($a['tanggal_post']))) ?>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        <?php else: ?>
            <p class="do-empty do-muted">Belum ada artikel parenting.</p>
        <?php endif; ?>

    </section>

<?php endif; ?>

</div>

</main>
</div>

<?php include '../templates/footer.php'; ?>