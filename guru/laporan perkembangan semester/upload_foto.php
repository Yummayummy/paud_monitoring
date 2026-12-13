<?php
/**
 * Helper upload dan pengelolaan foto per aspek pada laporan perkembangan semester.
 */

const SEM_FOTO_MAKS_FILE   = 10;       // maksimal foto per aspek sekali upload
const SEM_FOTO_MAKS_UKURAN = 2097152;  // 2 MB per foto

/**
 * Ambil seluruh foto semester satu siswa, dikelompokkan per aspek.
 *
 * @return array<string, array<int, array{id_foto:int, nama_file:string}>>
 */
function ambil_foto_semester($conn, int $idSiswa, string $semester, int $tahun): array
{
    $hasil = [];

    $stmt = mysqli_prepare(
        $conn,
        "SELECT id_foto, aspek_perkembangan, nama_file
         FROM laporan_semester_foto
         WHERE id_siswa = ? AND semester = ? AND tahun = ?
         ORDER BY id_foto ASC"
    );
    mysqli_stmt_bind_param($stmt, 'isi', $idSiswa, $semester, $tahun);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);

    while ($row = mysqli_fetch_assoc($res)) {
        $kunci = strtolower(trim((string) $row['aspek_perkembangan']));
        $hasil[$kunci][] = [
            'id_foto'   => (int) $row['id_foto'],
            'nama_file' => (string) $row['nama_file'],
        ];
    }

    mysqli_stmt_close($stmt);

    return $hasil;
}

/**
 * Ambil jumlah foto semester per siswa untuk halaman ringkasan kelas.
 *
 * @return array<int, int>
 */
function ambil_jumlah_foto_semester_semua($conn, string $semester, int $tahun): array
{
    $hasil = [];

    $stmt = mysqli_prepare(
        $conn,
        "SELECT id_siswa, COUNT(*) AS total
         FROM laporan_semester_foto
         WHERE semester = ? AND tahun = ?
         GROUP BY id_siswa"
    );
    mysqli_stmt_bind_param($stmt, 'si', $semester, $tahun);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);

    while ($row = mysqli_fetch_assoc($res)) {
        $hasil[(int) $row['id_siswa']] = (int) $row['total'];
    }

    mysqli_stmt_close($stmt);

    return $hasil;
}

/**
 * Simpan foto yang diunggah dari <input type="file" name="foto[slug][]" multiple>.
 *
 * @return array{tersimpan:int, gagal:array<int, string>}
 */
function simpan_foto_aspek_semester(
    $conn,
    int $idSiswa,
    string $semester,
    int $tahun,
    string $aspek,
    string $slug,
    string $folder,
    string $namaInput = 'foto'
): array {
    $hasil = ['tersimpan' => 0, 'gagal' => []];

    if (
        empty($_FILES[$namaInput]['name'][$slug]) ||
        !is_array($_FILES[$namaInput]['name'][$slug])
    ) {
        return $hasil;
    }

    if (!is_dir($folder)) {
        mkdir($folder, 0755, true);
    }

    $izin  = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $finfo = new finfo(FILEINFO_MIME_TYPE);

    $stmt = mysqli_prepare(
        $conn,
        "INSERT INTO laporan_semester_foto (id_siswa, semester, tahun, aspek_perkembangan, nama_file)
         VALUES (?, ?, ?, ?, ?)"
    );

    $jumlah = count($_FILES[$namaInput]['name'][$slug]);

    for ($i = 0; $i < $jumlah; $i++) {
        $asli   = (string) ($_FILES[$namaInput]['name'][$slug][$i] ?? '');
        $error  = (int) ($_FILES[$namaInput]['error'][$slug][$i] ?? UPLOAD_ERR_NO_FILE);
        $tmp    = (string) ($_FILES[$namaInput]['tmp_name'][$slug][$i] ?? '');
        $ukuran = (int) ($_FILES[$namaInput]['size'][$slug][$i] ?? 0);

        if ($error === UPLOAD_ERR_NO_FILE) {
            continue;
        }

        if ($hasil['tersimpan'] >= SEM_FOTO_MAKS_FILE) {
            $hasil['gagal'][] = $asli . ': melebihi batas ' . SEM_FOTO_MAKS_FILE . ' foto per aspek';
            continue;
        }

        if ($error !== UPLOAD_ERR_OK) {
            $hasil['gagal'][] = $asli . ': gagal diunggah';
            continue;
        }

        if ($ukuran > SEM_FOTO_MAKS_UKURAN) {
            $hasil['gagal'][] = $asli . ': ukuran lebih dari 2 MB';
            continue;
        }

        $mime = $finfo->file($tmp);

        if (!isset($izin[$mime])) {
            $hasil['gagal'][] = $asli . ': format harus JPG, PNG, atau WEBP';
            continue;
        }

        $namaBaru = 'sem_' . $idSiswa . '_' . $slug . '_' . bin2hex(random_bytes(6)) . '.' . $izin[$mime];
        $tujuan   = rtrim($folder, '/\\') . '/' . $namaBaru;

        if (!move_uploaded_file($tmp, $tujuan)) {
            $hasil['gagal'][] = $asli . ': tidak bisa disimpan di server';
            continue;
        }

        try {
            mysqli_stmt_bind_param($stmt, 'isiss', $idSiswa, $semester, $tahun, $aspek, $namaBaru);
            mysqli_stmt_execute($stmt);
            $hasil['tersimpan']++;
        } catch (Throwable $e) {
            if (is_file($tujuan)) {
                unlink($tujuan);
            }
            $hasil['gagal'][] = $asli . ': gagal mencatat foto di database';
        }
    }

    mysqli_stmt_close($stmt);

    return $hasil;
}

/**
 * Hapus satu foto milik siswa pada semester dan tahun tertentu.
 */
function hapus_foto_aspek_semester(
    $conn,
    int $idFoto,
    int $idSiswa,
    string $semester,
    int $tahun,
    string $folder
): bool {
    $stmt = mysqli_prepare(
        $conn,
        "SELECT nama_file
         FROM laporan_semester_foto
         WHERE id_foto = ? AND id_siswa = ? AND semester = ? AND tahun = ?
         LIMIT 1"
    );
    mysqli_stmt_bind_param($stmt, 'iisi', $idFoto, $idSiswa, $semester, $tahun);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$row) {
        return false;
    }

    $del = mysqli_prepare(
        $conn,
        "DELETE FROM laporan_semester_foto
         WHERE id_foto = ? AND id_siswa = ? AND semester = ? AND tahun = ?"
    );
    mysqli_stmt_bind_param($del, 'iisi', $idFoto, $idSiswa, $semester, $tahun);
    mysqli_stmt_execute($del);
    mysqli_stmt_close($del);

    $path = rtrim($folder, '/\\') . '/' . basename((string) $row['nama_file']);
    if (is_file($path)) {
        unlink($path);
    }

    return true;
}
