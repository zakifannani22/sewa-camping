<?php
require_once 'koneksi.php';
wajib_login();

$admin = ($_SESSION['user']['role'] ?? '') === 'admin';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validasi_csrf();

    try {
        if (isset($_POST['hapus'])) {
            if (!$admin) {
                http_response_code(403);
                exit('Akses ditolak.');
            }

            $idPelanggan = filter_var(post_string('hapus'), FILTER_VALIDATE_INT);
            if ($idPelanggan === false || $idPelanggan < 1) {
                throw new DomainException('ID pelanggan tidak valid.');
            }

            $stmt = $pdo->prepare('DELETE FROM pelanggan WHERE id_pelanggan = ?');
            $stmt->execute([$idPelanggan]);
            $_SESSION['pesan'] = ['success', 'Pelanggan dihapus.'];
        } else {
            $nama = trim(post_string('nama') ?? '');
            $telepon = trim(post_string('no_tlp') ?? '');
            $alamat = trim(post_string('alamat') ?? '');

            if ($nama === '' || $telepon === '') {
                throw new DomainException('Nama dan nomor telepon wajib diisi.');
            }

            $stmt = $pdo->prepare(
                'INSERT INTO pelanggan (nama_pelanggan, alamat, no_tlp) VALUES (?, ?, ?)'
            );
            $stmt->execute([$nama, $alamat, $telepon]);
            $_SESSION['pesan'] = ['success', 'Pelanggan ditambahkan.'];
        }
    } catch (DomainException $ex) {
        $_SESSION['pesan'] = ['danger', $ex->getMessage()];
    } catch (PDOException $ex) {
        error_log($ex->getMessage());
        $_SESSION['pesan'] = [
            'danger',
            isset($_POST['hapus'])
                ? 'Pelanggan tidak bisa dihapus karena memiliki riwayat sewa.'
                : 'Pelanggan gagal ditambahkan.',
        ];
    }

    header('Location: pelanggan.php');
    exit;
}

$judul = 'Pelanggan';
$pelanggan = $pdo->query(
    'SELECT p.*,
        (SELECT COUNT(*) FROM penyewaan s WHERE s.id_pelanggan = p.id_pelanggan) AS jumlah_sewa
     FROM pelanggan p
     ORDER BY p.nama_pelanggan'
)->fetchAll();
include 'header.php';
?>

<form method="post" class="card card-body mb-4">
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
    <div class="row g-2 align-items-end">
        <div class="col-md-3">
            <label class="form-label" for="nama">Nama</label>
            <input id="nama" name="nama" class="form-control" maxlength="150" required>
        </div>
        <div class="col-md-3">
            <label class="form-label" for="no_tlp">No. telepon</label>
            <input id="no_tlp" name="no_tlp" class="form-control" maxlength="30" required>
        </div>
        <div class="col-md-4">
            <label class="form-label" for="alamat">Alamat</label>
            <input id="alamat" name="alamat" class="form-control" maxlength="255">
        </div>
        <div class="col-md-2">
            <button class="btn btn-pine w-100">Tambah pelanggan</button>
        </div>
    </div>
</form>

<label class="visually-hidden" for="filter-pelanggan">Cari pelanggan</label>
<input id="filter-pelanggan" type="search" data-filter="#tbl" class="form-control mb-3"
       placeholder="Cari di tabel...">

<div class="card">
    <div class="card-body table-responsive">
        <table id="tbl" class="table align-middle mb-0">
            <thead>
            <tr>
                <th>Nama</th>
                <th>No. telepon</th>
                <th>Alamat</th>
                <th>Jumlah sewa</th>
                <?php if ($admin): ?><th>Aksi</th><?php endif; ?>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($pelanggan as $item): ?>
                <tr>
                    <td><?= e($item['nama_pelanggan']) ?></td>
                    <td><?= e($item['no_tlp']) ?></td>
                    <td><?= e($item['alamat']) ?></td>
                    <td><?= e($item['jumlah_sewa']) ?></td>
                    <?php if ($admin): ?>
                        <td>
                            <form method="post" onsubmit="return confirm('Hapus pelanggan ini?')">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <button name="hapus" value="<?= e($item['id_pelanggan']) ?>"
                                        class="btn btn-sm btn-outline-danger">Hapus</button>
                            </form>
                        </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            <?php if (!$pelanggan): ?>
                <tr>
                    <td colspan="<?= $admin ? 5 : 4 ?>" class="text-secondary">Belum ada data pelanggan.</td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include 'footer.php'; ?>
