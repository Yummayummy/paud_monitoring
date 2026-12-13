<?php
// File ini WAJIB di-include setelah auth.php di setiap halaman orang tua
// yang menampilkan/mengubah data terkait anak.

$id_user = $_SESSION['id_user'];

$stmt = mysqli_prepare($conn, "SELECT * FROM orang_tua WHERE id_user = ?");
mysqli_stmt_bind_param($stmt, "i", $id_user);
mysqli_stmt_execute($stmt);
$ortu = mysqli_stmt_get_result($stmt)->fetch_assoc();

// Kalau akun ini tidak terhubung ke data orang_tua manapun, tolak akses
if (!$ortu) {
    session_destroy();
    echo "<script>
            alert('Akun Anda belum terhubung dengan data orang tua. Hubungi admin.');
            window.location='../../auth/login.php';
          </script>";
    exit;
}

$id_ortu = $ortu['id_ortu'];

// Ambil semua anak milik orang tua ini (bisa lebih dari satu)
$stmt = mysqli_prepare($conn, "SELECT * FROM siswa WHERE id_ortu = ?");
mysqli_stmt_bind_param($stmt, "i", $id_ortu);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

$daftar_anak = [];
while ($row = mysqli_fetch_assoc($result)) {
    $daftar_anak[] = $row;
}

if (count($daftar_anak) === 0) {
    // Orang tua terdaftar tapi belum ada data siswa yang ditautkan
    $anak_ids = [];
} else {
    $anak_ids = array_column($daftar_anak, 'id_siswa');
}
?>