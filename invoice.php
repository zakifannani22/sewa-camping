<?php
require_once 'koneksi.php';
wajib_login();

$idSewa = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT);
if ($idSewa === false || $idSewa < 1) {
    $_SESSION['pesan'] = ['danger', 'ID transaksi invoice tidak valid.'];
    header('Location: index.php');
    exit;
}

$stmt = $pdo->prepare(
    'SELECT p.*, pl.nama_pelanggan, pl.no_tlp, pl.alamat, pt.nama_petugas
     FROM penyewaan p
     JOIN pelanggan pl USING (id_pelanggan)
     LEFT JOIN petugas pt USING (id_petugas)
     WHERE p.id_sewa = ?'
);
$stmt->execute([$idSewa]);
$sewa = $stmt->fetch();

if (!$sewa) {
    $_SESSION['pesan'] = ['danger', 'Data transaksi #' . $idSewa . ' tidak ditemukan.'];
    header('Location: index.php');
    exit;
}

$stmtItem = $pdo->prepare(
    'SELECT d.jumlah, d.harga_satuan, d.subtotal, b.nama_barang, k.nama_kategori
     FROM detail_sewa d
     JOIN barang b USING (id_barang)
     LEFT JOIN kategori k USING (id_kategori)
     WHERE d.id_sewa = ?
     ORDER BY d.id_detail ASC'
);
$stmtItem->execute([$idSewa]);
$items = $stmtItem->fetchAll();

// Fallback kalau id_detail tidak ada di detail_sewa
if (!$items) {
    $stmtItemAlt = $pdo->prepare(
        'SELECT d.jumlah, d.harga_satuan, d.subtotal, b.nama_barang, k.nama_kategori
         FROM detail_sewa d
         JOIN barang b USING (id_barang)
         LEFT JOIN kategori k USING (id_kategori)
         WHERE d.id_sewa = ?'
    );
    $stmtItemAlt->execute([$idSewa]);
    $items = $stmtItemAlt->fetchAll();
}

$stmtBayar = $pdo->prepare(
    'SELECT tanggal, jumlah, metode_pembayaran
     FROM pembayaran
     WHERE id_sewa = ?'
);
$stmtBayar->execute([$idSewa]);
$riwayatBayar = $stmtBayar->fetchAll();

$stmtDenda = $pdo->prepare(
    'SELECT hari_telat, jumlah_denda, alasan
     FROM denda
     WHERE id_sewa = ?'
);
$stmtDenda->execute([$idSewa]);
$daftarDenda = $stmtDenda->fetchAll();

$totalSewa = 0.0;
foreach ($items as $it) {
    $totalSewa += (float) ($it['subtotal'] ?? 0);
}

$totalDenda = 0.0;
foreach ($daftarDenda as $dn) {
    $totalDenda += (float) ($dn['jumlah_denda'] ?? 0);
}

$totalBayar = 0.0;
foreach ($riwayatBayar as $by) {
    $totalBayar += (float) ($by['jumlah'] ?? 0);
}

$deposit = (float) ($sewa['deposit'] ?? 0);
$grandTotal = $totalSewa + $totalDenda;
$sisaTagihan = max(0, $grandTotal - $totalBayar);

$dtMulai = DateTime::createFromFormat('Y-m-d', (string) $sewa['tgl_sewa']);
$dtRencana = DateTime::createFromFormat('Y-m-d', (string) $sewa['tgl_balikin_rencana']);
$lamaHari = 1;
if ($dtMulai && $dtRencana) {
    $lamaHari = max(1, (int) $dtMulai->diff($dtRencana)->format('%r%a'));
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Invoice #<?= e($sewa['id_sewa']) ?> — Sewa Camping</title>
  <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
  <script id="tailwind-config">
  globalThis.tailwind = globalThis.tailwind || {};
  globalThis.tailwind.config = {
    theme: {
      extend: {
        colors: {
          'primary': '#1E3F20',
          'on-primary': '#FFFFFF',
          'accent': '#D96B27',
          'on-accent': '#232323',
          'surface': '#F7F6F2',
          'on-surface': '#18201B',
          'surface-container': '#FFFFFF',
          'surface-container-low': '#ECE9E2',
          'on-surface-variant': '#525C55',
          'outline-variant': '#DDD7CC',
          'success-container': '#E4ECE5',
          'on-success-container': '#1E3F20',
          'warning-container': '#FEF3C7',
          'on-warning-container': '#78350F',
          'danger-container': '#FEE2E2',
          'on-danger-container': '#991B1B',
        },
        fontFamily: {
          'headline': ['"Figtree"', 'sans-serif'],
          'body': ['"Figtree"', 'sans-serif'],
          'label': ['"Figtree"', 'sans-serif'],
          'mono': ['"Spline Sans Mono"', 'monospace'],
        },
      },
    },
  };
  </script>
  <link href="https://fonts.googleapis.com/css2?family=Figtree:wght@400;500;600;700&amp;family=Spline+Sans+Mono:wght@500&amp;display=swap" rel="stylesheet">
  <style>
    @media print {
      .no-print { display: none !important; }
      body { background: #FFFFFF !important; }
      .print-card { box-shadow: none !important; border: 1px solid #DDD7CC !important; }
    }
  </style>
</head>
<body class="bg-surface text-on-surface font-body antialiased py-8 px-4">
  <div class="max-w-3xl mx-auto flex flex-col gap-5">
    <div class="no-print flex flex-wrap items-center justify-between gap-2">
      <div class="flex items-center gap-2">
        <a href="kembali.php" class="px-3.5 py-2 rounded bg-surface-container border border-outline-variant font-label text-sm text-on-surface hover:bg-surface-container-low">
          &larr; Kembali ke Pengembalian
        </a>
        <a href="index.php" class="px-3.5 py-2 rounded bg-surface-container border border-outline-variant font-label text-sm text-on-surface hover:bg-surface-container-low">
          Dashboard
        </a>
      </div>
      <button type="button" onclick="window.print()"
              class="px-4 py-2 rounded bg-accent text-on-accent hover:bg-accent/90 font-label text-sm font-semibold">
        Cetak Invoice
      </button>
    </div>

    <article class="print-card bg-surface-container rounded-xl border border-outline-variant shadow-sm overflow-hidden">
      <div class="h-2 w-full bg-primary"></div>
      <div class="p-6 sm:p-8 flex flex-col gap-6">
        <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4 pb-5 border-b border-outline-variant">
          <div>
            <p class="font-mono text-xs text-on-surface-variant uppercase">Sewa Camping · Bukti Transaksi</p>
            <h1 class="font-headline text-2xl font-bold text-on-surface mt-1">
              INVOICE #<?= e($sewa['id_sewa']) ?>
            </h1>
            <p class="text-sm text-on-surface-variant mt-1">
              Status transaksi: <strong class="uppercase text-primary"><?= e($sewa['status'] ?? 'berjalan') ?></strong>
            </p>
          </div>
          <div class="text-left sm:text-right text-sm space-y-1">
            <div><span class="text-on-surface-variant">Tanggal sewa:</span> <strong class="tabular-nums"><?= e($sewa['tgl_sewa']) ?></strong></div>
            <div><span class="text-on-surface-variant">Rencana kembali:</span> <strong class="tabular-nums"><?= e($sewa['tgl_balikin_rencana']) ?></strong> (<?= e($lamaHari) ?> hari)</div>
            <div>
              <span class="text-on-surface-variant">Kembali aktual:</span>
              <strong class="tabular-nums"><?= e($sewa['tgl_balikin_aktual'] ?: 'Belum kembali') ?></strong>
            </div>
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm bg-surface-container-low/70 p-4 rounded-lg border border-outline-variant/60">
          <div>
            <div class="font-label text-xs uppercase text-on-surface-variant mb-1">Penyewa</div>
            <div class="font-semibold text-base text-on-surface"><?= e($sewa['nama_pelanggan']) ?></div>
            <div class="text-on-surface-variant tabular-nums"><?= e($sewa['no_tlp']) ?></div>
            <?php if (!empty($sewa['alamat'])): ?>
              <div class="text-on-surface-variant mt-0.5"><?= e($sewa['alamat']) ?></div>
            <?php endif; ?>
          </div>
          <div class="sm:text-right">
            <div class="font-label text-xs uppercase text-on-surface-variant mb-1">Petugas Pencatat</div>
            <div class="font-semibold text-on-surface"><?= e($sewa['nama_petugas'] ?? 'Petugas') ?></div>
          </div>
        </div>

        <div class="overflow-x-auto border border-outline-variant rounded-lg">
          <table class="w-full text-left border-collapse text-sm">
            <thead class="bg-surface-container-low border-b border-outline-variant">
            <tr>
              <th class="px-4 py-2.5 font-label text-xs text-on-surface-variant">Barang</th>
              <th class="px-4 py-2.5 font-label text-xs text-on-surface-variant">Kategori</th>
              <th class="px-4 py-2.5 font-label text-xs text-on-surface-variant text-right">Qty</th>
              <th class="px-4 py-2.5 font-label text-xs text-on-surface-variant text-right">Harga/hari</th>
              <th class="px-4 py-2.5 font-label text-xs text-on-surface-variant text-right">Subtotal (<?= e($lamaHari) ?> hr)</th>
            </tr>
            </thead>
            <tbody class="divide-y divide-outline-variant/60">
            <?php foreach ($items as $it): ?>
              <tr>
                <td class="px-4 py-3 font-medium text-on-surface"><?= e($it['nama_barang']) ?></td>
                <td class="px-4 py-3 text-on-surface-variant"><?= e($it['nama_kategori'] ?? '-') ?></td>
                <td class="px-4 py-3 text-right tabular-nums"><?= e($it['jumlah']) ?></td>
                <td class="px-4 py-3 text-right tabular-nums"><?= e(rp($it['harga_satuan'])) ?></td>
                <td class="px-4 py-3 text-right font-semibold tabular-nums"><?= e(rp($it['subtotal'])) ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 items-start">
          <div class="text-sm space-y-2">
            <div class="font-label text-xs uppercase text-on-surface-variant">Riwayat Pembayaran</div>
            <?php if ($riwayatBayar): ?>
              <ul class="space-y-1.5">
                <?php foreach ($riwayatBayar as $by): ?>
                  <li class="flex items-center justify-between px-3 py-2 rounded bg-surface-container-low/70 border border-outline-variant/60">
                    <span class="tabular-nums">
                      <?= e($by['tanggal']) ?> · <strong class="uppercase"><?= e($by['metode_pembayaran']) ?></strong>
                    </span>
                    <span class="font-semibold tabular-nums"><?= e(rp($by['jumlah'])) ?></span>
                  </li>
                <?php endforeach; ?>
              </ul>
            <?php else: ?>
              <p class="text-on-surface-variant">Belum ada pembayaran tercatat.</p>
            <?php endif; ?>
          </div>

          <div class="bg-surface-container-low/70 p-4 rounded-lg border border-outline-variant/60 text-sm space-y-2">
            <div class="flex justify-between">
              <span class="text-on-surface-variant">Subtotal sewa</span>
              <span class="font-medium tabular-nums"><?= e(rp($totalSewa)) ?></span>
            </div>
            <div class="flex justify-between">
              <span class="text-on-surface-variant">Deposit (30% dari total)</span>
              <span class="font-medium text-primary tabular-nums"><?= e(rp($deposit)) ?></span>
            </div>
            <div class="flex justify-between">
              <span class="text-on-surface-variant">Denda keterlambatan</span>
              <span class="font-medium tabular-nums"><?= e(rp($totalDenda)) ?></span>
            </div>
            <div class="flex justify-between pt-2 border-t border-outline-variant font-bold text-base">
              <span>Total tagihan</span>
              <span class="tabular-nums"><?= e(rp($grandTotal)) ?></span>
            </div>
            <div class="flex justify-between text-on-surface-variant">
              <span>Total sudah dibayar</span>
              <span class="tabular-nums"><?= e(rp($totalBayar)) ?></span>
            </div>
            <div class="flex justify-between font-semibold">
              <span>Sisa tagihan</span>
              <span class="tabular-nums"><?= e(rp($sisaTagihan)) ?></span>
            </div>
          </div>
        </div>
      </div>
    </article>
  </div>
</body>
</html>