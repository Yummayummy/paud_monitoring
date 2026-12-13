<?php

include '../../config/auth.php';
include '../../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_kegiatan'])) {
    $_SESSION['csrf_kegiatan'] = bin2hex(random_bytes(32));
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

date_default_timezone_set('Asia/Jakarta');

// Ambil data guru berdasarkan user login
$id_user = (int) $_SESSION['id_user'];

$guru = mysqli_fetch_assoc(mysqli_query($conn,"
SELECT *
FROM guru
WHERE id_user='$id_user'
"));

$id_guru   = (int) ($guru['id_guru'] ?? 0);
$namaGuru  = $guru['nama_guru'] ?? ($guru['nama'] ?? ($_SESSION['nama'] ?? ($_SESSION['username'] ?? 'Guru')));

// Pencarian
$cari = "";
if(isset($_GET['cari'])){
    $cari = trim($_GET['cari']);
}
$cariSql = mysqli_real_escape_string($conn, $cari);

// Filter Bulan
$bulan = 0;
if(isset($_GET['bulan']) && $_GET['bulan'] !== ''){
    $bulan = (int) $_GET['bulan'];
    if($bulan < 1 || $bulan > 12){ $bulan = 0; }
}

// Filter Kategori (hanya dipakai jika tabel punya kolom kategori)
$daftarKategori = [
    'seni'     => ['Seni',     'bi-palette',       '#2563eb', '#faf6e9'],
    'motorik'  => ['Motorik',  'bi-person-walking','#ea580c', '#fccbb0'],
    'kognitif' => ['Kognitif', 'bi-puzzle',        '#16a34a', '#f6e8cf'],
    'bahasa'   => ['Bahasa',   'bi-translate',     '#7c3aed', '#e9e3fa'],
];

$kolomKategori = '';
$daftarKolom   = [];
$qKolom = mysqli_query($conn, "SHOW COLUMNS FROM kegiatan_pembelajaran");
while($k = mysqli_fetch_assoc($qKolom)){
    $daftarKolom[] = strtolower($k['Field']);
}
foreach(['kategori','aspek','aspek_perkembangan','bidang'] as $kandidat){
    if(in_array($kandidat, $daftarKolom)){
        $kolomKategori = $kandidat;
        break;
    }
}

$kategori = '';
if(isset($_GET['kategori']) && isset($daftarKategori[strtolower($_GET['kategori'])])){
    $kategori = strtolower($_GET['kategori']);
}

// Tombol "Tampilkan Lebih Banyak Momen"
$per   = 5;
$limit = isset($_GET['limit']) ? max($per, (int) $_GET['limit']) : $per;
$limit = min($limit, 200);

$sql = "
SELECT *
FROM kegiatan_pembelajaran
WHERE id_guru='$id_guru'
";

if($cari!=""){
    $sql .= " AND tema LIKE '%$cariSql%'";
}

if($bulan>0){
    $sql .= " AND MONTH(tanggal)='$bulan'";
}

if($kategori!="" && $kolomKategori!=""){
    $sql .= " AND LOWER($kolomKategori)='$kategori'";
}

// Ambil 1 data lebih banyak untuk mengetahui apakah masih ada data lagi
$sql .= " ORDER BY tanggal DESC LIMIT " . ($limit + 1);

$query = mysqli_query($conn,$sql);

$daftarKegiatan = [];
while($row = mysqli_fetch_assoc($query)){
    $daftarKegiatan[] = $row;
}

$adaLagi = count($daftarKegiatan) > $limit;
if($adaLagi){
    array_pop($daftarKegiatan);
}

// Nama bulan singkat (Indonesia)
$bulanSingkat = [
    1=>'Jan', 2=>'Feb', 3=>'Mar', 4=>'Apr', 5=>'Mei', 6=>'Jun',
    7=>'Jul', 8=>'Agu', 9=>'Sep', 10=>'Okt', 11=>'Nov', 12=>'Des'
];
$bulanPanjang = [
    1=>'Januari', 2=>'Februari', 3=>'Maret', 4=>'April', 5=>'Mei', 6=>'Juni',
    7=>'Juli', 8=>'Agustus', 9=>'September', 10=>'Oktober', 11=>'November', 12=>'Desember'
];

// Buat URL dengan mempertahankan filter yang sedang aktif
function url_kegiatan($param)
{
    $param = array_filter($param, function($v){ return $v !== '' && $v !== 0; });
    return 'index.php' . (count($param) ? '?' . http_build_query($param) : '');
}

$paramAktif = ['cari' => $cari, 'bulan' => $bulan, 'kategori' => $kategori];

include '../../templates/header.php';

?>

<style>

.content{
    background:#f5f6fa;
    min-height:100vh;
    padding:18px 26px;
    min-width:0;
}

.judul-halaman h3{ font-weight:700; color:#1e2129; margin:0 0 2px; }
.judul-halaman small{ color:#6b7280; }

/* ---------- Pencarian ---------- */
.bar-cari{
    background:#fff;
    border-radius:14px;
    box-shadow:0 3px 10px rgba(0,0,0,.06);
    padding:10px 14px;
    margin-bottom:16px;
}

/* ---------- Chip kategori ---------- */
.chip-wrap{
    display:flex;
    flex-wrap:wrap;
    gap:10px;
    margin-bottom:18px;
}

.chip{
    display:inline-flex;
    align-items:center;
    gap:7px;
    padding:7px 18px;
    border-radius:999px;
    background:#fff;
    border:1px solid #e3e6ec;
    color:#1e2129;
    font-size:14px;
    font-weight:500;
    text-decoration:none;
}

.chip:hover{ background:#f1f5fb; color:#1e2129; }

.chip.aktif{
    background:#4d9be6;
    border-color:#4d9be6;
    color:#fff;
    font-weight:700;
}

.judul-momen{
    font-size:20px;
    font-weight:700;
    color:#1e2129;
    margin:0 0 14px;
}

/* ---------- Kartu momen (horizontal) ---------- */
.momen-card{
    display:flex;
    background:#fff;
    border-radius:22px;
    overflow:hidden;
    box-shadow:0 4px 16px rgba(0,0,0,.07);
    margin-bottom:18px;
}

.momen-foto{
    position:relative;
    flex:0 0 280px;
    min-height:190px;
    background:#e9ecef;
    display:flex;
    align-items:center;
    justify-content:center;
}

.momen-foto img{
    position:absolute;
    inset:0;
    width:100%;
    height:100%;
    object-fit:cover;
}

.momen-foto .ikon-kosong{ font-size:56px; color:rgba(0,0,0,.25); }

.badge-kategori{
    position:absolute;
    top:12px;
    left:12px;
    z-index:1;
    background:#fff;
    border-radius:999px;
    padding:4px 12px;
    font-size:11px;
    font-weight:800;
    letter-spacing:.06em;
    text-transform:uppercase;
    display:inline-flex;
    align-items:center;
    gap:6px;
}

.badge-jumlah{
    position:absolute;
    right:12px;
    bottom:12px;
    z-index:1;
    background:rgba(0,0,0,.65);
    color:#fff;
    border-radius:999px;
    padding:4px 12px;
    font-size:12px;
    font-weight:700;
}

.momen-isi{
    flex:1;
    min-width:0;
    padding:18px 24px;
    display:flex;
    flex-direction:column;
}

.momen-tanggal{
    font-size:13px;
    color:#8a92a6;
    margin-bottom:4px;
}

.momen-judul{
    font-size:20px;
    font-weight:700;
    color:#1e2129;
    margin:0 0 8px;
}

.momen-deskripsi{
    font-style:italic;
    color:#4b5563;
    font-size:14px;
    line-height:1.6;
    margin:0 0 12px;
}

.momen-bawah{
    margin-top:auto;
    padding-top:12px;
    border-top:1px solid #f0f1f4;
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:10px;
    flex-wrap:wrap;
}

.pengirim{
    display:flex;
    align-items:center;
    gap:10px;
}

.pengirim-ikon{
    width:38px;
    height:38px;
    border-radius:50%;
    background:#e0efff;
    color:#3b82f6;
    display:flex;
    align-items:center;
    justify-content:center;
    font-size:16px;
}

.pengirim small{ display:block; color:#8a92a6; font-size:11px; }
.pengirim strong{ font-size:13px; color:#1e2129; }

.aksi-momen{ display:flex; gap:8px; }

.btn-pil{
    display:inline-flex;
    align-items:center;
    gap:6px;
    padding:7px 18px;
    border-radius:999px;
    font-size:13px;
    font-weight:700;
    text-decoration:none;
    border:none;
}

.btn-edit{ background:#e8ecf3; color:#1e2129; }
.btn-edit:hover{ background:#dbe1ec; color:#1e2129; }
.btn-hapus{ background:#fee2e2; color:#b91c1c; }
.btn-hapus:hover{ background:#fecaca; color:#b91c1c; }

.btn-lagi-wrap{ text-align:center; margin:22px 0 10px; }

.btn-lagi{
    display:inline-block;
    background:#fff;
    color:#3b82f6;
    font-weight:700;
    font-size:14px;
    padding:11px 30px;
    border-radius:999px;
    box-shadow:0 3px 12px rgba(0,0,0,.1);
    text-decoration:none;
}

.btn-lagi:hover{ background:#f1f7ff; color:#2563eb; }

/* ---------- Popup konfirmasi hapus (tengah layar, merah) ---------- */
.modal-hapus{
    display:none;
    position:fixed;
    inset:0;
    z-index:2000;
    align-items:center;
    justify-content:center;
    padding:16px;
    background:rgba(17,24,39,.6);
}

.modal-hapus:target{ display:flex; }

.modal-latar{
    position:absolute;
    inset:0;
    cursor:default;
}

.modal-kotak{
    position:relative;
    width:100%;
    max-width:410px;
    background:#fff;
    border-radius:20px;
    border-top:6px solid #dc2626;
    padding:26px 28px 22px;
    text-align:center;
    box-shadow:0 20px 50px rgba(0,0,0,.35);
}

.modal-ikon{
    width:66px;
    height:66px;
    margin:0 auto 14px;
    border-radius:50%;
    background:#fee2e2;
    color:#dc2626;
    display:flex;
    align-items:center;
    justify-content:center;
    font-size:30px;
}

.modal-kotak h4{
    margin:0 0 8px;
    font-size:20px;
    font-weight:700;
    color:#b91c1c;
}

.modal-kotak p{
    margin:0 0 20px;
    font-size:14px;
    line-height:1.6;
    color:#4b5563;
}

.modal-aksi{
    display:flex;
    gap:10px;
    justify-content:center;
}

.btn-modal{
    flex:1;
    padding:10px 16px;
    border-radius:12px;
    font-size:14px;
    font-weight:700;
    text-decoration:none;
    text-align:center;
}

.btn-modal-batal{ background:#f1f3f6; color:#374151; }
.btn-modal-batal:hover{ background:#e5e7eb; color:#1e2129; }

.btn-modal-hapus{ background:#dc2626; color:#fff; }
.btn-modal-hapus:hover{ background:#b91c1c; color:#fff; }

@media(max-width:768px){
    .momen-card{ flex-direction:column; }
    .momen-foto{ flex:0 0 auto; height:200px; min-height:200px; }
}

</style>

<?php include '../../templates/navbar.php'; ?>

<div class="d-flex">

<?php include '../sidebar_guru.php'; ?>

<div class="content flex-grow-1">

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">

<div class="judul-halaman">

<h3>
Kegiatan Pembelajaran
</h3>

<small>
Kelola momen dan kegiatan pembelajaran anak di sekolah.
</small>

</div>

<a href="tambah.php" class="btn btn-primary">

<i class="bi bi-plus-circle"></i>

Tambah Kegiatan

</a>

</div>

<?php if ($flash): ?>
    <div class="alert alert-<?= htmlspecialchars($flash['type']); ?> alert-dismissible fade show">
        <?= htmlspecialchars($flash['msg']); ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<form method="GET" class="bar-cari">

<?php if($kategori!=""){ ?>
<input type="hidden" name="kategori" value="<?= htmlspecialchars($kategori) ?>">
<?php } ?>

<div class="row g-2">

<div class="col-md-6">

<input
type="text"
name="cari"
class="form-control"
placeholder="Cari Tema Kegiatan..."
value="<?= htmlspecialchars($cari) ?>">

</div>

<div class="col-md-4">

<select
name="bulan"
class="form-control">

<option value="">Semua Bulan</option>

<?php

for($i=1;$i<=12;$i++){

?>

<option value="<?= $i ?>"

<?= ($bulan==$i) ? "selected" : "" ?>>

<?= $bulanPanjang[$i] ?>

</option>

<?php } ?>

</select>

</div>

<div class="col-md-2">

<button class="btn btn-primary w-100">

Cari

</button>

</div>

</div>

</form>

<?php if($kolomKategori!=""){ ?>

<!-- FILTER KATEGORI -->
<div class="chip-wrap">

<a href="<?= htmlspecialchars(url_kegiatan(['cari'=>$cari,'bulan'=>$bulan])) ?>"
   class="chip <?= ($kategori=="") ? 'aktif' : '' ?>">
Semua
</a>

<?php foreach($daftarKategori as $kunci => $info){ ?>

<a href="<?= htmlspecialchars(url_kegiatan(['cari'=>$cari,'bulan'=>$bulan,'kategori'=>$kunci])) ?>"
   class="chip <?= ($kategori==$kunci) ? 'aktif' : '' ?>">
<?= $info[0] ?>
<i class="bi <?= $info[1] ?>"></i>
</a>

<?php } ?>

</div>

<?php } ?>

<h4 class="judul-momen">Momen Terbaru di Sekolah</h4>

<?php

if(count($daftarKegiatan)>0){

foreach($daftarKegiatan as $data){

    // Kategori & warna latar foto
    $kunciKat = '';
    if($kolomKategori!="" && !empty($data[$kolomKategori])){
        $kunciKat = strtolower(trim($data[$kolomKategori]));
    }
    $infoKat   = $daftarKategori[$kunciKat] ?? null;
    $warnaFoto = $infoKat ? $infoKat[3] : '#e9ecef';

    // Tanggal Indonesia (contoh: 12 Okt 2023)
    $ts = strtotime($data['tanggal']);
    $tanggalTampil = date('d',$ts).' '.$bulanSingkat[(int)date('n',$ts)].' '.date('Y',$ts);

    // Ringkasan deskripsi
    $ringkas = strip_tags($data['deskripsi'] ?? '');
    if(mb_strlen($ringkas) > 170){
        $ringkas = mb_substr($ringkas,0,170).'...';
    }

    // Foto kegiatan (bisa banyak). Cadangan: kolom foto lama.
    $fotoList = [];
    try{
        $qFoto = mysqli_query($conn,"
            SELECT nama_file FROM kegiatan_foto
            WHERE id_kegiatan=".(int)$data['id_kegiatan']."
            ORDER BY id_foto ASC
        ");
        while($f = mysqli_fetch_assoc($qFoto)){
            $fotoList[] = $f['nama_file'];
        }
    }catch(mysqli_sql_exception $e){
        // tabel kegiatan_foto belum ada: pakai foto lama saja
    }

    if(count($fotoList)==0 && !empty($data['foto'])){
        $fotoList[] = $data['foto'];
    }

    $fotoUtama  = $fotoList[0] ?? '';
    $jumlahFoto = count($fotoList);

?>

<div class="momen-card">

<div class="momen-foto" style="background:<?= $warnaFoto ?>;">

<?php if($infoKat){ ?>
<span class="badge-kategori" style="color:<?= $infoKat[2] ?>;">
<i class="bi <?= $infoKat[1] ?>"></i>
<?= $infoKat[0] ?>
</span>
<?php } ?>

<?php if($fotoUtama!=''){ ?>

<img
src="../../uploads/kegiatan/<?= htmlspecialchars($fotoUtama); ?>"
alt="<?= htmlspecialchars($data['tema']); ?>">

<?php if($jumlahFoto>1){ ?>
<span class="badge-jumlah">
<i class="bi bi-images"></i> <?= $jumlahFoto ?> foto
</span>
<?php } ?>

<?php }else{ ?>

<i class="bi bi-image ikon-kosong"></i>

<?php } ?>

</div>

<div class="momen-isi">

<div class="momen-tanggal">
<i class="bi bi-calendar-event"></i>
<?= $tanggalTampil ?>
</div>

<h5 class="momen-judul">
<?= htmlspecialchars($data['tema']); ?>
</h5>

<p class="momen-deskripsi">
"<?= htmlspecialchars($ringkas); ?>"
</p>

<div class="momen-bawah">

<div class="pengirim">
<div class="pengirim-ikon"><i class="bi bi-person-check"></i></div>
<div>
<small>Diposting oleh:</small>
<strong><?= htmlspecialchars($namaGuru); ?></strong>
</div>
</div>

<div class="aksi-momen">

<a
href="edit.php?id=<?= (int) $data['id_kegiatan']; ?>"
class="btn-pil btn-edit">
Edit <i class="bi bi-arrow-right"></i>
</a>

<a
href="#hapus-<?= (int) $data['id_kegiatan']; ?>"
class="btn-pil btn-hapus">
Hapus
</a>

<!-- POPUP KONFIRMASI HAPUS (di tengah layar, tanpa JavaScript) -->
<div class="modal-hapus" id="hapus-<?= (int) $data['id_kegiatan']; ?>">

<a href="#batal" class="modal-latar" aria-label="Tutup"></a>

<div class="modal-kotak">

<div class="modal-ikon"><i class="bi bi-trash3"></i></div>

<h4>Hapus kegiatan ini?</h4>

<p>
Kegiatan <strong>"<?= htmlspecialchars($data['tema']); ?>"</strong>
beserta seluruh fotonya akan dihapus permanen dan tidak dapat dikembalikan.
</p>

<div class="modal-aksi">

<a href="#batal" class="btn-modal btn-modal-batal">Batal</a>

<form action="hapus.php" method="POST" style="flex:1;">

    <input type="hidden" name="id_kegiatan"
           value="<?= (int) $data['id_kegiatan']; ?>">

    <input type="hidden" name="csrf_token"
           value="<?= htmlspecialchars($_SESSION['csrf_kegiatan'], ENT_QUOTES, 'UTF-8'); ?>">

    <button type="submit"
            class="btn-modal btn-modal-hapus"
            style="width:100%; border:none; cursor:pointer;">
        Ya, Hapus
    </button>

</form>

</div>

</div>

</div>

</div>

</div>

</div>

</div>

<?php

}

}else{

?>

<div class="alert alert-info">

Belum ada kegiatan pembelajaran.

</div>

<?php

}

?>

<?php if($adaLagi){ ?>

<div class="btn-lagi-wrap">
<a href="<?= htmlspecialchars(url_kegiatan($paramAktif + ['limit' => $limit + $per])) ?>" class="btn-lagi">
Tampilkan Lebih Banyak Momen
</a>
</div>

<?php } ?>

</div>

</div>

<?php include '../../templates/footer.php'; ?>