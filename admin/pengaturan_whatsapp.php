<?php

include '../config/auth.php';
include '../config/database.php';

date_default_timezone_set('Asia/Jakarta');
mysqli_set_charset($conn, 'utf8mb4');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// Ambil pengaturan WhatsApp
$pengaturan = $conn->query("
    SELECT jam_kirim, status_aktif
    FROM pengaturan_whatsapp
    ORDER BY id DESC
    LIMIT 1
")->fetch_assoc();

if (!$pengaturan) {
    exit('Pengaturan WhatsApp belum tersedia.');
}

$jamKirim = substr($pengaturan['jam_kirim'], 0, 5);
$statusAktif = (int) $pengaturan['status_aktif'];

// Ambil daftar orang tua
$resultOrtu = $conn->query("
    SELECT id_ortu, nama_ortu, no_hp
    FROM orang_tua
    ORDER BY nama_ortu ASC
");

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Pengaturan WhatsApp</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
        rel="stylesheet"
    >
</head>

<body class="bg-light">

<div class="container py-5">

    <div class="card border-0 shadow-sm rounded-4 mx-auto"
         style="max-width:650px;">

        <div class="card-body p-4">

            <div class="d-flex align-items-center gap-3 mb-4">

                <div class="bg-success-subtle text-success rounded-3 p-3">
                    <i class="bi bi-whatsapp fs-3"></i>
                </div>

                <div>
                    <h4 class="fw-bold mb-1">
                        Pengaturan WhatsApp
                    </h4>

                    <p class="text-muted mb-0">
                        Atur jadwal pengingat jurnal harian.
                    </p>
                </div>

            </div>

            <?php if (isset($_GET['sukses'])): ?>
                <div class="alert alert-success">
                    Pengaturan WhatsApp berhasil disimpan.
                </div>
            <?php endif; ?>

            <!-- PENGATURAN REMINDER -->
            <div class="border rounded-3 p-3 mb-4">

                <h5 class="fw-bold mb-3">
                    <i class="bi bi-clock me-2"></i>
                    Jadwal Reminder Otomatis
                </h5>

                <form action="proses_pengaturan_whatsapp.php"
                      method="POST">

                    <div class="mb-4">

                        <label class="form-label fw-semibold">
                            Jam Pengiriman
                        </label>

                        <input
                            type="time"
                            name="jam_kirim"
                            class="form-control form-control-lg"
                            value="<?= htmlspecialchars($jamKirim); ?>"
                            required
                        >

                        <small class="text-muted">
                            Gunakan waktu WIB (Asia/Jakarta).
                        </small>

                    </div>

                    <div class="mb-4">

                        <label class="form-label fw-semibold">
                            Status Pengingat Otomatis
                        </label>

                        <select
                            name="status_aktif"
                            class="form-select form-select-lg"
                        >

                            <option value="1"
                                <?= $statusAktif === 1 ? 'selected' : ''; ?>>
                                Aktif
                            </option>

                            <option value="0"
                                <?= $statusAktif === 0 ? 'selected' : ''; ?>>
                                Nonaktif
                            </option>

                        </select>

                    </div>

                    <button type="submit"
                            class="btn btn-primary btn-lg w-100">

                        <i class="bi bi-save me-2"></i>
                        Simpan Pengaturan

                    </button>

                </form>

            </div>

            <!-- UJI WHATSAPP -->
            <div class="border border-success rounded-3 p-3">

                <h5 class="fw-bold mb-2 text-success">

                    <i class="bi bi-whatsapp me-2"></i>
                    Uji Pengiriman WhatsApp

                </h5>

                <p class="text-muted small mb-3">

                    Kirim satu pesan percobaan kepada orang tua
                    yang dipilih untuk memeriksa koneksi Fonnte.

                </p>

                <form action="proses_uji_whatsapp.php"
                      method="POST"
                      onsubmit="return confirm('Kirim pesan uji WhatsApp ke nomor orang tua yang dipilih?');">

                    <div class="mb-3">

                        <label class="form-label fw-semibold">
                            Pilih Penerima
                        </label>

                        <select
                            name="id_ortu"
                            class="form-select"
                            required
                        >

                            <option value="">
                                -- Pilih Orang Tua --
                            </option>

                            <?php while ($ortu = $resultOrtu->fetch_assoc()): ?>

                                <option value="<?= (int) $ortu['id_ortu']; ?>">

                                    <?= htmlspecialchars($ortu['nama_ortu']); ?>
                                    -
                                    <?= htmlspecialchars($ortu['no_hp'] ?? 'Nomor kosong'); ?>

                                </option>

                            <?php endwhile; ?>

                        </select>

                    </div>

                    <button
                        type="submit"
                        class="btn btn-success btn-lg w-100"
                    >

                        <i class="bi bi-send me-2"></i>
                        Kirim Pesan Uji

                    </button>

                </form>

                <div class="alert alert-warning small mt-3 mb-0">

                    <i class="bi bi-exclamation-triangle me-1"></i>

                    Pesan ini benar-benar dikirim ke nomor penerima.
                    Pastikan penerima sudah memberikan izin untuk pengujian.

                </div>

            </div>

            <a href="riwayat_whatsapp.php"
               class="btn btn-light w-100 mt-3">

                <i class="bi bi-clock-history me-2"></i>
                Lihat Riwayat WhatsApp

            </a>

        </div>

    </div>

</div>

</body>
</html>
