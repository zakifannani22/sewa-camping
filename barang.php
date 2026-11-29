<?php
require_once 'koneksi.php';
wajib_login();

$admin = ($_SESSION['user']['role'] ?? '') === 'admin';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    wajib_admin();
    validasi_csrf();

    try {
        if (isset($_POST['hapus'])) {
            $idBarang = filter_var(post_string('hapus'), FILTER_VALIDATE_INT);
            if ($idBarang === false || $idBarang < 1) {
                throw new DomainException('ID barang tidak valid.');
            }

            $stmt = $pdo->prepare('DELETE FROM barang WHERE id_barang = ?');
            $stmt->execute([$idBarang]);
            $_SESSION['pesan'] = ['success', 'Barang dihapus.'];
        } else {
            $nama = trim(post_string('nama_barang') ?? '');
            $idKategori = filter_var(post_string('id_kategori'), FILTER_VALIDATE_INT);
            $stok = filter_var(post_string('stok'), FILTER_VALIDATE_INT);
            $harga = filter_var(post_string('harga'), FILTER_VALIDATE_FLOAT);
            $kondisi = post_string('kondisi');

            if ($nama === '' || $idKategori === false || $idKategori < 1 ||
                $stok === false || $stok < 0 || $harga === false || $harga <= 0 ||
                !in_array($kondisi, ['baik', 'rusak', 'perawatan'], true)) {
                throw new DomainException('Data barang tidak valid.');
            }

            $stmt = $pdo->prepare(
                'INSERT INTO barang (id_kategori, nama_barang, stok, hrg_sewa_hari, kondisi)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->execute([$idKategori, $nama, $stok, $harga, $kondisi]);
            $_SESSION['pesan'] = ['success', 'Barang ditambahkan.'];
        }
    } catch (DomainException $ex) {
        $_SESSION['pesan'] = ['danger', $ex->getMessage()];
    } catch (PDOException $ex) {
        error_log($ex->getMessage());
        $_SESSION['pesan'] = [
            'danger',
            isset($_POST['hapus'])
                ? 'Barang tidak bisa dihapus karena memiliki riwayat transaksi.'
                : 'Barang gagal ditambahkan. Periksa kategori dan data yang dimasukkan.',
        ];
    }

    header('Location: barang.php');
    exit;
}

$judul = 'Barang';
$kategori = $pdo->query('SELECT id_kategori, nama_kategori FROM kategori ORDER BY nama_kategori')->fetchAll();
$barang = $pdo->query(
    'SELECT b.*, k.nama_kategori
     FROM barang b
     JOIN kategori k USING (id_kategori)
     ORDER BY k.nama_kategori, b.nama_barang'
)->fetchAll();
include 'header.php';
?>

<?php if ($admin): ?>
    <form method="post" class="card card-body mb-4">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <div class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label" for="nama_barang">Nama barang</label>
                <input id="nama_barang" name="nama_barang" class="form-control" required>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="id_kategori">Kategori</label>
                <select id="id_kategori" name="id_kategori" class="form-select" required>
                    <option value="" disabled selected>Pilih kategori</option>
                    <?php foreach ($kategori as $item): ?>
                        <option value="<?= e($item['id_kategori']) ?>"><?= e($item['nama_kategori']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-1">
                <label class="form-label" for="stok">Stok</label>
                <input id="stok" name="stok" type="number" min="0" value="1" class="form-control" required>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="harga">Harga/hari</label>
                <input id="harga" name="harga" type="number" min="1" step="1" class="form-control" required>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="kondisi">Kondisi</label>
                <select id="kondisi" name="kondisi" class="form-select" required>
                    <option value="baik">Baik</option>
                    <option value="rusak">Rusak</option>
                    <option value="perawatan">Perawatan</option>
                </select>
            </div>
            <div class="col-md-2">
                <button class="btn btn-pine w-100">Tambah barang</button>
            </div>
        </div>
    </form>
<?php endif; ?>

<label class="visually-hidden" for="filter-barang">Cari barang</label>
<input id="filter-barang" type="search" data-filter="#tbl" class="form-control mb-3"
       placeholder="Cari di tabel...">

<div class="card">
    <div class="card-body table-responsive">
        <table id="tbl" class="table align-middle mb-0">
            <thead>
            <tr>
                <th>Barang</th>
                <th>Kategori</th>
                <th>Stok</th>
                <th>Harga/hari</th>
                <th>Kondisi</th>
                <?php if ($admin): ?><th>Aksi</th><?php endif; ?>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($barang as $item): ?>
                <tr>
                    <td><?= e($item['nama_barang']) ?></td>
                    <td><?= e($item['nama_kategori']) ?></td>
                    <td><?= e($item['stok']) ?></td>
                    <td><?= e(rp($item['hrg_sewa_hari'])) ?></td>
                    <td>
                        <span class="badge text-bg-<?= $item['kondisi'] === 'baik' ? 'success' : 'warning' ?>">
                            <?= e($item['kondisi']) ?>
                        </span>
                    </td>
                    <?php if ($admin): ?>
                        <td>
                            <form method="post" onsubmit="return confirm('Hapus barang ini?')">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <button name="hapus" value="<?= e($item['id_barang']) ?>"
                                        class="btn btn-sm btn-outline-danger">Hapus</button>
                            </form>
                        </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            <?php if (!$barang): ?>
                <tr><td colspan="<?= $admin ? 6 : 5 ?>" class="text-secondary">Belum ada data barang.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include 'footer.php'; ?>
