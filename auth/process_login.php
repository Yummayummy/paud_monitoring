<?php
session_start();
include '../config/database.php';

/* Hanya terima request POST */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: login.php");
    exit;
}

$username = trim($_POST['username'] ?? '');
$password = $_POST['password'] ?? '';

if ($username === '' || $password === '') {
    echo "<script>
            alert('Username dan password wajib diisi');
            window.location='login.php';
          </script>";
    exit;
}

/* Prepared statement supaya aman dari SQL injection */
$stmt = mysqli_prepare($conn, "SELECT * FROM users WHERE username = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, "s", $username);
mysqli_stmt_execute($stmt);
$hasil = mysqli_stmt_get_result($stmt);
$data  = mysqli_fetch_assoc($hasil);
mysqli_stmt_close($stmt);

if (!$data) {
    echo "<script>
            alert('Username tidak ditemukan');
            window.location='login.php';
          </script>";
    exit;
}

if (!password_verify($password, $data['password'])) {
    echo "<script>
            alert('Password salah');
            window.location='login.php';
          </script>";
    exit;
}

/* Login berhasil: buat session id baru (cegah session fixation) */
session_regenerate_id(true);

$_SESSION['login']    = true;
$_SESSION['id_user']  = $data['id_user'];
$_SESSION['username'] = $data['username'];
$_SESSION['role']     = $data['role'];

/* Nama yang ditampilkan di dashboard (default = username) */
$_SESSION['nama'] = $data['username'];

/* Untuk guru, ambil nama asli dari tabel guru.
   SESUAIKAN nama tabel & kolom: guru, id_user, nama_guru */
if ($data['role'] === 'guru') {
    try {
        $stmtG = mysqli_prepare($conn, "SELECT nama_guru FROM guru WHERE id_user = ? LIMIT 1");
        mysqli_stmt_bind_param($stmtG, "i", $data['id_user']);
        mysqli_stmt_execute($stmtG);
        $g = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtG));
        mysqli_stmt_close($stmtG);

        if (!empty($g['nama_guru'])) {
            $_SESSION['nama'] = $g['nama_guru'];
        }
    } catch (mysqli_sql_exception $e) {
        // Tabel/kolom berbeda: tetap pakai username
    }
}

/* Untuk orang tua, simpan id_ortu dan nama aslinya */
if ($data['role'] === 'orang_tua') {
    try {
        $stmtO = mysqli_prepare($conn, "SELECT id_ortu, nama_ortu FROM orang_tua WHERE id_user = ? LIMIT 1");
        mysqli_stmt_bind_param($stmtO, "i", $data['id_user']);
        mysqli_stmt_execute($stmtO);
        $o = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtO));
        mysqli_stmt_close($stmtO);

        if ($o) {
            $_SESSION['id_ortu'] = (int) $o['id_ortu'];
            if (!empty($o['nama_ortu'])) {
                $_SESSION['nama'] = $o['nama_ortu'];
            }
        }
    } catch (mysqli_sql_exception $e) {
        // Kolom berbeda: session id_ortu tidak terisi
    }
}

switch ($data['role']) {

    case 'admin':
        header("Location: ../admin/dashboard.php");
        break;

    case 'guru':
        header("Location: ../guru/dashboard.php");
        break;

    case 'orang_tua':
        header("Location: ../orangtua/dashboard.php");
        break;

    default:
        session_destroy();
        echo "Role tidak dikenali.";
        exit;
}

exit;