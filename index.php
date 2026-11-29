<?php
$judul = 'Dashboard';
include 'header.php';

$tersedia = $pdo->query(
    "SELECT COALESCE(SUM(stok), 0) FROM barang WHERE kondisi = 'baik'"
)->fetchColumn();
$aktif = $pdo->query(
    'SELECT COUNT(*) FROM penyewaan WHERE tgl_balikin_aktual IS NULL'
)->fetchColumn();
$telat = $pdo->query(
    'SELECT COUNT(*)
     FROM penyewaan
     WHERE tgl_balikin_aktual IS NULL AND tgl_balikin_rencana < CURDATE()'
)->fetchColumn();
$omzet = $pdo->query(
    'SELECT COALESCE(SUM(jumlah), 0)
     FROM pembayaran
     WHERE YEAR(tanggal) = YEAR(CURDATE()) AND MONTH(tanggal) = MONTH(CURDATE())'
)->fetchColumn();
$penyewaanAktif = $pdo->query(
    'SELECT p.id_sewa, p.tgl_sewa, p.tgl_balikin_rencana,
        pl.nama_pelanggan,
        GREATEST(0, DATEDIFF(CURDATE(), p.tgl_balikin_rencana)) AS telat
     FROM penyewaan p
     JOIN pelanggan pl USING (id_pelanggan)
     WHERE p.tgl_balikin_aktual IS NULL
     ORDER BY p.tgl_balikin_rencana'
)->fetchAll();
?>

<div class="d-flex gap-2 mb-4">
    <a href="sewa.php" class="btn btn-pine">+ Sewa baru</a>
    <a href="kembali.php" class="btn btn-outline-secondary">Proses pengembalian</a>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="stat"><b><?= e($tersedia) ?></b>Unit tersedia</div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat"><b><?= e($aktif) ?></b>Sewa berjalan</div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat <?= (int) $telat > 0 ? 'warn' : '' ?>">
            <b><?= e($telat) ?></b>Lewat jatuh tempo
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat"><b class="fs-5 pt-2"><?= e(rp($omzet)) ?></b>Pembayaran bulan ini</div>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <h2 class="h5">Sewa yang belum kembali</h2>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                <tr>
                    <th>No</th>
                    <th>Pelanggan</th>
                    <th>Tanggal sewa</th>
                    <th>Jatuh tempo</th>
                    <th>Status</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($penyewaanAktif as $item): ?>
                    <tr>
                        <td>#<?= e($item['id_sewa']) ?></td>
                        <td><?= e($item['nama_pelanggan']) ?></td>
                        <td><?= e($item['tgl_sewa']) ?></td>
                        <td><?= e($item['tgl_balikin_rencana']) ?></td>
                        <td>
                            <?php if ((int) $item['telat'] > 0): ?>
                                <span class="badge text-bg-warning">
                                    Telat <?= e($item['telat']) ?> hari
                                </span>
                            <?php else: ?>
                                <span class="badge text-bg-success">Berjalan</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$penyewaanAktif): ?>
                    <tr>
                        <td colspan="5" class="text-secondary">
                            Semua barang sudah kembali. Buat transaksi lewat menu Sewa baru.
                        </td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include 'footer.php'; ?>
