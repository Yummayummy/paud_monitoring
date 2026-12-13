<?php
/**
 * ==========================================================
 * HELPER UPLOAD BANYAK FOTO KEGIATAN (PHP native)
 * ----------------------------------------------------------
 * Simpan file ini di folder yang sama dengan tambah.php,
 * edit.php, dan hapus.php, lalu panggil dengan:
 *
 *     include 'upload_foto.php';
 *     $folder = __DIR__ . '/../../uploads/kegiatan/';
 *
 * Tabel yang dibutuhkan:
 *     kegiatan_foto (id_foto, id_kegiatan, nama_file)
 * ==========================================================
 */

const FOTO_MAKS_FILE   = 10;        // maksimal foto per sekali upload
const FOTO_MAKS_UKURAN = 2097152;   // 2 MB per foto


/**
 * Simpan semua foto dari <input type="file" name="foto[]" multiple>
 *
 * @return array ['tersimpan' => jumlah berhasil, 'gagal' => [pesan, ...]]
 */
function simpan_foto_kegiatan($conn, $id_kegiatan, $folder, $namaInput = 'foto')
{
    $hasil = ['tersimpan' => 0, 'gagal' => []];

    if (empty($_FILES[$namaInput]['name']) || !is_array($_FILES[$namaInput]['name'])) {
        return $hasil;
    }

    if (!is_dir($folder)) {
        mkdir($folder, 0755, true);
    }

    // Hanya format gambar yang diizinkan (dicek dari isi file, bukan nama)
    $izin  = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $finfo = new finfo(FILEINFO_MIME_TYPE);

    $id_kegiatan = (int) $id_kegiatan;

    $stmt = mysqli_prepare($conn, "
        INSERT INTO kegiatan_foto (id_kegiatan, nama_file)
        VALUES (?, ?)
    ");

    $jumlah = count($_FILES[$namaInput]['name']);

    for ($i = 0; $i < $jumlah; $i++) {

        $asli  = $_FILES[$namaInput]['name'][$i];
        $error = $_FILES[$namaInput]['error'][$i];
        $tmp   = $_FILES[$namaInput]['tmp_name'][$i];
        $ukuran = $_FILES[$namaInput]['size'][$i];

        if ($error === UPLOAD_ERR_NO_FILE) {
            continue;
        }

        if ($hasil['tersimpan'] >= FOTO_MAKS_FILE) {
            $hasil['gagal'][] = $asli . ': melebihi batas ' . FOTO_MAKS_FILE . ' foto';
            continue;
        }

        if ($error !== UPLOAD_ERR_OK) {
            $hasil['gagal'][] = $asli . ': gagal diunggah';
            continue;
        }

        if ($ukuran > FOTO_MAKS_UKURAN) {
            $hasil['gagal'][] = $asli . ': ukuran lebih dari 2 MB';
            continue;
        }

        $mime = $finfo->file($tmp);

        if (!isset($izin[$mime])) {
            $hasil['gagal'][] = $asli . ': format harus JPG, PNG, atau WEBP';
            continue;
        }

        // Nama acak supaya tidak bentrok dan tidak bisa ditebak
        $namaBaru = 'kgt_' . $id_kegiatan . '_' . bin2hex(random_bytes(6)) . '.' . $izin[$mime];

        if (!move_uploaded_file($tmp, rtrim($folder, '/\\') . '/' . $namaBaru)) {
            $hasil['gagal'][] = $asli . ': tidak bisa disimpan di server';
            continue;
        }

        mysqli_stmt_bind_param($stmt, "is", $id_kegiatan, $namaBaru);
        mysqli_stmt_execute($stmt);
        $hasil['tersimpan']++;
    }

    mysqli_stmt_close($stmt);

    return $hasil;
}


/**
 * Hapus satu foto (file + baris database) milik kegiatan tertentu
 */
function hapus_foto_kegiatan($conn, $id_foto, $id_kegiatan, $folder)
{
    $id_foto     = (int) $id_foto;
    $id_kegiatan = (int) $id_kegiatan;

    $stmt = mysqli_prepare($conn, "
        SELECT nama_file FROM kegiatan_foto
        WHERE id_foto = ? AND id_kegiatan = ?
    ");
    mysqli_stmt_bind_param($stmt, "ii", $id_foto, $id_kegiatan);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$row) {
        return false;
    }

    $path = rtrim($folder, '/\\') . '/' . basename($row['nama_file']);
    if (is_file($path)) {
        unlink($path);
    }

    $del = mysqli_prepare($conn, "DELETE FROM kegiatan_foto WHERE id_foto = ?");
    mysqli_stmt_bind_param($del, "i", $id_foto);
    mysqli_stmt_execute($del);
    mysqli_stmt_close($del);

    return true;
}


/**
 * Hapus semua foto sebuah kegiatan (dipakai di hapus.php)
 */
function hapus_semua_foto_kegiatan($conn, $id_kegiatan, $folder)
{
    $id_kegiatan = (int) $id_kegiatan;

    $stmt = mysqli_prepare($conn, "SELECT nama_file FROM kegiatan_foto WHERE id_kegiatan = ?");
    mysqli_stmt_bind_param($stmt, "i", $id_kegiatan);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);

    while ($row = mysqli_fetch_assoc($res)) {
        $path = rtrim($folder, '/\\') . '/' . basename($row['nama_file']);
        if (is_file($path)) {
            unlink($path);
        }
    }
    mysqli_stmt_close($stmt);

    $del = mysqli_prepare($conn, "DELETE FROM kegiatan_foto WHERE id_kegiatan = ?");
    mysqli_stmt_bind_param($del, "i", $id_kegiatan);
    mysqli_stmt_execute($del);
    mysqli_stmt_close($del);
}