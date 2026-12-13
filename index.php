<?php
$judul = 'Dashboard';
include 'header.php';

$tersedia = (int) $pdo->query(
    "SELECT COALESCE(SUM(stok), 0) FROM barang WHERE kondisi = 'baik'"
)->fetchColumn();
$aktif = (int) $pdo->query(
    'SELECT COUNT(*) FROM penyewaan WHERE tgl_balikin_aktual IS NULL'
)->fetchColumn();
$telat = (int) $pdo->query(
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

<header class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-gutter-md">
  <div>
    <h1 class="font-headline text-headline-lg text-on-surface"><?= e($judul) ?></h1>
    <p class="font-body text-body-md text-on-surface-variant mt-0.5">
      Ringkasan ketersediaan barang, transaksi berjalan, dan pembayaran bulan ini.
    </p>
  </div>
  <div class="flex flex-wrap items-center gap-gutter-sm">
    <a href="sewa.php" class="inline-flex items-center justify-center gap-gutter-sm px-gutter-md py-2.5 rounded bg-accent text-on-accent hover:bg-accent/90 transition-colors duration-state-change font-label text-label-lg">
      <span class="material-symbols-outlined text-[18px]" aria-hidden="true">add</span>
      <span>Sewa baru</span>
    </a>
    <a href="kembali.php" class="inline-flex items-center justify-center gap-gutter-sm px-gutter-md py-2.5 rounded bg-surface-container text-primary border border-outline-variant hover:bg-surface-container-low transition-colors duration-state-change font-label text-label-lg">
      <span class="material-symbols-outlined text-[18px]" aria-hidden="true">assignment_return</span>
      <span>Proses pengembalian</span>
    </a>
  </div>
</header>

<section aria-label="Metrik ringkasan" class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-gutter-md items-stretch">
  <article class="h-full bg-surface-container rounded-md border border-outline-variant border-t-2 border-t-success p-gutter-lg shadow-[0_1px_2px_rgba(16,24,20,0.04),0_8px_24px_-6px_rgba(28,36,32,0.07)] flex flex-col justify-between gap-gutter-md">
    <div class="flex items-start justify-between gap-gutter-sm">
      <div>
        <h2 class="font-label text-label-md text-on-surface-variant">Unit tersedia</h2>
        <p class="font-display text-display-md text-on-surface tabular-nums mt-1"><?= e($tersedia) ?></p>
      </div>
      <div class="w-10 h-10 rounded bg-success-container text-success flex items-center justify-center shrink-0">
        <span class="material-symbols-outlined text-[20px]" aria-hidden="true">camping</span>
      </div>
    </div>
    <p class="pt-gutter-sm border-t border-outline-variant/60 font-body text-body-sm text-on-surface-variant">Kondisi baik</p>
  </article>

  <article class="h-full bg-surface-container rounded-md border border-outline-variant border-t-2 border-t-info p-gutter-lg shadow-[0_1px_2px_rgba(16,24,20,0.04),0_8px_24px_-6px_rgba(28,36,32,0.07)] flex flex-col justify-between gap-gutter-md">
    <div class="flex items-start justify-between gap-gutter-sm">
      <div>
        <h2 class="font-label text-label-md text-on-surface-variant">Sewa berjalan</h2>
        <p class="font-display text-display-md text-on-surface tabular-nums mt-1"><?= e($aktif) ?></p>
      </div>
      <div class="w-10 h-10 rounded bg-info-container text-on-info-container flex items-center justify-center shrink-0">
        <span class="material-symbols-outlined text-[20px]" aria-hidden="true">receipt_long</span>
      </div>
    </div>
    <p class="pt-gutter-sm border-t border-outline-variant/60 font-body text-body-sm text-on-surface-variant">Belum dikembalikan</p>
  </article>

  <article class="h-full rounded-md border p-gutter-lg shadow-[0_1px_2px_rgba(16,24,20,0.04),0_8px_24px_-6px_rgba(28,36,32,0.07)] flex flex-col justify-between gap-gutter-md <?= $telat > 0 ? 'bg-danger-container/50 border-danger/40 border-t-2 border-t-danger' : 'bg-surface-container border-outline-variant border-t-2 border-t-primary' ?>">
    <div class="flex items-start justify-between gap-gutter-sm">
      <div>
        <h2 class="font-label text-label-md <?= $telat > 0 ? 'text-on-danger-container' : 'text-on-surface-variant' ?>">Lewat jatuh tempo</h2>
        <p class="font-display text-display-md tabular-nums mt-1 <?= $telat > 0 ? 'text-on-danger-container' : 'text-on-surface' ?>"><?= e($telat) ?></p>
      </div>
      <div class="w-10 h-10 rounded flex items-center justify-center shrink-0 <?= $telat > 0 ? 'bg-danger-container text-on-danger-container' : 'bg-primary-container text-on-primary-container' ?>">
        <span class="material-symbols-outlined text-[20px]" aria-hidden="true">schedule</span>
      </div>
    </div>
    <p class="pt-gutter-sm border-t font-body text-body-sm <?= $telat > 0 ? 'border-danger/20 text-on-danger-container' : 'border-outline-variant/60 text-on-surface-variant' ?>">
      <?= $telat > 0 ? 'Perlu segera diproses' : 'Tidak ada keterlambatan' ?>
    </p>
  </article>

  <article class="h-full bg-surface-container rounded-md border border-outline-variant border-t-2 border-t-primary p-gutter-lg shadow-[0_1px_2px_rgba(16,24,20,0.04),0_8px_24px_-6px_rgba(28,36,32,0.07)] flex flex-col justify-between gap-gutter-md">
    <div class="flex items-start justify-between gap-gutter-sm">
      <div>
        <h2 class="font-label text-label-md text-on-surface-variant">Pembayaran bulan ini</h2>
        <p class="font-headline text-title-md text-on-surface tabular-nums mt-2"><?= e(rp($omzet)) ?></p>
      </div>
      <div class="w-10 h-10 rounded bg-warning-container text-on-warning-container flex items-center justify-center shrink-0">
        <span class="material-symbols-outlined text-[20px]" aria-hidden="true">payments</span>
      </div>
    </div>
    <p class="pt-gutter-sm border-t border-outline-variant/60 font-body text-body-sm text-on-surface-variant">Total masuk bulan berjalan</p>
  </article>
</section>

<section aria-label="Daftar sewa yang belum kembali">
  <div class="bg-surface-container rounded-md border border-outline-variant shadow-[0_1px_2px_rgba(16,24,20,0.04),0_8px_24px_-6px_rgba(28,36,32,0.07)] overflow-hidden">
    <div class="px-gutter-lg py-gutter-md border-b border-outline-variant flex flex-col sm:flex-row sm:items-center sm:justify-between gap-gutter-md">
      <div>
        <h2 class="font-headline text-headline-md text-on-surface">Sewa yang belum kembali</h2>
        <p class="font-body text-body-sm text-on-surface-variant">Transaksi aktif yang sedang berjalan atau melewati jatuh tempo.</p>
      </div>
      <div class="relative w-full sm:w-64">
        <span class="material-symbols-outlined text-[18px] text-on-surface-variant absolute left-3 top-1/2 -translate-y-1/2" aria-hidden="true">search</span>
        <input id="filter-dashboard" data-filter="#tbl-sewa-aktif" type="search" placeholder="Cari pelanggan atau no..."
               class="w-full pl-9 pr-3 py-1.5 rounded bg-surface-container-low border border-outline-variant font-body text-body-sm text-on-surface placeholder:text-on-surface-variant focus:bg-surface-container focus:border-primary focus:ring-1 focus:ring-primary">
      </div>
    </div>

    <div class="overflow-x-auto">
      <table id="tbl-sewa-aktif" class="w-full text-left border-collapse">
        <thead class="bg-surface-container-low/70 border-b border-outline-variant">
        <tr>
          <th class="px-gutter-md py-3.5 font-label text-label-md text-on-surface-variant">No</th>
          <th class="px-gutter-md py-3.5 font-label text-label-md text-on-surface-variant">Pelanggan</th>
          <th class="px-gutter-md py-3.5 font-label text-label-md text-on-surface-variant">Tanggal sewa</th>
          <th class="px-gutter-md py-3.5 font-label text-label-md text-on-surface-variant">Jatuh tempo</th>
          <th class="px-gutter-md py-3.5 font-label text-label-md text-on-surface-variant">Status</th>
        </tr>
        </thead>
        <tbody class="divide-y divide-outline-variant/70">
        <?php foreach ($penyewaanAktif as $item): ?>
          <?php $isTelat = (int) $item['telat'] > 0; ?>
          <tr class="hover:bg-surface-container-low/60 transition-colors duration-state-change">
            <td class="px-gutter-md py-4 font-mono text-mono-sm text-primary tabular-nums">#<?= e($item['id_sewa']) ?></td>
            <td class="px-gutter-md py-4 font-label text-label-lg text-on-surface"><?= e($item['nama_pelanggan']) ?></td>
            <td class="px-gutter-md py-4 font-body text-body-md text-on-surface-variant tabular-nums"><?= e($item['tgl_sewa']) ?></td>
            <td class="px-gutter-md py-4 font-body text-body-md text-on-surface tabular-nums"><?= e($item['tgl_balikin_rencana']) ?></td>
            <td class="px-gutter-md py-4">
              <?php if ($isTelat): ?>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-danger-container text-on-danger-container font-label text-label-md tabular-nums">
                  <span class="w-1.5 h-1.5 rounded-full bg-danger" aria-hidden="true"></span>
                  Telat <?= e($item['telat']) ?> hari
                </span>
              <?php else: ?>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-success-container text-on-success-container font-label text-label-md">
                  <span class="w-1.5 h-1.5 rounded-full bg-success" aria-hidden="true"></span>
                  Berjalan
                </span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$penyewaanAktif): ?>
          <tr>
            <td colspan="5" class="px-gutter-md py-6 font-body text-body-md text-on-surface-variant">
              Semua barang sudah kembali. Buat transaksi lewat menu Sewa baru.
            </td>
          </tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</section>

<?php include 'footer.php'; ?>