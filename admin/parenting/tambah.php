
<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

include '../../config/auth.php';
include '../../config/database.php';

if (empty($_SESSION['csrf_parenting'])) {
    $_SESSION['csrf_parenting'] = bin2hex(random_bytes(32));
}

include '../../templates/header.php';

?>

<?php include '../../templates/navbar.php'; ?>

<div class="d-flex">

    <?php include '../../templates/sidebar_admin.php'; ?>

    <div class="content">

        <div class="card shadow border-0">

            <div class="card-body">

                <h3 class="mb-4">Tambah Parenting</h3>

                <form action="proses_tambah.php"
                      method="POST"
                      enctype="multipart/form-data">

                    <!-- CSRF Token -->
                    <input type="hidden"
                           name="csrf_token"
                           value="<?= htmlspecialchars($_SESSION['csrf_parenting'], ENT_QUOTES, 'UTF-8') ?>">

                    <!-- Judul -->
                    <div class="mb-3">
                        <label for="judul" class="form-label">Judul</label>
                        <input type="text"
                               name="judul"
                               id="judul"
                               class="form-control"
                               required>
                    </div>

                    <!-- Isi Parenting -->
                    <div class="mb-3">
                        <label for="deskripsi" class="form-label">Isi Parenting</label>
                        <textarea name="deskripsi"
                                  id="deskripsi"
                                  rows="6"
                                  class="form-control"
                                  required></textarea>
                    </div>

                    <!-- Nama Penulis -->
                    <div class="mb-3">
                        <label for="nama_penulis" class="form-label">Nama Penulis</label>
                        <input type="text"
                               name="nama_penulis"
                               id="nama_penulis"
                               class="form-control"
                               placeholder="Masukkan nama penulis"
                               required>
                    </div>

                    <!-- Kategori -->
                    <div class="mb-3">
                        <label for="kategori" class="form-label">Kategori</label>
                        <select name="kategori"
                                id="kategori"
                                class="form-control"
                                required>
                            <option value="">-- Pilih Kategori --</option>
                            <option value="Pendidikan">Pendidikan</option>
                            <option value="Psikologi">Psikologi</option>
                            <option value="Kesehatan">Kesehatan</option>
                            <option value="Aktivitas">Aktivitas</option>
                            <option value="Teknologi">Teknologi</option>
                        </select>
                    </div>

                    <!-- Sumber Link -->
                    <div class="mb-3">
                        <label for="sumber_link" class="form-label">Sumber Link</label>
                        <input type="url"
                               name="sumber_link"
                               id="sumber_link"
                               class="form-control"
                               placeholder="https://...">
                    </div>

                    <!-- Tanggal Posting -->
                    <div class="mb-3">
                        <label for="tanggal_post" class="form-label">Tanggal Posting</label>
                        <input type="date"
                               name="tanggal_post"
                               id="tanggal_post"
                               class="form-control"
                               required>
                    </div>

                    <!-- Gambar -->
                    <div class="mb-3">
                        <label for="foto" class="form-label">Gambar</label>
                        <input type="file"
                               name="foto"
                               id="foto"
                               class="form-control"
                               accept="image/*">
                    </div>

                    <!-- Status -->
                    <div class="mb-3">
                        <label for="status" class="form-label">Status</label>
                        <select name="status"
                                id="status"
                                class="form-control"
                                required>
                            <option value="draft">Draft</option>
                            <option value="published">Published</option>
                            <option value="archived">Archived</option>
                        </select>
                    </div>

                    <!-- Tombol -->
                    <button type="submit" class="btn btn-primary">
                        Simpan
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
