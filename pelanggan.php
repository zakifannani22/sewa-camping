<?php
require_once 'koneksi.php';
wajib_login();

$admin = ($_SESSION['user']['role'] ?? '') === 'admin';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validasi_csrf();

    try {
        if (isset($_POST['hapus'])) {
            wajib_admin();
            $idPelanggan = filter_var(post_string('hapus'), FILTER_VALIDATE_INT);
            if ($idPelanggan === false || $idPelanggan < 1) {
                throw new DomainException('ID pelanggan tidak valid.');
            }

            $stmt = $pdo->prepare('DELETE FROM pelanggan WHERE id_pelanggan = ?');
            $stmt->execute([$idPelanggan]);
            $_SESSION['pesan'] = ['success', 'Data pelanggan dihapus.'];
        } else {
            $nama = trim(post_string('nama_pelanggan') ?? '');
            $noTlp = trim(post_string('no_tlp') ?? '');
            $alamat = trim(post_string('alamat') ?? '');

            if ($nama === '' || $noTlp === '') {
                throw new DomainException('Nama pelanggan dan nomor telepon wajib diisi.');
            }

            $stmt = $pdo->prepare(
                'INSERT INTO pelanggan (nama_pelanggan, alamat, no_tlp)
                 VALUES (?, ?, ?)'
            );
            $stmt->execute([
                $nama,
                $alamat !== '' ? $alamat : null,
                $noTlp,
            ]);
            $_SESSION['pesan'] = ['success', 'Pelanggan baru ditambahkan.'];
        }
    } catch (DomainException $ex) {
        $_SESSION['pesan'] = ['danger', $ex->getMessage()];
    } catch (PDOException $ex) {
        error_log($ex->getMessage());
        $_SESSION['pesan'] = [
            'danger',
            isset($_POST['hapus'])
                ? 'Pelanggan tidak bisa dihapus karena memiliki riwayat penyewaan.'
                : 'Gagal menyimpan data pelanggan.',
        ];
    }

    header('Location: pelanggan.php');
    exit;
}

$judul = 'Pelanggan';
$pelanggan = $pdo->query(
    'SELECT p.*,
        COUNT(py.id_sewa) AS total_sewa,
        SUM(CASE WHEN py.tgl_balikin_aktual IS NULL THEN 1 ELSE 0 END) AS sewa_aktif
     FROM pelanggan p
     LEFT JOIN penyewaan py USING (id_pelanggan)
     GROUP BY p.id_pelanggan
     ORDER BY p.nama_pelanggan'
)->fetchAll();

include 'header.php';
?>

<header class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-gutter-md">
  <div>
    <h1 class="font-headline text-headline-lg text-on-surface">Data pelanggan</h1>
    <p class="font-body text-body-md text-on-surface-variant mt-0.5">
      Kelola kontak penyewa, alamat, dan riwayat transaksi penyewaan perlengkapan.
    </p>
  </div>
  <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full bg-primary-container text-on-primary-container self-start sm:self-auto">
    <span class="material-symbols-outlined text-[16px]" aria-hidden="true">group</span>
    <span class="font-label text-label-md tabular-nums"><?= e(count($pelanggan)) ?> pelanggan terdaftar</span>
  </div>
</header>

<section aria-label="Formulir tambah pelanggan">
  <article class="bg-surface-container rounded-md border border-outline-variant p-gutter-lg shadow-[0_1px_2px_rgba(16,24,20,0.04),0_8px_24px_-6px_rgba(28,36,32,0.07)]">
    <header class="mb-gutter-md pb-gutter-sm border-b border-outline-variant/60">
      <h2 class="font-headline text-headline-md text-on-surface">Tambah pelanggan</h2>
      <p class="font-body text-body-sm text-on-surface-variant">Catat identitas dan nomor kontak pelanggan sebelum membuat transaksi sewa.</p>
    </header>

    <form method="post" action="pelanggan.php" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-gutter-md items-end">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

      <div class="lg:col-span-3 flex flex-col gap-1.5">
        <label for="nama_pelanggan" class="font-label text-label-md text-on-surface">Nama pelanggan</label>
        <input id="nama_pelanggan" name="nama_pelanggan" type="text" required placeholder="Nama lengkap"
               class="w-full px-3 py-2 rounded bg-surface-container-low border border-outline-variant font-body text-body-md text-on-surface placeholder:text-on-surface-variant focus:bg-surface-container focus:border-primary focus:ring-1 focus:ring-primary">
      </div>

      <div class="lg:col-span-3 flex flex-col gap-1.5">
        <label for="no_tlp" class="font-label text-label-md text-on-surface">No. telepon</label>
        <input id="no_tlp" name="no_tlp" type="text" required placeholder="08xxxxxxxxxx"
               class="w-full px-3 py-2 rounded bg-surface-container-low border border-outline-variant font-body text-body-md text-on-surface tabular-nums placeholder:text-on-surface-variant focus:bg-surface-container focus:border-primary focus:ring-1 focus:ring-primary">
      </div>

      <div class="sm:col-span-2 lg:col-span-4 flex flex-col gap-1.5">
        <label for="alamat" class="font-label text-label-md text-on-surface">Alamat</label>
        <input id="alamat" name="alamat" type="text" placeholder="Alamat domisili / keterangan"
               class="w-full px-3 py-2 rounded bg-surface-container-low border border-outline-variant font-body text-body-md text-on-surface placeholder:text-on-surface-variant focus:bg-surface-container focus:border-primary focus:ring-1 focus:ring-primary">
      </div>

      <div class="sm:col-span-2 lg:col-span-2 flex">
        <button type="submit"
                class="w-full h-10 inline-flex items-center justify-center gap-gutter-sm px-gutter-md rounded bg-accent text-on-accent hover:bg-accent/90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 transition-colors duration-state-change shadow-[0_1px_2px_rgba(16,24,20,0.08)]">
          <span class="material-symbols-outlined text-[18px]" aria-hidden="true">person_add</span>
          <span class="font-label text-label-lg">Simpan</span>
        </button>
      </div>
    </form>
  </article>
</section>

<section aria-label="Daftar pelanggan" class="flex flex-col gap-gutter-md">
  <div class="px-gutter-md py-3 rounded-md bg-surface-container-low border border-outline-variant flex flex-col sm:flex-row sm:items-center sm:justify-between gap-gutter-sm">
    <div class="relative w-full sm:w-80">
      <span class="material-symbols-outlined text-[18px] text-on-surface-variant absolute left-3 top-1/2 -translate-y-1/2" aria-hidden="true">search</span>
      <label class="sr-only" for="filter-pelanggan">Cari pelanggan</label>
      <input id="filter-pelanggan" data-filter="#tbl" type="search" placeholder="Cari nama, telepon, atau alamat..."
             class="w-full pl-9 pr-3 py-2 rounded bg-surface-container border border-outline-variant font-body text-body-sm text-on-surface placeholder:text-on-surface-variant focus:border-primary focus:ring-1 focus:ring-primary">
    </div>
  </div>

  <div class="bg-surface-container rounded-md border border-outline-variant shadow-[0_1px_2px_rgba(16,24,20,0.04),0_8px_24px_-6px_rgba(28,36,32,0.07)] overflow-hidden">
    <div class="overflow-x-auto">
      <table id="tbl" class="w-full text-left border-collapse">
        <thead class="bg-surface-container-low/70 border-b border-outline-variant">
        <tr>
          <th scope="col" class="px-gutter-lg py-3.5 font-label text-label-md text-on-surface-variant">Pelanggan</th>
          <th scope="col" class="px-gutter-md py-3.5 font-label text-label-md text-on-surface-variant">No. telepon</th>
          <th scope="col" class="px-gutter-md py-3.5 font-label text-label-md text-on-surface-variant">Alamat</th>
          <th scope="col" class="px-gutter-md py-3.5 font-label text-label-md text-on-surface-variant">Riwayat sewa</th>
          <?php if ($admin): ?>
            <th scope="col" class="px-gutter-lg py-3.5 text-right font-label text-label-md text-on-surface-variant">Aksi</th>
          <?php endif; ?>
        </tr>
        </thead>
        <tbody class="divide-y divide-outline-variant/70">
        <?php foreach ($pelanggan as $item): ?>
          <?php $punyaAktif = (int) ($item['sewa_aktif'] ?? 0) > 0; ?>
          <tr class="hover:bg-surface-container-low/60 transition-colors duration-state-change">
            <td class="px-gutter-lg py-4 font-label text-label-lg text-on-surface"><?= e($item['nama_pelanggan']) ?></td>
            <td class="px-gutter-md py-4 font-body text-body-md text-on-surface tabular-nums"><?= e($item['no_tlp']) ?></td>
            <td class="px-gutter-md py-4 font-body text-body-md text-on-surface-variant"><?= e($item['alamat'] ?? '-') ?></td>
            <td class="px-gutter-md py-4">
              <div class="flex flex-wrap items-center gap-2">
                <span class="font-body text-body-sm text-on-surface-variant tabular-nums">
                  <?= e((int) ($item['total_sewa'] ?? 0)) ?> transaksi
                </span>
                <?php if ($punyaAktif): ?>
                  <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-warning-container text-on-warning-container font-label text-label-sm tabular-nums">
                    <?= e((int) $item['sewa_aktif']) ?> aktif
                  </span>
                <?php endif; ?>
              </div>
            </td>
            <?php if ($admin): ?>
              <td class="px-gutter-lg py-4 text-right">
                <form method="post" action="pelanggan.php" onsubmit="return confirm('Hapus data pelanggan ini?')" class="inline">
                  <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                  <button type="submit" name="hapus" value="<?= e($item['id_pelanggan']) ?>"
                          class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded text-on-surface-variant hover:bg-danger-container hover:text-on-danger-container font-label text-label-md transition-colors duration-state-change">
                    <span class="material-symbols-outlined text-[16px]" aria-hidden="true">delete</span>
                    <span>Hapus</span>
                  </button>
                </form>
              </td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
        <?php if (!$pelanggan): ?>
          <tr>
            <td colspan="<?= $admin ? 5 : 4 ?>" class="px-gutter-lg py-6 font-body text-body-md text-on-surface-variant">
              Belum ada data pelanggan.
            </td>
          </tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</section>

<?php include 'footer.php'; ?>