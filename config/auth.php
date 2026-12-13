<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* ==========================================================
   PETA FOLDER -> ROLE
   Halaman di /guru/...      hanya boleh role "guru"
   Halaman di /admin/...     hanya boleh role "admin"
   Halaman di /orangtua/...  hanya boleh role "orang_tua"
========================================================== */

$peta_folder = [
    'guru'     => 'guru',
    'admin'    => 'admin',
    'orangtua' => 'orang_tua',
];

$peta_dashboard = [
    'guru'      => '/guru/dashboard.php',
    'admin'     => '/admin/dashboard.php',
    'orang_tua' => '/orangtua/dashboard.php',
];

/* Cari folder role pada URL & tentukan base URL aplikasi,
   supaya redirect benar meskipun halaman berada di subfolder
   (contoh: /guru/absensi/index.php) */

$script     = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$base_url   = '';
$role_wajib = null;

/* Ambil folder role yang muncul PALING AWAL di URL.
   Contoh: /paud/admin/guru/index.php mengandung "admin" dan "guru",
   yang berlaku adalah "admin" karena posisinya lebih awal. */

$posisi_terdekat = null;

foreach ($peta_folder as $folder => $role) {
    $pos = strpos($script, '/' . $folder . '/');

    if ($pos !== false && ($posisi_terdekat === null || $pos < $posisi_terdekat)) {
        $posisi_terdekat = $pos;
        $base_url        = substr($script, 0, $pos);
        $role_wajib      = $role;
    }
}

$url_login = $base_url . '/auth/login.php';


/* ==========================================================
   1. HARUS SUDAH LOGIN
========================================================== */

if (!isset($_SESSION['login'])) {
    header('Location: ' . $url_login);
    exit;
}


/* ==========================================================
   2. ROLE HARUS SESUAI FOLDER
========================================================== */

$role_user = $_SESSION['role'] ?? '';

if ($role_wajib !== null && $role_user !== $role_wajib) {

    if (isset($peta_dashboard[$role_user])) {
        /* Kirim ke dashboard miliknya sendiri */
        header('Location: ' . $base_url . $peta_dashboard[$role_user]);
    } else {
        /* Role tidak dikenali: paksa login ulang */
        session_destroy();
        header('Location: ' . $url_login);
    }
    exit;
}
?>