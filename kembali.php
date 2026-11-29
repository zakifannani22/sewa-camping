<?php
require_once 'koneksi.php';
wajib_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validasi_csrf();

    try {
        $idSewa = filter_var(post_string('id_sewa'), FILTER_VALIDATE_INT);
        if ($idSewa === false || $idSewa < 1) {
            throw new DomainException('ID penyewaan tidak valid.');
        }

        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            "SELECT p.*,
                DATEDIFF(CURDATE(), p.tgl_balikin_rencana) AS selisih,
                DATEDIFF(p.tgl_balikin_rencana, p.tgl_sewa) AS lama,
                (SELECT SUM(subtotal) FROM detail_sewa WHERE id_sewa = p.id_sewa) AS total
             FROM penyewaan p
             WHERE p.id_sewa = ? AND p.tgl_balikin_aktual IS NULL
             FOR UPDATE"
        );
        $stmt->execute([$idSewa]);
        $sewa = $stmt->fetch();

        if (!$sewa) {
            throw new DomainException('Transaksi tidak ditemukan atau sudah dikembalikan.');
        }

        $hariTerlambat = max(0, (int) $sewa['selisih']);
        $lamaSewa = max(1, (int) $sewa['lama']);
        $totalSewa = (float) ($sewa['total'] ?? 0);
        $denda = (int) round(0.5 * ($totalSewa / $lamaSewa) * $hariTerlambat);

        $stmt = $pdo->prepare(
            "UPDATE penyewaan
             SET tgl_balikin_aktual = CURDATE(), status = 'selesai'
             WHERE id_sewa = ? AND tgl_balikin_aktual IS NULL"
        );
        $stmt->execute([$idSewa]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('Transaksi sudah diproses sebelumnya.');
        }

        if ($denda > 0) {
            $stmt = $pdo->prepare(
                "INSERT INTO denda (id_sewa, hari_telat, jumlah_denda, alasan)
                 VALUES (?, ?, ?, 'telat')"
            );
            $stmt->execute([$idSewa, $hariTerlambat, $denda]);
        }

        $stmt = $pdo->prepare(
            'SELECT id_barang, jumlah FROM detail_sewa WHERE id_sewa = ? ORDER BY id_barang'
        );
        $stmt->execute([$idSewa]);
        $detailSewa = $stmt->fetchAll();

        foreach ($detailSewa as $detail) {
            $stmt = $pdo->prepare('SELECT stok FROM barang WHERE id_barang = ? FOR UPDATE');
            $stmt->execute([$detail['id_barang']]);
            $stokLama = $stmt->fetchColumn();

            if ($stokLama === false) {
                throw new DomainException('Barang transaksi tidak ditemukan; pengembalian dibatalkan.');
            }

            $stokBaru = (int) $stokLama + (int) $detail['jumlah'];
            $stmt = $pdo->prepare('UPDATE barang SET stok = ? WHERE id_barang = ?');
            $stmt->execute([$stokBaru, $detail['id_barang']]);

            $stmt = $pdo->prepare(
                'INSERT INTO log_stok (id_barang, stok_lama, stok_baru, keterangan)
                 VALUES (?, ?, ?, ?)'
            );
            $stmt->execute([
                $detail['id_barang'],
                $stokLama,
                $stokBaru,
                'Dikembalikan - penyewaan #' . $idSewa,
            ]);
        }

        $pdo->commit();
        $_SESSION['pesan'] = [
            'success',
            'Penyewaan #' . $idSewa . ' selesai.' .
                ($denda > 0
                    ? ' Denda telat ' . $hariTerlambat . ' hari: ' . rp($denda) . '.'
                    : ' Tidak ada denda.'),
        ];
    } catch (DomainException $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $_SESSION['pesan'] = ['danger', $ex->getMessage()];
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log($ex->getMessage());
        $_SESSION['pesan'] = ['danger', 'Pengembalian gagal diproses. Periksa data dan coba lagi.'];
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log($ex->getMessage());
        $_SESSION['pesan'] = ['danger', 'Terjadi kesalahan saat memproses pengembalian.'];
    }

    header('Location: kembali.php');
    exit;
}

$judul = 'Pengembalian';
$pengembalian = $pdo->query(
    "SELECT p.id_sewa, pl.nama_pelanggan, p.tgl_balikin_rencana,
        GREATEST(0, DATEDIFF(CURDATE(), p.tgl_balikin_rencana)) AS telat,
        ROUND(
            0.5 *
            (SELECT SUM(subtotal) FROM detail_sewa WHERE id_sewa = p.id_sewa) /
            GREATEST(1, DATEDIFF(p.tgl_balikin_rencana, p.tgl_sewa)) *
            GREATEST(0, DATEDIFF(CURDATE(), p.tgl_balikin_rencana))
        ) AS denda,
        (SELECT GROUP_CONCAT(CONCAT(b.nama_barang, ' x', d.jumlah) SEPARATOR ', ')
         FROM detail_sewa d
         JOIN barang b USING (id_barang)
         WHERE d.id_sewa = p.id_sewa) AS isi
     FROM penyewaan p
     JOIN pelanggan pl USING (id_pelanggan)
     WHERE p.tgl_balikin_aktual IS NULL
     ORDER BY p.tgl_balikin_rencana"
)->fetchAll();
include 'header.php';
?>

<label class="visually-hidden" for="filter-pengembalian">Cari pengembalian</label>
<input id="filter-pengembalian" type="search" data-filter="#tbl" class="form-control mb-3"
       placeholder="Cari di tabel...">

<div class="card">
    <div class="card-body table-responsive">
        <table id="tbl" class="table align-middle mb-0">
            <thead>
            <tr>
                <th>No</th>
                <th>Pelanggan</th>
                <th>Barang</th>
                <th>Jatuh tempo</th>
                <th>Aksi</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($pengembalian as $item): ?>
                <tr>
                    <td>#<?= e($item['id_sewa']) ?></td>
                    <td><?= e($item['nama_pelanggan']) ?></td>
                    <td><?= e($item['isi']) ?></td>
                    <td>
                        <?= e($item['tgl_balikin_rencana']) ?>
                        <?php if ((int) $item['telat'] > 0): ?>
                            <span class="badge text-bg-warning">Telat <?= e($item['telat']) ?> hari</span>
                            <div class="small text-secondary">Denda <?= e(rp($item['denda'])) ?></div>
                        <?php endif; ?>
                    </td>
                    <td>
                        <form method="post"
                              onsubmit="return confirm('Proses pengembalian #<?= e($item['id_sewa']) ?>?')">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <button name="id_sewa" value="<?= e($item['id_sewa']) ?>"
                                    class="btn btn-sm btn-pine">Proses kembali</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$pengembalian): ?>
                <tr><td colspan="5" class="text-secondary">Tidak ada barang yang sedang disewa.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include 'footer.php'; ?>
