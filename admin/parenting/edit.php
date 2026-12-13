<?php

include '../../config/auth.php';
include '../../config/database.php';

$id = $_GET['id'] ?? null;

if (!$id) {
    header('Location: index.php');
    exit;
}

$stmt = mysqli_prepare($conn, "SELECT * FROM parenting WHERE id_parenting = ?");
mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$data = mysqli_fetch_assoc($result);

if (!$data) {
    echo "<script>
            alert('Data parenting tidak ditemukan');
            window.location='index.php';
          </script>";
    exit;
}

include '../../templates/header.php';

?>

<?php include '../../templates/navbar.php'; ?>

<div class="d-flex">

<?php include '../../templates/sidebar_admin.php'; ?>

<div class="content">

<div class="card shadow border-0">

<div class="card-body">

<h3 class="mb-4">Edit Parenting</h3>

<form action="proses_edit.php"
      method="POST"
      enctype="multipart/form-data">

<input type="hidden" name="id_parenting" value="<?= $data['id_parenting']; ?>">

<div class="mb-3">
<label>Judul</label>
<input type="text"
       name="judul"
       class="form-control"
       value="<?= htmlspecialchars($data['judul']); ?>"
       required>
</div>

<div class="mb-3">
<label>Isi Parenting</label>
<textarea name="deskripsi"
          rows="6"
          class="form-control"
          required><?= htmlspecialchars($data['deskripsi']); ?></textarea>
</div>

<div class="mb-3">
<label>Nama Penulis</label>
<input type="text"
       name="nama_penulis"
       class="form-control"
       value="<?= htmlspecialchars($data['nama_penulis']); ?>"
       required>
</div>

<div class="mb-3">
<label>Kategori</label>
<select name="kategori" class="form-control" required>
    <option value="">-- Pilih Kategori --</option>
    <option value="Pendidikan">Pendidikan</option>
    <option value="Psikologi">Psikologi</option>
    <option value="Kesehatan">Kesehatan</option>
    <option value="Aktivitas">Aktivitas</option>
    <option value="Teknologi">Teknologi</option>
</select>
</div>

<div class="mb-3">
<label>Sumber Link</label>
<input type="url"
       name="sumber_link"
       class="form-control"
       placeholder="https://..."
       value="<?= htmlspecialchars($data['sumber_link']); ?>">
</div>

<div class="mb-3">
<label>Tanggal Posting</label>
<input type="date"
       name="tanggal_post"
       class="form-control"
       value="<?= htmlspecialchars($data['tanggal_post']); ?>"
       required>
</div>

<div class="mb-3">
<label>Gambar Saat Ini</label>
<br>

<?php if (!empty($data['foto'])) : ?>
<img src="../../uploads/parenting/<?= htmlspecialchars($data['foto']); ?>"
     alt="Gambar saat ini"
     style="width:180px; height:120px; object-fit:cover; border-radius:10px; margin-bottom:10px;">
<?php else : ?>
<p class="text-muted">Belum ada gambar</p>
<?php endif; ?>

</div>

<div class="mb-3">
<label>Ganti Gambar <small class="text-muted">(kosongkan jika tidak ingin mengganti)</small></label>
<input type="file"
       name="foto"
       class="form-control"
       accept="image/*">
</div>

<div class="mb-3">
<label>Status</label>
<select name="status" class="form-control" required>
    <option value="draft">Draft</option>
    <option value="published">Published</option>
    <option value="archived">Archived</option>
</select>
</div>

<button type="submit" class="btn btn-primary">
    Simpan Perubahan
</button>

<a href="index.php" class="btn btn-secondary">
    Kembali
</a>

</form>

</div>

</div>

</div>

</div>

<?php include '../../templates/footer.php'; ?>