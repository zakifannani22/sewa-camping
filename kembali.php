<?php
require_once 'koneksi.php';
wajib_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validasi_csrf();

    try {
        $idSewa = filter_var(post_string('id_sewa'), FILTER_VALIDATE_INT);
        $metodeBayar = post_string('metode_pembayaran') ?? 'tunai';
        $bayarTambahan = filter_var(post_string('bayar_tambahan') ?: '0', FILTER_VALIDATE_FLOAT);

        if ($idSewa === false || $idSewa < 1) {
            throw new DomainException('ID penyewaan tidak valid.');
        }

        if (!in_array($metodeBayar, ['tunai', 'transfer', 'qris'], true)) {
            throw new DomainException('Metode pembayaran tidak valid.');
        }

        if ($bayarTambahan === false || $bayarTambahan < 0) {
            throw new DomainException('Nominal pembayaran tidak valid.');
        }

        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            "SELECT p.*,
                DATEDIFF(CURDATE(), p.tgl_balikin_rencana) AS selisih,
                DATEDIFF(p.tgl_balikin_rencana, p.tgl_sewa) AS lama,
                (SELECT COALESCE(SUM(subtotal), 0) FROM detail_sewa WHERE id_sewa = p.id_sewa) AS total,
                (SELECT COALESCE(SUM(jumlah), 0) FROM pembayaran WHERE id_sewa = p.id_sewa) AS sudah_bayar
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
        $sudahBayar = (float) ($sewa['sudah_bayar'] ?? 0);
        $denda = (int) round(0.5 * ($totalSewa / $lamaSewa) * $hariTerlambat);

        $sisaTagihan = max(0, ($totalSewa + $denda) - $sudahBayar);
        $nominalMasuk = $bayarTambahan > 0 ? $bayarTambahan : $sisaTagihan;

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

        if ($nominalMasuk > 0) {
            $stmtBayar = $pdo->prepare(
                'INSERT INTO pembayaran (id_sewa, tanggal, jumlah, metode_pembayaran)
                 VALUES (?, CURDATE(), ?, ?)'
            );
            $stmtBayar->execute([$idSewa, $nominalMasuk, $metodeBayar]);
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
            'Penyewaan #' . $idSewa . ' selesai (' . strtoupper($metodeBayar) .
                ($nominalMasuk > 0 ? ' ' . rp($nominalMasuk) : '') . ').' .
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

$periode = $_GET['periode'] ?? 'bulanan';
if (!in_array($periode, ['harian', 'mingguan', 'bulanan'], true)) {
    $periode = 'bulanan';
}

$tglAcuanRaw = trim((string) ($_GET['tanggal'] ?? date('Y-m-d')));
$dtAcuan = DateTime::createFromFormat('Y-m-d', $tglAcuanRaw);
if (!$dtAcuan || $dtAcuan->format('Y-m-d') !== $tglAcuanRaw) {
    $dtAcuan = new DateTime(date('Y-m-d'));
}
$tglAcuan = $dtAcuan->format('Y-m-d');

if ($periode === 'harian') {
    $tglMulaiPeriode = $tglAcuan;
    $tglAkhirPeriode = $tglAcuan;
    $labelPeriode = 'Harian (' . $tglAcuan . ')';
} elseif ($periode === 'mingguan') {
    $dtSenin = clone $dtAcuan;
    $dtSenin->modify('monday this week');
    $dtMinggu = clone $dtSenin;
    $dtMinggu->modify('+6 days');
    $tglMulaiPeriode = $dtSenin->format('Y-m-d');
    $tglAkhirPeriode = $dtMinggu->format('Y-m-d');
    $labelPeriode = 'Mingguan (' . $tglMulaiPeriode . ' s/d ' . $tglAkhirPeriode . ')';
} else {
    $tglMulaiPeriode = $dtAcuan->format('Y-m-01');
    $tglAkhirPeriode = $dtAcuan->format('Y-m-t');
    $labelPeriode = 'Bulanan (' . $dtAcuan->format('Y-m') . ')';
}

$judul = 'Pengembalian';
$pengembalian = $pdo->query(
    "SELECT p.id_sewa, pl.nama_pelanggan, p.tgl_balikin_rencana,
        GREATEST(0, DATEDIFF(CURDATE(), p.tgl_balikin_rencana)) AS telat,
        (SELECT COALESCE(SUM(subtotal), 0) FROM detail_sewa WHERE id_sewa = p.id_sewa) AS total_sewa,
        (SELECT COALESCE(SUM(jumlah), 0) FROM pembayaran WHERE id_sewa = p.id_sewa) AS sudah_bayar,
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

$stmtHistori = $pdo->prepare(
    "SELECT p.id_sewa, pl.nama_pelanggan, p.tgl_sewa, p.tgl_balikin_rencana, p.tgl_balikin_aktual,
        COALESCE(dn.hari_telat, 0) AS hari_telat,
        COALESCE(dn.jumlah_denda, 0) AS jumlah_denda,
        (SELECT COALESCE(SUM(jumlah), 0) FROM pembayaran pb WHERE pb.id_sewa = p.id_sewa) AS total_bayar,
        (SELECT GROUP_CONCAT(DISTINCT UPPER(pb.metode_pembayaran) SEPARATOR ', ')
         FROM pembayaran pb WHERE pb.id_sewa = p.id_sewa) AS metode_list,
        (SELECT GROUP_CONCAT(CONCAT(b.nama_barang, ' x', d.jumlah) SEPARATOR ', ')
         FROM detail_sewa d
         JOIN barang b USING (id_barang)
         WHERE d.id_sewa = p.id_sewa) AS isi
     FROM penyewaan p
     JOIN pelanggan pl USING (id_pelanggan)
     LEFT JOIN denda dn ON dn.id_sewa = p.id_sewa
     WHERE p.tgl_balikin_aktual IS NOT NULL
       AND p.tgl_balikin_aktual BETWEEN ? AND ?
     ORDER BY p.tgl_balikin_aktual DESC, p.id_sewa DESC"
);
$stmtHistori->execute([$tglMulaiPeriode, $tglAkhirPeriode]);
$historiPengembalian = $stmtHistori->fetchAll();

$jumlahTelat = 0;
$totalEstimasiDenda = 0;
foreach ($pengembalian as $row) {
    if ((int) ($row['telat'] ?? 0) > 0) {
        $jumlahTelat++;
        $totalEstimasiDenda += (float) ($row['denda'] ?? 0);
    }
}

$rekapTransaksi = count($historiPengembalian);
$rekapPembayaran = 0.0;
$rekapDenda = 0.0;
foreach ($historiPengembalian as $hRow) {
    $rekapPembayaran += (float) ($hRow['total_bayar'] ?? 0);
    $rekapDenda += (float) ($hRow['jumlah_denda'] ?? 0);
}

include 'header.php';
?>

<header class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-gutter-md">
  <div>
    <h1 class="font-headline text-headline-lg text-on-surface">Pengembalian alat</h1>
    <p class="font-body text-body-md text-on-surface-variant mt-0.5">
      Proses pengembalian, cek ulang invoice, dan buat rekap laporan harian, mingguan, atau bulanan.
    </p>
  </div>
  <?php if ($jumlahTelat > 0): ?>
    <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full bg-warning-container text-on-warning-container self-start sm:self-auto">
      <span class="material-symbols-outlined text-[16px]" aria-hidden="true">schedule</span>
      <span class="font-label text-label-md tabular-nums">
        <?= e($jumlahTelat) ?> terlambat · Est. denda <?= e(rp($totalEstimasiDenda)) ?>
      </span>
    </div>
  <?php endif; ?>
</header>

<section aria-label="Daftar pengembalian aktif" class="flex flex-col gap-gutter-md">
  <div class="px-gutter-md py-3 rounded-md bg-surface-container-low border border-outline-variant flex flex-col sm:flex-row sm:items-center sm:justify-between gap-gutter-sm">
    <div class="relative w-full sm:w-80">
      <span class="material-symbols-outlined text-[18px] text-on-surface-variant absolute left-3 top-1/2 -translate-y-1/2" aria-hidden="true">search</span>
      <label class="sr-only" for="filter-pengembalian">Cari pengembalian aktif</label>
      <input id="filter-pengembalian" data-filter="#tbl-aktif" type="search" placeholder="Cari transaksi aktif..."
             class="w-full pl-9 pr-3 py-2 rounded bg-surface-container border border-outline-variant font-body text-body-sm text-on-surface placeholder:text-on-surface-variant focus:border-primary focus:ring-1 focus:ring-primary">
    </div>
  </div>

  <div class="bg-surface-container rounded-md border border-outline-variant shadow-[0_1px_2px_rgba(16,24,20,0.04),0_8px_24px_-6px_rgba(28,36,32,0.07)] overflow-hidden">
    <div class="overflow-x-auto">
      <table id="tbl-aktif" class="w-full text-left border-collapse">
        <thead class="bg-surface-container-low/70 border-b border-outline-variant">
        <tr>
          <th scope="col" class="px-gutter-lg py-3.5 font-label text-label-md text-on-surface-variant">No</th>
          <th scope="col" class="px-gutter-md py-3.5 font-label text-label-md text-on-surface-variant">Pelanggan</th>
          <th scope="col" class="px-gutter-md py-3.5 font-label text-label-md text-on-surface-variant">Barang</th>
          <th scope="col" class="px-gutter-md py-3.5 min-w-36 font-label text-label-md text-on-surface-variant">Jatuh tempo &amp; denda</th>
          <th scope="col" class="px-gutter-lg py-3.5 min-w-52 text-right font-label text-label-md text-on-surface-variant">Pembayaran &amp; aksi</th>
        </tr>
        </thead>
        <tbody class="divide-y divide-outline-variant/70">
        <?php foreach ($pengembalian as $item): ?>
          <?php
          $isTelat = (int) ($item['telat'] ?? 0) > 0;
          $totalSewaRow = (float) ($item['total_sewa'] ?? 0);
          $sudahBayarRow = (float) ($item['sudah_bayar'] ?? 0);
          $dendaRow = (float) ($item['denda'] ?? 0);
          $sisaRow = max(0, ($totalSewaRow + $dendaRow) - $sudahBayarRow);
          ?>
          <tr class="hover:bg-surface-container-low/60 transition-colors duration-state-change">
            <td class="px-gutter-lg py-4 align-top font-mono text-mono-sm text-primary tabular-nums">#<?= e($item['id_sewa']) ?></td>
            <td class="px-gutter-md py-4 align-top font-label text-label-lg text-on-surface"><?= e($item['nama_pelanggan']) ?></td>
            <td class="px-gutter-md py-4 align-top font-body text-body-md text-on-surface"><?= e($item['isi'] ?? '') ?></td>
            <td class="px-gutter-md py-4 align-top">
              <div class="flex flex-col items-start gap-1.5">
                <span class="font-body text-body-md text-on-surface tabular-nums"><?= e($item['tgl_balikin_rencana']) ?></span>
                <?php if ($isTelat): ?>
                  <span role="status" class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-danger-container text-on-danger-container tabular-nums">
                    <span class="w-1.5 h-1.5 rounded-full bg-danger shrink-0" aria-hidden="true"></span>
                    <span class="font-label text-label-sm">Telat <?= e($item['telat']) ?> hari</span>
                  </span>
                  <span class="font-label text-label-sm text-on-danger-container tabular-nums">
                    Denda <?= e(rp($dendaRow)) ?>
                  </span>
                <?php endif; ?>
                <span class="font-body text-body-sm text-on-surface-variant tabular-nums">
                  Sisa tagihan: <?= e(rp($sisaRow)) ?>
                </span>
              </div>
            </td>
            <td class="px-gutter-lg py-4 align-top text-right">
              <form method="post" action="kembali.php"
                    onsubmit="return confirm('Proses pengembalian #<?= e($item['id_sewa']) ?>?')"
                    class="inline-flex flex-col sm:flex-row items-stretch sm:items-center justify-end gap-2">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <select name="metode_pembayaran" aria-label="Metode pembayaran #<?= e($item['id_sewa']) ?>"
                        class="px-2.5 py-2 rounded bg-surface-container-low border border-outline-variant font-body text-body-sm text-on-surface focus:bg-surface-container focus:border-primary focus:ring-1 focus:ring-primary">
                  <option value="tunai">Tunai</option>
                  <option value="transfer">Transfer</option>
                  <option value="qris">QRIS</option>
                </select>
                <input type="number" name="bayar_tambahan" min="0" step="1000" value="<?= e((int) round($sisaRow)) ?>"
                       aria-label="Nominal bayar #<?= e($item['id_sewa']) ?>"
                       class="w-28 px-2.5 py-2 rounded bg-surface-container-low border border-outline-variant font-body text-body-sm text-on-surface text-right tabular-nums focus:bg-surface-container focus:border-primary focus:ring-1 focus:ring-primary">
                <button type="submit" name="id_sewa" value="<?= e($item['id_sewa']) ?>"
                        class="inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded bg-primary-container text-on-primary-container hover:bg-primary hover:text-on-primary font-label text-label-md transition-colors duration-state-change">
                  <span class="material-symbols-outlined text-[16px]" aria-hidden="true">assignment_turned_in</span>
                  <span>Proses kembali</span>
                </button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$pengembalian): ?>
          <tr>
            <td colspan="5" class="px-gutter-lg py-6 font-body text-body-md text-on-surface-variant">
              Tidak ada barang yang sedang disewa.
            </td>
          </tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</section>

<section aria-label="Histori dan rekap laporan pengembalian" class="flex flex-col gap-gutter-md pt-2">
  <div class="flex flex-col lg:flex-row lg:items-end lg:justify-between gap-gutter-md">
    <div>
      <h2 class="font-headline text-headline-md text-on-surface">Histori &amp; rekap pengembalian</h2>
      <p class="font-body text-body-sm text-on-surface-variant">
        Rekap periode: <strong class="text-on-surface"><?= e($labelPeriode) ?></strong>
      </p>
    </div>

    <form method="get" action="kembali.php" class="flex flex-wrap items-end gap-2">
      <div class="flex flex-col gap-1">
        <label for="periode" class="font-label text-label-sm text-on-surface-variant">Periode</label>
        <select id="periode" name="periode"
                class="px-3 py-1.5 rounded bg-surface-container border border-outline-variant font-body text-body-sm text-on-surface">
          <option value="harian" <?= $periode === 'harian' ? 'selected' : '' ?>>Harian</option>
          <option value="mingguan" <?= $periode === 'mingguan' ? 'selected' : '' ?>>Mingguan</option>
          <option value="bulanan" <?= $periode === 'bulanan' ? 'selected' : '' ?>>Bulanan</option>
        </select>
      </div>
      <div class="flex flex-col gap-1">
        <label for="tanggal" class="font-label text-label-sm text-on-surface-variant">Tanggal acuan</label>
        <input id="tanggal" name="tanggal" type="date" value="<?= e($tglAcuan) ?>"
               class="px-3 py-1.5 rounded bg-surface-container border border-outline-variant font-body text-body-sm text-on-surface tabular-nums">
      </div>
      <button type="submit"
              class="px-3.5 py-1.5 rounded bg-primary text-on-primary hover:bg-primary-hover font-label text-label-md">
        Tampilkan rekap
      </button>
      <button type="button" onclick="window.print()"
              class="inline-flex items-center gap-1 px-3.5 py-1.5 rounded bg-surface-container border border-outline-variant hover:bg-surface-container-low font-label text-label-md text-on-surface">
        <span class="material-symbols-outlined text-[16px]" aria-hidden="true">print</span>
        <span>Cetak</span>
      </button>
    </form>
  </div>

  <!-- Ringkasan Rekap Laporan -->
  <div class="grid grid-cols-1 sm:grid-cols-3 gap-gutter-md">
    <div class="bg-surface-container rounded-md border border-outline-variant p-gutter-md">
      <div class="font-label text-label-sm text-on-surface-variant">Transaksi selesai</div>
      <div class="font-headline text-headline-md text-on-surface tabular-nums mt-1"><?= e($rekapTransaksi) ?> transaksi</div>
    </div>
    <div class="bg-surface-container rounded-md border border-outline-variant p-gutter-md">
      <div class="font-label text-label-sm text-on-surface-variant">Total pembayaran tercatat</div>
      <div class="font-headline text-headline-md text-primary tabular-nums mt-1"><?= e(rp($rekapPembayaran)) ?></div>
    </div>
    <div class="bg-surface-container rounded-md border border-outline-variant p-gutter-md">
      <div class="font-label text-label-sm text-on-surface-variant">Total denda keterlambatan</div>
      <div class="font-headline text-headline-md text-on-surface tabular-nums mt-1"><?= e(rp($rekapDenda)) ?></div>
    </div>
  </div>

  <div class="px-gutter-md py-3 rounded-md bg-surface-container-low border border-outline-variant flex flex-col sm:flex-row sm:items-center sm:justify-between gap-gutter-sm">
    <div class="relative w-full sm:w-80">
      <span class="material-symbols-outlined text-[18px] text-on-surface-variant absolute left-3 top-1/2 -translate-y-1/2" aria-hidden="true">search</span>
      <label class="sr-only" for="filter-histori">Cari histori pengembalian</label>
      <input id="filter-histori" data-filter="#tbl-histori" type="search" placeholder="Cari histori..."
             class="w-full pl-9 pr-3 py-1.5 rounded bg-surface-container border border-outline-variant font-body text-body-sm text-on-surface placeholder:text-on-surface-variant focus:border-primary focus:ring-1 focus:ring-primary">
    </div>
  </div>

  <div class="bg-surface-container rounded-md border border-outline-variant shadow-[0_1px_2px_rgba(16,24,20,0.04),0_8px_24px_-6px_rgba(28,36,32,0.07)] overflow-hidden">
    <div class="overflow-x-auto">
      <table id="tbl-histori" class="w-full text-left border-collapse">
        <thead class="bg-surface-container-low/70 border-b border-outline-variant">
        <tr>
          <th scope="col" class="px-gutter-lg py-3.5 font-label text-label-md text-on-surface-variant">No</th>
          <th scope="col" class="px-gutter-md py-3.5 font-label text-label-md text-on-surface-variant">Pelanggan</th>
          <th scope="col" class="px-gutter-md py-3.5 font-label text-label-md text-on-surface-variant">Barang</th>
          <th scope="col" class="px-gutter-md py-3.5 font-label text-label-md text-on-surface-variant">Tgl kembali</th>
          <th scope="col" class="px-gutter-md py-3.5 font-label text-label-md text-on-surface-variant">Pembayaran</th>
          <th scope="col" class="px-gutter-md py-3.5 font-label text-label-md text-on-surface-variant">Denda</th>
          <th scope="col" class="px-gutter-lg py-3.5 text-right font-label text-label-md text-on-surface-variant">Invoice</th>
        </tr>
        </thead>
        <tbody class="divide-y divide-outline-variant/70">
        <?php foreach ($historiPengembalian as $hist): ?>
          <?php $dendaHist = (float) ($hist['jumlah_denda'] ?? 0); ?>
          <tr class="hover:bg-surface-container-low/60 transition-colors duration-state-change">
            <td class="px-gutter-lg py-3.5 font-mono text-mono-sm text-primary tabular-nums">#<?= e($hist['id_sewa']) ?></td>
            <td class="px-gutter-md py-3.5 font-label text-label-lg text-on-surface"><?= e($hist['nama_pelanggan']) ?></td>
            <td class="px-gutter-md py-3.5 font-body text-body-sm text-on-surface-variant"><?= e($hist['isi'] ?? '-') ?></td>
            <td class="px-gutter-md py-3.5 font-body text-body-md text-on-surface tabular-nums"><?= e($hist['tgl_balikin_aktual']) ?></td>
            <td class="px-gutter-md py-3.5">
              <div class="font-label text-label-md text-on-surface tabular-nums"><?= e(rp($hist['total_bayar'] ?? 0)) ?></div>
              <div class="font-body text-body-sm text-on-surface-variant">
                <?= e($hist['metode_list'] ?: '-') ?>
              </div>
            </td>
            <td class="px-gutter-md py-3.5">
              <?php if ($dendaHist > 0): ?>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-danger-container text-on-danger-container font-label text-label-sm tabular-nums">
                  <?= e(rp($dendaHist)) ?> (<?= e($hist['hari_telat']) ?> hr)
                </span>
              <?php else: ?>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-success-container text-on-success-container font-label text-label-sm">
                  Tepat waktu
                </span>
              <?php endif; ?>
            </td>
            <td class="px-gutter-lg py-3.5 text-right">
              <a href="invoice.php?id=<?= e($hist['id_sewa']) ?>"
                 class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded bg-surface-container-low border border-outline-variant hover:bg-primary hover:text-on-primary font-label text-label-md text-on-surface transition-colors duration-state-change">
                <span class="material-symbols-outlined text-[16px]" aria-hidden="true">receipt_long</span>
                <span>Invoice</span>
              </a>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$historiPengembalian): ?>
          <tr>
            <td colspan="7" class="px-gutter-lg py-6 font-body text-body-md text-on-surface-variant">
              Belum ada histori pengembalian pada periode <?= e($labelPeriode) ?>.
            </td>
          </tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</section>

<?php include 'footer.php'; ?>