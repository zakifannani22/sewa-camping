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

$totalJenis = count($barang);
$totalStok = 0;
foreach ($barang as $row) {
    $totalStok += (int) ($row['stok'] ?? 0);
}

include 'header.php';
?>

<header class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-gutter-md">
  <div>
    <h1 class="font-headline text-headline-lg text-on-surface">Manajemen barang</h1>
    <p class="font-body text-body-md text-on-surface-variant mt-0.5">
      Kelola daftar perlengkapan camping, jumlah stok, tarif sewa harian, dan kondisi unit.
    </p>
  </div>
  <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full bg-primary-container text-on-primary-container self-start sm:self-auto">
    <span class="material-symbols-outlined text-[16px]" aria-hidden="true">inventory_2</span>
    <span class="font-label text-label-md tabular-nums"><?= e($totalJenis) ?> jenis alat · <?= e($totalStok) ?> unit</span>
  </div>
</header>

<?php if ($admin): ?>
  <section aria-label="Formulir tambah barang">
    <article class="bg-surface-container rounded-md border border-outline-variant p-gutter-lg shadow-[0_1px_2px_rgba(16,24,20,0.04),0_8px_24px_-6px_rgba(28,36,32,0.07)]">
      <header class="flex items-center justify-between gap-gutter-sm mb-gutter-md pb-gutter-sm border-b border-outline-variant/60">
        <div>
          <h2 class="font-headline text-headline-md text-on-surface">Tambah barang baru</h2>
          <p class="font-body text-body-sm text-on-surface-variant">Khusus admin · Masukkan rincian perlengkapan yang siap disewakan.</p>
        </div>
      </header>

      <form method="post" action="barang.php" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-gutter-md items-end">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

        <div class="sm:col-span-2 lg:col-span-3 flex flex-col gap-1.5">
          <label for="nama_barang" class="font-label text-label-md text-on-surface">Nama barang</label>
          <input id="nama_barang" name="nama_barang" type="text" required placeholder="Contoh: Tenda Dome 4 Orang"
                 class="w-full px-3 py-2 rounded bg-surface-container-low border border-outline-variant font-body text-body-md text-on-surface placeholder:text-on-surface-variant focus:bg-surface-container focus:border-primary focus:ring-1 focus:ring-primary">
        </div>

        <div class="lg:col-span-2 flex flex-col gap-1.5">
          <label for="id_kategori" class="font-label text-label-md text-on-surface">Kategori</label>
          <select id="id_kategori" name="id_kategori" required
                  class="w-full px-3 py-2 rounded bg-surface-container-low border border-outline-variant font-body text-body-md text-on-surface focus:bg-surface-container focus:border-primary focus:ring-1 focus:ring-primary">
            <option value="" disabled selected>Pilih kategori</option>
            <?php foreach ($kategori as $item): ?>
              <option value="<?= e($item['id_kategori']) ?>"><?= e($item['nama_kategori']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="lg:col-span-1 flex flex-col gap-1.5">
          <label for="stok" class="font-label text-label-md text-on-surface">Stok</label>
          <input id="stok" name="stok" type="number" min="0" value="1" required
                 class="w-full px-3 py-2 rounded bg-surface-container-low border border-outline-variant font-body text-body-md text-on-surface tabular-nums focus:bg-surface-container focus:border-primary focus:ring-1 focus:ring-primary">
        </div>

        <div class="lg:col-span-2 flex flex-col gap-1.5">
          <label for="harga" class="font-label text-label-md text-on-surface">Harga/hari</label>
          <div class="relative">
            <span class="font-body text-body-sm text-on-surface-variant absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none">Rp</span>
            <input id="harga" name="harga" type="number" min="1" step="1" placeholder="50000" required
                   class="w-full pl-9 pr-3 py-2 rounded bg-surface-container-low border border-outline-variant font-body text-body-md text-on-surface tabular-nums placeholder:text-on-surface-variant focus:bg-surface-container focus:border-primary focus:ring-1 focus:ring-primary">
          </div>
        </div>

        <div class="lg:col-span-2 flex flex-col gap-1.5">
          <label for="kondisi" class="font-label text-label-md text-on-surface">Kondisi</label>
          <select id="kondisi" name="kondisi" required
                  class="w-full px-3 py-2 rounded bg-surface-container-low border border-outline-variant font-body text-body-md text-on-surface focus:bg-surface-container focus:border-primary focus:ring-1 focus:ring-primary">
            <option value="baik">Baik</option>
            <option value="perawatan">Perawatan</option>
            <option value="rusak">Rusak</option>
          </select>
        </div>

        <div class="sm:col-span-2 lg:col-span-2 flex">
          <button type="submit"
                  class="w-full h-10 inline-flex items-center justify-center gap-gutter-sm px-gutter-md rounded bg-accent text-on-accent hover:bg-accent/90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 transition-colors duration-state-change shadow-[0_1px_2px_rgba(16,24,20,0.08)]">
            <span class="material-symbols-outlined text-[18px]" aria-hidden="true">add</span>
            <span class="font-label text-label-lg">Tambah barang</span>
          </button>
        </div>
      </form>
    </article>
  </section>
<?php endif; ?>

<section aria-label="Daftar inventaris barang" class="flex flex-col gap-gutter-md">
  <div class="px-gutter-md py-3 rounded-md bg-surface-container-low border border-outline-variant flex flex-col sm:flex-row sm:items-center sm:justify-between gap-gutter-sm">
    <div class="relative w-full sm:w-80">
      <span class="material-symbols-outlined text-[18px] text-on-surface-variant absolute left-3 top-1/2 -translate-y-1/2" aria-hidden="true">search</span>
      <label class="sr-only" for="filter-barang">Cari barang</label>
      <input id="filter-barang" data-filter="#tbl" type="search" placeholder="Cari di tabel..."
             class="w-full pl-9 pr-3 py-2 rounded bg-surface-container border border-outline-variant font-body text-body-sm text-on-surface placeholder:text-on-surface-variant focus:border-primary focus:ring-1 focus:ring-primary">
    </div>
  </div>

  <div class="bg-surface-container rounded-md border border-outline-variant shadow-[0_1px_2px_rgba(16,24,20,0.04),0_8px_24px_-6px_rgba(28,36,32,0.07)] overflow-hidden">
    <div class="overflow-x-auto">
      <table id="tbl" class="w-full text-left border-collapse">
        <thead class="bg-surface-container-low/70 border-b border-outline-variant">
        <tr>
          <th scope="col" class="px-gutter-lg py-3.5 font-label text-label-md text-on-surface-variant">Barang</th>
          <th scope="col" class="px-gutter-md py-3.5 font-label text-label-md text-on-surface-variant">Kategori</th>
          <th scope="col" class="px-gutter-md py-3.5 text-right font-label text-label-md text-on-surface-variant">Stok</th>
          <th scope="col" class="px-gutter-md py-3.5 text-right font-label text-label-md text-on-surface-variant">Harga/hari</th>
          <th scope="col" class="px-gutter-md py-3.5 font-label text-label-md text-on-surface-variant">Kondisi</th>
          <?php if ($admin): ?>
            <th scope="col" class="px-gutter-lg py-3.5 text-right font-label text-label-md text-on-surface-variant">Aksi</th>
          <?php endif; ?>
        </tr>
        </thead>
        <tbody class="divide-y divide-outline-variant/70">
        <?php foreach ($barang as $item): ?>
          <?php
          $kondisiVal = (string) ($item['kondisi'] ?? 'baik');
          $badgeClass = $kondisiVal === 'baik'
              ? 'bg-success-container text-on-success-container'
              : ($kondisiVal === 'rusak'
                  ? 'bg-danger-container text-on-danger-container'
                  : 'bg-warning-container text-on-warning-container');
          $dotClass = $kondisiVal === 'baik'
              ? 'bg-success'
              : ($kondisiVal === 'rusak' ? 'bg-danger' : 'bg-warning');
          ?>
          <tr class="hover:bg-surface-container-low/60 transition-colors duration-state-change">
            <td class="px-gutter-lg py-4 font-label text-label-lg text-on-surface"><?= e($item['nama_barang']) ?></td>
            <td class="px-gutter-md py-4 font-body text-body-md text-on-surface-variant"><?= e($item['nama_kategori']) ?></td>
            <td class="px-gutter-md py-4 text-right font-body text-body-md text-on-surface tabular-nums"><?= e($item['stok']) ?></td>
            <td class="px-gutter-md py-4 text-right font-label text-label-lg text-on-surface tabular-nums"><?= e(rp($item['hrg_sewa_hari'])) ?></td>
            <td class="px-gutter-md py-4">
              <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full <?= e($badgeClass) ?>">
                <span class="w-1.5 h-1.5 rounded-full <?= e($dotClass) ?>" aria-hidden="true"></span>
                <span class="font-label text-label-md"><?= e($kondisiVal) ?></span>
              </span>
            </td>
            <?php if ($admin): ?>
              <td class="px-gutter-lg py-4 text-right">
                <form method="post" action="barang.php" onsubmit="return confirm('Hapus barang ini?')" class="inline">
                  <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                  <button type="submit" name="hapus" value="<?= e($item['id_barang']) ?>"
                          class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded text-on-surface-variant hover:bg-danger-container hover:text-on-danger-container font-label text-label-md transition-colors duration-state-change">
                    <span class="material-symbols-outlined text-[16px]" aria-hidden="true">delete</span>
                    <span>Hapus</span>
                  </button>
                </form>
              </td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
        <?php if (!$barang): ?>
          <tr>
            <td colspan="<?= $admin ? 6 : 5 ?>" class="px-gutter-lg py-6 font-body text-body-md text-on-surface-variant">
              Belum ada data barang.
            </td>
          </tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</section>

<?php include 'footer.php'; ?>