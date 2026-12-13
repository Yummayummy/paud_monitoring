<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

include '../../config/auth.php';
include '../../config/database.php';

if (empty($_SESSION['csrf_kegiatan'])) {
    $_SESSION['csrf_kegiatan'] = bin2hex(random_bytes(32));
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
Tambah Kegiatan Pembelajaran
</h3>

<form action="proses_tambah.php"
      method="POST"
      enctype="multipart/form-data">

      <input type="hidden" name="csrf_token"
       value="<?= htmlspecialchars($_SESSION['csrf_kegiatan'], ENT_QUOTES, 'UTF-8') ?>">

<div class="mb-3">

<label class="form-label">
Tanggal
</label>

<input
type="date"
name="tanggal"
class="form-control"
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
placeholder="Masukkan tema pembelajaran"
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
placeholder="Tuliskan kegiatan pembelajaran..."
required></textarea>

</div>

<div class="mb-3">

<label class="form-label">
Foto Kegiatan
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
Foto pertama akan menjadi foto utama.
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

Simpan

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

        var wrap = document.createElement('div');
        wrap.style.cssText = 'position:relative;';

        var img = document.createElement('img');
        img.src = URL.createObjectURL(file);
        img.style.cssText = 'width:130px;height:95px;object-fit:cover;border-radius:10px;box-shadow:0 0 8px rgba(0,0,0,.2);';

        wrap.appendChild(img);

        if (i === 0) {
            var tag = document.createElement('span');
            tag.textContent = 'Utama';
            tag.style.cssText = 'position:absolute;left:6px;top:6px;background:#2563eb;color:#fff;font-size:11px;font-weight:700;padding:2px 8px;border-radius:999px;';
            wrap.appendChild(tag);
        }

        box.appendChild(wrap);
    }
}

</script>

<?php include '../../templates/footer.php'; ?>