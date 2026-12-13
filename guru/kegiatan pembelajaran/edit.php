<?php

include '../../config/auth.php';
include '../../config/database.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/* ==========================================================
   VALIDASI ID & KEPEMILIKAN
   (guru hanya boleh mengedit kegiatan miliknya sendiri)
========================================================== */

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);

if ($id === false || $id === null || $id < 1) {
    header('Location: index.php');
    exit;
}

$id_user = (int) $_SESSION['id_user'];

$stmtGuru = mysqli_prepare($conn, "SELECT id_guru FROM guru WHERE id_user = ? LIMIT 1");
mysqli_stmt_bind_param($stmtGuru, "i", $id_user);
mysqli_stmt_execute($stmtGuru);
$guru = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtGuru));
mysqli_stmt_close($stmtGuru);

$id_guru = (int) ($guru['id_guru'] ?? 0);

$stmt = mysqli_prepare($conn, "
    SELECT * FROM kegiatan_pembelajaran
    WHERE id_kegiatan = ? AND id_guru = ?
    LIMIT 1
");
mysqli_stmt_bind_param($stmt, "ii", $id, $id_guru);
mysqli_stmt_execute($stmt);
$kegiatan = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$kegiatan) {
    header('Location: index.php');
    exit;
}

/* ==========================================================
   FOTO KEGIATAN
========================================================== */

function ambil_foto($conn, $id)
{
    $daftar = [];
    $st = mysqli_prepare($conn, "
        SELECT id_foto, nama_file FROM kegiatan_foto
        WHERE id_kegiatan = ? ORDER BY id_foto ASC
    ");
    mysqli_stmt_bind_param($st, "i", $id);
    mysqli_stmt_execute($st);
    $res = mysqli_stmt_get_result($st);
    while ($r = mysqli_fetch_assoc($res)) {
        $daftar[] = $r;
    }
    mysqli_stmt_close($st);
    return $daftar;
}

$daftarFoto = ambil_foto($conn, $id);

/* Data lama: foto yang tersimpan di kolom "foto" dipindahkan ke
   tabel kegiatan_foto agar bisa dikelola bersama foto lainnya. */
if (count($daftarFoto) === 0 && !empty($kegiatan['foto'])) {
    $ins = mysqli_prepare($conn, "INSERT INTO kegiatan_foto (id_kegiatan, nama_file) VALUES (?, ?)");
    mysqli_stmt_bind_param($ins, "is", $id, $kegiatan['foto']);
    mysqli_stmt_execute($ins);
    mysqli_stmt_close($ins);

    $daftarFoto = ambil_foto($conn, $id);
}

include '../../templates/header.php';

?>

<?php include '../../templates/navbar.php'; ?>

<div class="d-flex">

<?php include '../sidebar_guru.php'; ?>

<div class="content">

<div class="card shadow border-0">

<div class="card-body">

<h3 class="mb-4">
Edit Kegiatan Pembelajaran
</h3>

<form action="proses_edit.php"
      method="POST"
      enctype="multipart/form-data">

<input type="hidden" name="id_kegiatan" value="<?= (int) $kegiatan['id_kegiatan']; ?>">

<div class="mb-3">

<label class="form-label">
Tanggal
</label>

<input
type="date"
name="tanggal"
class="form-control"
value="<?= htmlspecialchars($kegiatan['tanggal']); ?>"
required>

</div>

<div class="mb-3">

<label class="form-label">
Tema Pembelajaran
</label>

<input
type="text"
name="tema"
class="form-control"
value="<?= htmlspecialchars($kegiatan['tema']); ?>"
required>

</div>

<div class="mb-3">

<label class="form-label">
Deskripsi
</label>

<textarea
name="deskripsi"
rows="6"
class="form-control"
required><?= htmlspecialchars($kegiatan['deskripsi']); ?></textarea>

</div>

<div class="mb-3">

<label class="form-label">
Foto Saat Ini
</label>

<?php if (count($daftarFoto) > 0) { ?>

<div style="display:flex;flex-wrap:wrap;gap:12px;">

<?php foreach ($daftarFoto as $no => $f) { ?>

<label style="position:relative;text-align:center;cursor:pointer;">

<img
src="../../uploads/kegiatan/<?= htmlspecialchars($f['nama_file']); ?>"
style="width:130px;height:95px;object-fit:cover;border-radius:10px;box-shadow:0 0 8px rgba(0,0,0,.2);">

<?php if ($no === 0) { ?>
<span style="position:absolute;left:6px;top:6px;background:#2563eb;color:#fff;font-size:11px;font-weight:700;padding:2px 8px;border-radius:999px;">Utama</span>
<?php } ?>

<span style="display:block;margin-top:4px;font-size:13px;">
<input type="checkbox" name="hapus_foto[]" value="<?= (int) $f['id_foto']; ?>">
Hapus
</span>

</label>

<?php } ?>

</div>

<small class="text-secondary">
Centang "Hapus" pada foto yang ingin dibuang. Foto pertama menjadi foto utama.
</small>

<?php } else { ?>

<div class="text-secondary">Belum ada foto.</div>

<?php } ?>

</div>

<div class="mb-3">

<label class="form-label">
Tambah Foto Baru
</label>

<input
type="file"
name="foto[]"
class="form-control"
accept="image/jpeg,image/png,image/webp"
multiple
onchange="previewImages(event)">

<small class="text-secondary">
Bisa memilih beberapa foto sekaligus (maksimal 10 foto, masing-masing maksimal 2 MB).
</small>

</div>

<div class="mb-3">

<div
id="preview"
style="display:flex;flex-wrap:wrap;gap:10px;">
</div>

</div>

<button
type="submit"
class="btn btn-primary">

<i class="bi bi-save"></i>

Simpan Perubahan

</button>

<a
href="index.php"
class="btn btn-secondary">

Kembali

</a>

</form>

</div>

</div>

</div>

</div>

<script>

var MAKS_FOTO   = 10;
var MAKS_UKURAN = 2 * 1024 * 1024; // 2 MB

function previewImages(event){

    var input = event.target;
    var box   = document.getElementById('preview');

    box.innerHTML = '';

    if (input.files.length > MAKS_FOTO) {
        alert('Maksimal ' + MAKS_FOTO + ' foto sekali upload.');
        input.value = '';
        return;
    }

    for (var i = 0; i < input.files.length; i++) {

        var file = input.files[i];

        if (file.size > MAKS_UKURAN) {
            alert('Foto "' + file.name + '" lebih dari 2 MB. Pilih foto yang lebih kecil.');
            input.value = '';
            box.innerHTML = '';
            return;
        }

        var img = document.createElement('img');
        img.src = URL.createObjectURL(file);
        img.style.cssText = 'width:130px;height:95px;object-fit:cover;border-radius:10px;box-shadow:0 0 8px rgba(0,0,0,.2);';

        box.appendChild(img);
    }
}

</script>

<?php include '../../templates/footer.php'; ?>