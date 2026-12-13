<?php
require_once 'koneksi.php';
wajib_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validasi_csrf();

    try {
        $modePelanggan = post_string('mode_pelanggan') ?? 'lama';
        $idPelanggan = filter_var(post_string('id_pelanggan'), FILTER_VALIDATE_INT);
        $namaPelangganBaru = trim(post_string('nama_pelanggan_baru') ?? '');
        $noTlpBaru = trim(post_string('no_tlp_baru') ?? '');
        $alamatBaru = trim(post_string('alamat_baru') ?? '');

        $tglSewa = trim(post_string('tgl_sewa') ?? date('Y-m-d'));
        $lamaHari = filter_var(post_string('lama_hari'), FILTER_VALIDATE_INT);
        $jumlahBayar = filter_var(post_string('jumlah_bayar') ?: '0', FILTER_VALIDATE_FLOAT);
        $metodeBayar = post_string('metode_pembayaran') ?? 'tunai';

        $rawBarangIds = $_POST['id_barang'] ?? [];
        $rawJumlahs = $_POST['jumlah'] ?? [];

        $dtSewa = DateTime::createFromFormat('Y-m-d', $tglSewa);
        if (!$dtSewa || $dtSewa->format('Y-m-d') !== $tglSewa) {
            throw new DomainException('Format tanggal sewa tidak valid.');
        }

        if ($lamaHari === false || $lamaHari < 1) {
            throw new DomainException('Lama sewa minimal 1 hari.');
        }

        $dtBalikin = clone $dtSewa;
        $dtBalikin->modify('+' . $lamaHari . ' days');
        $tglBalikin = $dtBalikin->format('Y-m-d');

        if ($jumlahBayar === false || $jumlahBayar < 0) {
            throw new DomainException('Nominal pembayaran tidak valid.');
        }

        if (!in_array($metodeBayar, ['tunai', 'transfer', 'qris'], true)) {
            throw new DomainException('Metode pembayaran tidak valid.');
        }

        if (!is_array($rawBarangIds) || !is_array($rawJumlahs)) {
            throw new DomainException('Data item penyewaan tidak valid.');
        }

        $itemDipilih = [];
        foreach ($rawBarangIds as $idx => $idBrgRaw) {
            $idBrg = filter_var($idBrgRaw, FILTER_VALIDATE_INT);
            $jml = filter_var($rawJumlahs[$idx] ?? 0, FILTER_VALIDATE_INT);
            if ($idBrg !== false && $idBrg > 0 && $jml !== false && $jml > 0) {
                $itemDipilih[$idBrg] = ($itemDipilih[$idBrg] ?? 0) + $jml;
            }
        }

        if (!$itemDipilih) {
            throw new DomainException('Pilih minimal 1 barang dengan jumlah lebih dari 0.');
        }

        $idPetugas = (int) ($_SESSION['user']['id_petugas'] ?? 0);
        if ($idPetugas < 1) {
            throw new DomainException('Sesi petugas tidak valid.');
        }

        $pdo->beginTransaction();

        if ($modePelanggan === 'baru') {
            if ($namaPelangganBaru === '' || $noTlpBaru === '') {
                throw new DomainException('Nama dan no. telepon pelanggan baru wajib diisi.');
            }
            $stmtPlBaru = $pdo->prepare(
                'INSERT INTO pelanggan (nama_pelanggan, alamat, no_tlp) VALUES (?, ?, ?)'
            );
            $stmtPlBaru->execute([
                $namaPelangganBaru,
                $alamatBaru !== '' ? $alamatBaru : null,
                $noTlpBaru,
            ]);
            $idPelangganFix = (int) $pdo->lastInsertId();
        } else {
            if ($idPelanggan === false || $idPelanggan < 1) {
                throw new DomainException('Pilih pelanggan terlebih dahulu.');
            }
            $stmtCekPelanggan = $pdo->prepare('SELECT id_pelanggan FROM pelanggan WHERE id_pelanggan = ?');
            $stmtCekPelanggan->execute([$idPelanggan]);
            if (!$stmtCekPelanggan->fetchColumn()) {
                throw new DomainException('Pelanggan tidak ditemukan.');
            }
            $idPelangganFix = $idPelanggan;
        }

        $barisDetail = [];
        $totalSewa = 0.0;

        foreach ($itemDipilih as $idBrg => $jmlSewa) {
            $stmtBrg = $pdo->prepare(
                'SELECT id_barang, nama_barang, stok, hrg_sewa_hari, kondisi
                 FROM barang
                 WHERE id_barang = ?
                 FOR UPDATE'
            );
            $stmtBrg->execute([$idBrg]);
            $brg = $stmtBrg->fetch();

            if (!$brg) {
                throw new DomainException('Barang #' . $idBrg . ' tidak ditemukan.');
            }
            if ($brg['kondisi'] !== 'baik') {
                throw new DomainException('Barang "' . $brg['nama_barang'] . '" sedang tidak dalam kondisi baik.');
            }
            if ((int) $brg['stok'] < $jmlSewa) {
                throw new DomainException(
                    'Stok "' . $brg['nama_barang'] . '" tidak cukup (tersedia: ' . (int) $brg['stok'] . ').'
                );
            }

            $hargaSatuan = (float) $brg['hrg_sewa_hari'];
            $subtotal = $hargaSatuan * $jmlSewa * $lamaHari;
            $totalSewa += $subtotal;

            $barisDetail[] = [
                'id_barang' => (int) $brg['id_barang'],
                'stok_lama' => (int) $brg['stok'],
                'stok_baru' => (int) $brg['stok'] - $jmlSewa,
                'jumlah' => $jmlSewa,
                'harga_satuan' => $hargaSatuan,
                'subtotal' => $subtotal,
            ];
        }

        // Deposit otomatis 30% dari total sewa seluruh barang
        $depositOtomatis = (int) round(0.30 * $totalSewa);

        $stmtSewa = $pdo->prepare(
            "INSERT INTO penyewaan
                (id_pelanggan, id_petugas, tgl_sewa, tgl_balikin_rencana, tgl_balikin_aktual, deposit, status)
             VALUES (?, ?, ?, ?, NULL, ?, 'berjalan')"
        );
        $stmtSewa->execute([
            $idPelangganFix,
            $idPetugas,
            $tglSewa,
            $tglBalikin,
            $depositOtomatis,
        ]);
        $idSewaBaru = (int) $pdo->lastInsertId();

        $stmtDetail = $pdo->prepare(
            'INSERT INTO detail_sewa (id_sewa, id_barang, jumlah, harga_satuan, subtotal)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmtUpdateStok = $pdo->prepare('UPDATE barang SET stok = ? WHERE id_barang = ?');
        $stmtLogStok = $pdo->prepare(
            'INSERT INTO log_stok (id_barang, stok_lama, stok_baru, keterangan)
             VALUES (?, ?, ?, ?)'
        );

        foreach ($barisDetail as $row) {
            $stmtDetail->execute([
                $idSewaBaru,
                $row['id_barang'],
                $row['jumlah'],
                $row['harga_satuan'],
                $row['subtotal'],
            ]);
            $stmtUpdateStok->execute([$row['stok_baru'], $row['id_barang']]);
            $stmtLogStok->execute([
                $row['id_barang'],
                $row['stok_lama'],
                $row['stok_baru'],
                'Disewakan - penyewaan #' . $idSewaBaru,
            ]);
        }

        if ($jumlahBayar > 0) {
            $stmtBayar = $pdo->prepare(
                'INSERT INTO pembayaran (id_sewa, tanggal, jumlah, metode_pembayaran)
                 VALUES (?, ?, ?, ?)'
            );
            $stmtBayar->execute([
                $idSewaBaru,
                $tglSewa,
                $jumlahBayar,
                $metodeBayar,
            ]);
        }

        $pdo->commit();
        $_SESSION['pesan'] = [
            'success',
            'Transaksi #' . $idSewaBaru . ' berhasil disimpan (' . $lamaHari . ' hari, kembali ' . $tglBalikin . ', deposit 30%: ' . rp($depositOtomatis) . ').',
        ];
        header('Location: invoice.php?id=' . $idSewaBaru);
        exit;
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
        $_SESSION['pesan'] = ['danger', 'Gagal menyimpan transaksi penyewaan.'];
    }

    header('Location: sewa.php');
    exit;
}

$judul = 'Sewa baru';
$daftarPelanggan = $pdo->query(
    'SELECT id_pelanggan, nama_pelanggan, no_tlp FROM pelanggan ORDER BY nama_pelanggan'
)->fetchAll();
$daftarBarang = $pdo->query(
    "SELECT b.id_barang, b.nama_barang, b.stok, b.hrg_sewa_hari, k.nama_kategori
     FROM barang b
     JOIN kategori k USING (id_kategori)
     WHERE b.kondisi = 'baik' AND b.stok > 0
     ORDER BY k.nama_kategori, b.nama_barang"
)->fetchAll();

$today = date('Y-m-d');

include 'header.php';
?>

<header class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-gutter-md">
  <div>
    <h1 class="font-headline text-headline-lg text-on-surface">Transaksi sewa baru</h1>
    <p class="font-body text-body-md text-on-surface-variant mt-0.5">
      Durasi otomatis menghitung tanggal kembali, deposit otomatis 30%, dan dukungan QRIS langsung.
    </p>
  </div>
</header>

<form method="post" action="sewa.php" id="form-sewa-baru" class="flex flex-col gap-gutter-lg">
  <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

  <section aria-label="Data pelanggan dan durasi">
    <article class="bg-surface-container rounded-md border border-outline-variant p-gutter-lg shadow-[0_1px_2px_rgba(16,24,20,0.04),0_8px_24px_-6px_rgba(28,36,32,0.07)] flex flex-col gap-gutter-md">
      <div class="flex flex-wrap items-center justify-between gap-2 pb-gutter-sm border-b border-outline-variant/60">
        <h2 class="font-headline text-headline-md text-on-surface">Pelanggan &amp; lama sewa</h2>
        <div class="inline-flex rounded bg-surface-container-low p-1 border border-outline-variant">
          <label class="cursor-pointer px-3 py-1 rounded font-label text-label-md">
            <input type="radio" name="mode_pelanggan" value="lama" checked class="sr-only peer">
            <span class="peer-checked:bg-primary peer-checked:text-on-primary px-2.5 py-1 rounded block transition-colors">Pelanggan terdaftar</span>
          </label>
          <label class="cursor-pointer px-3 py-1 rounded font-label text-label-md">
            <input type="radio" name="mode_pelanggan" value="baru" class="sr-only peer">
            <span class="peer-checked:bg-primary peer-checked:text-on-primary px-2.5 py-1 rounded block transition-colors">+ Pelanggan baru</span>
          </label>
        </div>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-gutter-md">
        <div id="box-pelanggan-lama" class="sm:col-span-2 flex flex-col gap-1.5">
          <label for="id_pelanggan" class="font-label text-label-md text-on-surface">Pilih pelanggan</label>
          <select id="id_pelanggan" name="id_pelanggan"
                  class="w-full px-3 py-2 rounded bg-surface-container-low border border-outline-variant font-body text-body-md text-on-surface focus:bg-surface-container focus:border-primary focus:ring-1 focus:ring-primary">
            <option value="" disabled selected>Pilih pelanggan</option>
            <?php foreach ($daftarPelanggan as $pl): ?>
              <option value="<?= e($pl['id_pelanggan']) ?>">
                <?= e($pl['nama_pelanggan']) ?> (<?= e($pl['no_tlp']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div id="box-pelanggan-baru" class="hidden sm:col-span-2 grid grid-cols-1 sm:grid-cols-3 gap-gutter-sm">
          <div class="flex flex-col gap-1.5">
            <label for="nama_pelanggan_baru" class="font-label text-label-md text-on-surface">Nama baru</label>
            <input id="nama_pelanggan_baru" name="nama_pelanggan_baru" type="text" placeholder="Nama pelanggan"
                   class="w-full px-3 py-2 rounded bg-surface-container-low border border-outline-variant font-body text-body-md text-on-surface">
          </div>
          <div class="flex flex-col gap-1.5">
            <label for="no_tlp_baru" class="font-label text-label-md text-on-surface">No. HP</label>
            <input id="no_tlp_baru" name="no_tlp_baru" type="text" placeholder="08xxxxxxxxxx"
                   class="w-full px-3 py-2 rounded bg-surface-container-low border border-outline-variant font-body text-body-md text-on-surface tabular-nums">
          </div>
          <div class="flex flex-col gap-1.5">
            <label for="alamat_baru" class="font-label text-label-md text-on-surface">Alamat (opsional)</label>
            <input id="alamat_baru" name="alamat_baru" type="text" placeholder="Alamat"
                   class="w-full px-3 py-2 rounded bg-surface-container-low border border-outline-variant font-body text-body-md text-on-surface">
          </div>
        </div>

        <div class="flex flex-col gap-1.5">
          <label for="tgl_sewa" class="font-label text-label-md text-on-surface">Tanggal mulai sewa</label>
          <input id="tgl_sewa" name="tgl_sewa" type="date" value="<?= e($today) ?>" required
                 class="w-full px-3 py-2 rounded bg-surface-container-low border border-outline-variant font-body text-body-md text-on-surface tabular-nums focus:bg-surface-container focus:border-primary focus:ring-1 focus:ring-primary">
        </div>

        <div class="flex flex-col gap-1.5">
          <label for="lama_hari" class="font-label text-label-md text-on-surface">Lama sewa (hari)</label>
          <div class="flex items-center gap-2">
            <input id="lama_hari" name="lama_hari" type="number" min="1" value="1" required
                   class="w-24 px-3 py-2 rounded bg-surface-container-low border border-outline-variant font-body text-body-md text-on-surface tabular-nums focus:bg-surface-container focus:border-primary focus:ring-1 focus:ring-primary">
            <span id="info-tgl-kembali" class="font-body text-body-sm text-on-surface-variant tabular-nums">
              Kembali: <?= e(date('Y-m-d', strtotime($today . ' +1 day'))) ?>
            </span>
          </div>
        </div>
      </div>
    </article>
  </section>

  <section aria-label="Pilih perlengkapan sewa">
    <article class="bg-surface-container rounded-md border border-outline-variant shadow-[0_1px_2px_rgba(16,24,20,0.04),0_8px_24px_-6px_rgba(28,36,32,0.07)] overflow-hidden">
      <div class="px-gutter-lg py-gutter-md border-b border-outline-variant flex flex-col sm:flex-row sm:items-center sm:justify-between gap-gutter-sm">
        <div>
          <h2 class="font-headline text-headline-md text-on-surface">Daftar barang tersedia</h2>
          <p class="font-body text-body-sm text-on-surface-variant">Isi jumlah unit yang ingin disewakan.</p>
        </div>
        <div class="relative w-full sm:w-64">
          <span class="material-symbols-outlined text-[18px] text-on-surface-variant absolute left-3 top-1/2 -translate-y-1/2" aria-hidden="true">search</span>
          <label class="sr-only" for="filter-sewa-barang">Cari barang sewa</label>
          <input id="filter-sewa-barang" data-filter="#tbl-sewa-barang" type="search" placeholder="Cari barang atau kategori..."
                 class="w-full pl-9 pr-3 py-1.5 rounded bg-surface-container-low border border-outline-variant font-body text-body-sm text-on-surface placeholder:text-on-surface-variant focus:bg-surface-container focus:border-primary focus:ring-1 focus:ring-primary">
        </div>
      </div>

      <div class="overflow-x-auto">
        <table id="tbl-sewa-barang" class="w-full text-left border-collapse">
          <thead class="bg-surface-container-low/70 border-b border-outline-variant">
          <tr>
            <th scope="col" class="px-gutter-lg py-3.5 font-label text-label-md text-on-surface-variant">Barang</th>
            <th scope="col" class="px-gutter-md py-3.5 font-label text-label-md text-on-surface-variant">Kategori</th>
            <th scope="col" class="px-gutter-md py-3.5 text-right font-label text-label-md text-on-surface-variant">Stok siap</th>
            <th scope="col" class="px-gutter-md py-3.5 text-right font-label text-label-md text-on-surface-variant">Harga/hari</th>
            <th scope="col" class="px-gutter-lg py-3.5 text-right font-label text-label-md text-on-surface-variant">Jumlah sewa</th>
          </tr>
          </thead>
          <tbody class="divide-y divide-outline-variant/70">
          <?php foreach ($daftarBarang as $brg): ?>
            <tr class="hover:bg-surface-container-low/60 transition-colors duration-state-change">
              <td class="px-gutter-lg py-3.5 font-label text-label-lg text-on-surface"><?= e($brg['nama_barang']) ?></td>
              <td class="px-gutter-md py-3.5 font-body text-body-md text-on-surface-variant"><?= e($brg['nama_kategori']) ?></td>
              <td class="px-gutter-md py-3.5 text-right font-body text-body-md text-on-surface tabular-nums"><?= e($brg['stok']) ?></td>
              <td class="px-gutter-md py-3.5 text-right font-label text-label-lg text-on-surface tabular-nums"
                  data-harga="<?= e($brg['hrg_sewa_hari']) ?>"><?= e(rp($brg['hrg_sewa_hari'])) ?></td>
              <td class="px-gutter-lg py-3.5 text-right">
                <input type="hidden" name="id_barang[]" value="<?= e($brg['id_barang']) ?>">
                <input type="number" name="jumlah[]" min="0" max="<?= e($brg['stok']) ?>" value="0" aria-label="Jumlah sewa <?= e($brg['nama_barang']) ?>"
                       class="item-qty w-24 px-2.5 py-1.5 rounded bg-surface-container-low border border-outline-variant font-body text-body-md text-on-surface text-right tabular-nums focus:bg-surface-container focus:border-primary focus:ring-1 focus:ring-primary">
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$daftarBarang): ?>
            <tr>
              <td colspan="5" class="px-gutter-lg py-6 font-body text-body-md text-on-surface-variant">
                Tidak ada barang kondisi baik yang stoknya tersedia.
              </td>
            </tr>
          <?php endif; ?>
          </tbody>
        </table>
      </div>
    </article>
  </section>

  <section aria-label="Deposit otomatis 30%, pembayaran, dan estimasi">
    <article class="bg-surface-container rounded-md border border-outline-variant p-gutter-lg shadow-[0_1px_2px_rgba(16,24,20,0.04),0_8px_24px_-6px_rgba(28,36,32,0.07)] flex flex-col gap-gutter-md">
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-gutter-md items-end">
        <div class="flex flex-col gap-1.5">
          <label for="deposit" class="font-label text-label-md text-on-surface">Deposit (30%)</label>
          <input id="deposit" name="deposit" type="number" min="0" value="0" readonly
                 class="w-full px-3 py-2 rounded bg-primary-container/60 border border-outline-variant font-label text-label-lg text-primary tabular-nums cursor-not-allowed focus:outline-none">
        </div>

        <div class="flex flex-col gap-1.5">
          <label for="jumlah_bayar" class="font-label text-label-md text-on-surface">Pembayaran awal (Rp)</label>
          <input id="jumlah_bayar" name="jumlah_bayar" type="number" min="0" step="1000" value="0"
                 class="w-full px-3 py-2 rounded bg-surface-container-low border border-outline-variant font-body text-body-md text-on-surface tabular-nums focus:bg-surface-container focus:border-primary focus:ring-1 focus:ring-primary">
        </div>

        <div class="flex flex-col gap-1.5">
          <label for="metode_pembayaran" class="font-label text-label-md text-on-surface">Metode bayar</label>
          <select id="metode_pembayaran" name="metode_pembayaran"
                  class="w-full px-3 py-2 rounded bg-surface-container-low border border-outline-variant font-body text-body-md text-on-surface focus:bg-surface-container focus:border-primary focus:ring-1 focus:ring-primary">
            <option value="tunai">Tunai</option>
            <option value="transfer">Transfer</option>
            <option value="qris">QRIS</option>
          </select>
        </div>

        <div class="sm:col-span-2 flex flex-col gap-1.5">
          <span class="font-label text-label-md text-on-surface-variant">Estimasi total sewa</span>
          <div id="estimasi-total" class="h-10 px-3 rounded bg-surface-container-low border border-outline-variant flex items-center justify-between font-label text-label-lg text-primary tabular-nums">
            <span>Rp 0</span>
            <span id="estimasi-hari" class="font-body text-body-sm text-on-surface-variant">1 hari</span>
          </div>
        </div>
      </div>

      <div id="panel-qris" class="hidden p-gutter-md rounded-md bg-surface-container-low border border-outline-variant flex flex-col sm:flex-row items-center gap-gutter-md">
        <div id="qris-canvas-box" class="bg-white p-2.5 rounded border border-outline-variant shrink-0"></div>
        <div class="flex flex-col gap-1 text-center sm:text-left">
          <span class="font-label text-label-md text-primary uppercase tracking-wide">Pembayaran QRIS</span>
          <p class="font-body text-body-md text-on-surface">
            Scan kode QR di samping untuk membayar sebesar <strong id="qris-nominal" class="tabular-nums">Rp 0</strong>.
          </p>
          <p class="font-body text-body-sm text-on-surface-variant">
            Setelah pembayaran diterima, klik tombol <strong>Simpan penyewaan</strong>.
          </p>
        </div>
      </div>

      <div class="mt-gutter-sm pt-gutter-md border-t border-outline-variant/60 flex flex-wrap items-center justify-end gap-gutter-sm">
        <a href="index.php" class="inline-flex items-center justify-center px-gutter-md py-2.5 rounded bg-surface-container text-on-surface border border-outline-variant hover:bg-surface-container-low font-label text-label-lg transition-colors duration-state-change">
          Batal
        </a>
        <button type="submit"
                class="inline-flex items-center justify-center gap-gutter-sm px-gutter-lg py-2.5 rounded bg-accent text-on-accent hover:bg-accent/90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 font-label text-label-lg transition-colors duration-state-change shadow-[0_1px_2px_rgba(16,24,20,0.08)]">
          <span class="material-symbols-outlined text-[18px]" aria-hidden="true">check_circle</span>
          <span>Simpan penyewaan</span>
        </button>
      </div>
    </article>
  </section>
</form>

<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
(function () {
  const radiosMode = document.querySelectorAll('input[name="mode_pelanggan"]');
  const boxLama = document.getElementById('box-pelanggan-lama');
  const boxBaru = document.getElementById('box-pelanggan-baru');

  radiosMode.forEach((radio) => {
    radio.addEventListener('change', () => {
      const isBaru = radio.value === 'baru' && radio.checked;
      boxLama?.classList.toggle('hidden', isBaru);
      boxBaru?.classList.toggle('hidden', !isBaru);
    });
  });

  const tglSewaEl = document.getElementById('tgl_sewa');
  const lamaHariEl = document.getElementById('lama_hari');
  const infoKembaliEl = document.getElementById('info-tgl-kembali');
  const totalEl = document.getElementById('estimasi-total')?.firstElementChild;
  const hariEl = document.getElementById('estimasi-hari');
  const depositEl = document.getElementById('deposit');
  const bayarEl = document.getElementById('jumlah_bayar');
  const metodeEl = document.getElementById('metode_pembayaran');
  const panelQris = document.getElementById('panel-qris');
  const qrisNominalEl = document.getElementById('qris-nominal');
  const qrisBox = document.getElementById('qris-canvas-box');

  function updateTanggalKembali() {
    const hari = Math.max(1, parseInt(lamaHariEl?.value || '1', 10) || 1);
    if (!tglSewaEl?.value) return hari;
    const base = new Date(tglSewaEl.value + 'T00:00:00');
    if (Number.isNaN(base.getTime())) return hari;
    base.setDate(base.getDate() + hari);
    const yyyy = base.getFullYear();
    const mm = String(base.getMonth() + 1).padStart(2, '0');
    const dd = String(base.getDate()).padStart(2, '0');
    if (infoKembaliEl) {
      infoKembaliEl.textContent = `Kembali: ${yyyy}-${mm}-${dd}`;
    }
    return hari;
  }

  function renderQris(nominal) {
    if (!panelQris || !qrisBox || !qrisNominalEl) return;
    const isQris = metodeEl?.value === 'qris';
    panelQris.classList.toggle('hidden', !isQris);
    qrisNominalEl.textContent = 'Rp ' + Math.round(nominal).toLocaleString('id-ID');

    if (!isQris) return;
    const payload = `SEWA-CAMPING|NOMINAL:${Math.round(nominal)}|TGL:${tglSewaEl?.value || ''}`;
    qrisBox.innerHTML = '';
    if (typeof QRCode !== 'undefined') {
      new QRCode(qrisBox, {
        text: payload,
        width: 128,
        height: 128
      });
    } else {
      qrisBox.innerHTML = `<div class="w-32 h-32 flex items-center justify-center text-xs text-center font-mono">QRIS<br>Rp ${Math.round(nominal).toLocaleString('id-ID')}</div>`;
    }
  }

  function updateEstimasi() {
    const hari = updateTanggalKembali();
    let subtotalSemua = 0;

    document.querySelectorAll('#tbl-sewa-barang tbody tr').forEach((tr) => {
      const qty = parseInt(tr.querySelector('.item-qty')?.value || '0', 10);
      const harga = parseFloat(tr.querySelector('[data-harga]')?.dataset.harga || '0');
      if (qty > 0 && harga > 0) {
        subtotalSemua += qty * harga * hari;
      }
    });

    const totalBulat = Math.round(subtotalSemua);
    const deposit30 = Math.round(0.30 * totalBulat);

    if (totalEl) {
      totalEl.textContent = 'Rp ' + totalBulat.toLocaleString('id-ID');
    }
    if (hariEl) {
      hariEl.textContent = hari + ' hari';
    }
    if (depositEl) {
      depositEl.value = deposit30;
    }

    const nominalBayar = parseFloat(bayarEl?.value || '0') || totalBulat;
    renderQris(nominalBayar);
  }

  document.querySelectorAll('.item-qty').forEach((el) => el.addEventListener('input', updateEstimasi));
  tglSewaEl?.addEventListener('change', updateEstimasi);
  lamaHariEl?.addEventListener('input', updateEstimasi);
  bayarEl?.addEventListener('input', updateEstimasi);
  metodeEl?.addEventListener('change', updateEstimasi);
  updateEstimasi();
})();
</script>

<?php include 'footer.php'; ?>