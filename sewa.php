<?php
require_once 'koneksi.php';
wajib_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validasi_csrf();

    try {
        $tanggalSewaInput = post_string('tgl_sewa') ?? '';
        $tanggalKembaliInput = post_string('tgl_rencana') ?? '';
        $tanggalSewa = DateTimeImmutable::createFromFormat('!Y-m-d', $tanggalSewaInput);
        $tanggalKembali = DateTimeImmutable::createFromFormat('!Y-m-d', $tanggalKembaliInput);
        $errorSewa = DateTimeImmutable::getLastErrors();
        $errorKembali = DateTimeImmutable::getLastErrors();

        if (!$tanggalSewa || !$tanggalKembali ||
            ($errorSewa !== false && ($errorSewa['warning_count'] || $errorSewa['error_count'])) ||
            ($errorKembali !== false && ($errorKembali['warning_count'] || $errorKembali['error_count'])) ||
            $tanggalSewa->format('Y-m-d') !== $tanggalSewaInput ||
            $tanggalKembali->format('Y-m-d') !== $tanggalKembaliInput) {
            throw new DomainException('Format tanggal tidak valid.');
        }

        $hari = (int) $tanggalSewa->diff($tanggalKembali)->format('%r%a');
        if ($hari < 1) {
            throw new DomainException('Tanggal kembali harus setelah tanggal sewa.');
        }

        $barangInput = $_POST['barang'] ?? null;
        $jumlahInput = $_POST['jumlah'] ?? null;
        if (!is_array($barangInput) || !is_array($jumlahInput)) {
            throw new DomainException('Data barang tidak valid.');
        }

        $items = [];
        foreach ($barangInput as $index => $idInput) {
            if ($idInput === '' || $idInput === null) {
                continue;
            }

            if (!is_string($idInput) || !is_string($jumlahInput[$index] ?? null)) {
                throw new DomainException('Barang dan jumlah harus dipilih dengan benar.');
            }

            $idBarang = filter_var($idInput, FILTER_VALIDATE_INT);
            $jumlah = filter_var($jumlahInput[$index], FILTER_VALIDATE_INT);
            if ($idBarang === false || $idBarang < 1 || $jumlah === false || $jumlah < 1) {
                throw new DomainException('Barang dan jumlah harus dipilih dengan benar.');
            }

            $items[$idBarang] = ($items[$idBarang] ?? 0) + $jumlah;
        }

        if (!$items) {
            throw new DomainException('Pilih minimal satu barang.');
        }
        ksort($items, SORT_NUMERIC);

        $metode = post_string('metode') ?? '';
        if (!in_array($metode, ['tunai', 'transfer', 'qris'], true)) {
            throw new DomainException('Metode pembayaran tidak valid.');
        }

        $idPelangganInput = post_string('id_pelanggan') ?? '';
        $pelangganBaru = $idPelangganInput === 'baru';
        if ($pelangganBaru) {
            $namaBaru = trim(post_string('nama_baru') ?? '');
            $teleponBaru = trim(post_string('tlp_baru') ?? '');
            $alamatBaru = trim(post_string('alamat_baru') ?? '');
            if ($namaBaru === '' || $teleponBaru === '') {
                throw new DomainException('Isi nama dan nomor telepon pelanggan baru.');
            }
        } else {
            $idPelangganInput = filter_var($idPelangganInput, FILTER_VALIDATE_INT);
            if ($idPelangganInput === false || $idPelangganInput < 1) {
                throw new DomainException('Pilih pelanggan yang valid.');
            }
        }

        $pdo->beginTransaction();
        $total = 0;
        $barisSewa = [];

        foreach ($items as $idBarang => $jumlah) {
            $stmt = $pdo->prepare(
                'SELECT id_barang, nama_barang, stok, hrg_sewa_hari, kondisi
                 FROM barang WHERE id_barang = ? FOR UPDATE'
            );
            $stmt->execute([$idBarang]);
            $barang = $stmt->fetch();

            if (!$barang || $barang['kondisi'] !== 'baik') {
                throw new DomainException('Barang tidak ditemukan atau tidak dalam kondisi siap sewa.');
            }
            if ((int) $barang['stok'] < $jumlah) {
                throw new DomainException('Stok ' . $barang['nama_barang'] . ' tidak cukup.');
            }

            $harga = (float) $barang['hrg_sewa_hari'];
            $subtotal = $jumlah * $harga * $hari;
            $total += $subtotal;
            $barisSewa[] = [
                'id_barang' => $idBarang,
                'jumlah' => $jumlah,
                'harga' => $harga,
                'subtotal' => $subtotal,
                'stok_lama' => (int) $barang['stok'],
            ];
        }

        if ($pelangganBaru) {
            $stmt = $pdo->prepare(
                'INSERT INTO pelanggan (nama_pelanggan, alamat, no_tlp) VALUES (?, ?, ?)'
            );
            $stmt->execute([$namaBaru, $alamatBaru, $teleponBaru]);
            $idPelanggan = $pdo->lastInsertId();
        } else {
            $stmt = $pdo->prepare('SELECT id_pelanggan FROM pelanggan WHERE id_pelanggan = ?');
            $stmt->execute([$idPelangganInput]);
            $idPelanggan = $stmt->fetchColumn();
            if (!$idPelanggan) {
                throw new DomainException('Pelanggan tidak ditemukan.');
            }
        }

        $stmt = $pdo->prepare(
            'INSERT INTO penyewaan
                (id_pelanggan, id_petugas, tgl_sewa, tgl_balikin_rencana, deposit, status)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $idPelanggan,
            $_SESSION['user']['id_petugas'],
            $tanggalSewaInput,
            $tanggalKembaliInput,
            round($total * 0.3),
            'berjalan',
        ]);
        $idSewa = $pdo->lastInsertId();

        foreach ($barisSewa as $baris) {
            $stmt = $pdo->prepare(
                'INSERT INTO detail_sewa (id_sewa, id_barang, jumlah, harga_satuan, subtotal)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $idSewa,
                $baris['id_barang'],
                $baris['jumlah'],
                $baris['harga'],
                $baris['subtotal'],
            ]);

            $stmt = $pdo->prepare('UPDATE barang SET stok = stok - ? WHERE id_barang = ?');
            $stmt->execute([$baris['jumlah'], $baris['id_barang']]);

            $stmt = $pdo->prepare(
                'INSERT INTO log_stok (id_barang, stok_lama, stok_baru, keterangan)
                 VALUES (?, ?, ?, ?)'
            );
            $stmt->execute([
                $baris['id_barang'],
                $baris['stok_lama'],
                $baris['stok_lama'] - $baris['jumlah'],
                "Disewa - penyewaan #{$idSewa}",
            ]);
        }

        $stmt = $pdo->prepare(
            'INSERT INTO pembayaran (id_sewa, tanggal, jumlah, metode_pembayaran)
             VALUES (?, CURDATE(), ?, ?)'
        );
        $stmt->execute([$idSewa, $total, $metode]);

        $pdo->commit();
        $_SESSION['pesan'] = [
            'success',
            'Penyewaan #' . $idSewa . ' tersimpan. Total ' . rp($total) .
                ', deposit ' . rp(round($total * 0.3)) . '.',
        ];
        header('Location: index.php');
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
        $_SESSION['pesan'] = ['danger', 'Penyewaan gagal disimpan. Periksa data dan coba lagi.'];
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log($ex->getMessage());
        $_SESSION['pesan'] = ['danger', 'Terjadi kesalahan saat menyimpan penyewaan.'];
    }

    header('Location: sewa.php');
    exit;
}

$judul = 'Sewa baru';
$pelanggan = $pdo->query('SELECT id_pelanggan, nama_pelanggan FROM pelanggan ORDER BY nama_pelanggan')
    ->fetchAll();
$barangTersedia = $pdo->query(
    "SELECT id_barang, nama_barang, stok, hrg_sewa_hari
     FROM barang
     WHERE kondisi = 'baik' AND stok > 0
     ORDER BY nama_barang"
)->fetchAll();
include 'header.php';
?>

<form method="post" class="card card-body">
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
    <div class="row g-3 mb-3">
        <div class="col-md-4">
            <label class="form-label" for="id_pelanggan">Pelanggan</label>
            <select id="id_pelanggan" name="id_pelanggan" class="form-select" required
                    onchange="document.getElementById('pelanggan-baru').classList.toggle('d-none', this.value !== 'baru')">
                <option value="" disabled selected>Pilih pelanggan</option>
                <option value="baru">+ Pelanggan baru</option>
                <?php foreach ($pelanggan as $item): ?>
                    <option value="<?= e($item['id_pelanggan']) ?>"><?= e($item['nama_pelanggan']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label" for="tgl_sewa">Tanggal sewa</label>
            <input id="tgl_sewa" type="date" name="tgl_sewa" class="form-control"
                   value="<?= e(date('Y-m-d')) ?>" required>
        </div>
        <div class="col-md-3">
            <label class="form-label" for="tgl_rencana">Tanggal kembali</label>
            <input id="tgl_rencana" type="date" name="tgl_rencana" class="form-control"
                   value="<?= e(date('Y-m-d', strtotime('+3 days'))) ?>" required>
        </div>
        <div class="col-md-2">
            <label class="form-label" for="metode">Bayar via</label>
            <select id="metode" name="metode" class="form-select" required>
                <option value="tunai">Tunai</option>
                <option value="transfer">Transfer</option>
                <option value="qris">QRIS</option>
            </select>
        </div>
    </div>

    <div id="pelanggan-baru" class="row g-3 mb-3 d-none">
        <div class="col-md-4">
            <label class="form-label" for="nama_baru">Nama pelanggan baru</label>
            <input id="nama_baru" name="nama_baru" class="form-control">
        </div>
        <div class="col-md-3">
            <label class="form-label" for="tlp_baru">No. telepon</label>
            <input id="tlp_baru" name="tlp_baru" class="form-control">
        </div>
        <div class="col-md-5">
            <label class="form-label" for="alamat_baru">Alamat</label>
            <input id="alamat_baru" name="alamat_baru" class="form-control">
        </div>
    </div>

    <div class="mb-3 small">
        Lama sewa cepat:
        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="setHari(1)">1 hari</button>
        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="setHari(2)">2 hari</button>
        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="setHari(3)">3 hari</button>
        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="setHari(7)">7 hari</button>
    </div>

    <h2 class="h6">Barang yang disewa</h2>
    <div id="baris-barang">
        <div class="row g-2 mb-2 item">
            <div class="col-8">
                <select name="barang[]" class="form-select" aria-label="Pilih barang">
                    <option value="">Pilih barang</option>
                    <?php foreach ($barangTersedia as $item): ?>
                        <option value="<?= e($item['id_barang']) ?>"
                                data-harga="<?= e($item['hrg_sewa_hari']) ?>"
                                data-stok="<?= e($item['stok']) ?>">
                            <?= e($item['nama_barang']) ?> (stok <?= e($item['stok']) ?>,
                            <?= e(rp($item['hrg_sewa_hari'])) ?>/hari)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-3">
                <input type="number" name="jumlah[]" min="1" value="1" class="form-control"
                       aria-label="Jumlah">
            </div>
            <div class="col-1">
                <button type="button" class="btn btn-outline-danger w-100" onclick="hapusBaris(this)"
                        aria-label="Hapus baris">&times;</button>
            </div>
        </div>
    </div>

    <div class="alert alert-light border mt-3 mb-2">
        Lama: <b id="ringkasan-hari">-</b> hari &middot;
        Total: <b id="ringkasan-total">Rp 0</b> &middot;
        Deposit 30%: <b id="ringkasan-deposit">Rp 0</b>
    </div>
    <div class="d-flex gap-2 mt-2">
        <button type="button" class="btn btn-outline-secondary" onclick="tambahBaris()">Tambah barang</button>
        <button class="btn btn-pine">Simpan penyewaan</button>
    </div>
    <p class="text-secondary small mt-3 mb-0">
        Deposit otomatis 30% dari total sewa. Pembayaran dicatat lunas pada saat transaksi.
    </p>
</form>

<script>
const formSewa = document.querySelector('form.card');
const formatRupiah = (nilai) => 'Rp ' + Math.round(nilai).toLocaleString('id-ID');

function hitungTotal() {
    const mulai = new Date(formSewa.elements.tgl_sewa.value + 'T00:00:00');
    const selesai = new Date(formSewa.elements.tgl_rencana.value + 'T00:00:00');
    const hari = Math.round((selesai - mulai) / 86400000);
    let total = 0;

    document.querySelectorAll('.item').forEach((baris) => {
        const pilihan = baris.querySelector('select').selectedOptions[0];
        const inputJumlah = baris.querySelector('input');
        inputJumlah.max = pilihan && pilihan.dataset.stok ? pilihan.dataset.stok : '';

        if (pilihan && pilihan.dataset.harga && hari > 0) {
            total += Number(pilihan.dataset.harga) * (Number(inputJumlah.value) || 0) * hari;
        }
    });

    document.getElementById('ringkasan-hari').textContent = hari > 0 ? hari : '-';
    document.getElementById('ringkasan-total').textContent = formatRupiah(total);
    document.getElementById('ringkasan-deposit').textContent = formatRupiah(total * 0.3);
}

function tanggalLokal(tanggal) {
    const tahun = tanggal.getFullYear();
    const bulan = String(tanggal.getMonth() + 1).padStart(2, '0');
    const hari = String(tanggal.getDate()).padStart(2, '0');
    return `${tahun}-${bulan}-${hari}`;
}

function setHari(jumlahHari) {
    const [tahun, bulan, hari] = formSewa.elements.tgl_sewa.value.split('-').map(Number);
    const tanggal = new Date(tahun, bulan - 1, hari);
    tanggal.setDate(tanggal.getDate() + jumlahHari);
    formSewa.elements.tgl_rencana.value = tanggalLokal(tanggal);
    hitungTotal();
}

function tambahBaris() {
    const baris = document.querySelector('.item').cloneNode(true);
    baris.querySelector('select').value = '';
    baris.querySelector('input').value = 1;
    document.getElementById('baris-barang').append(baris);
    hitungTotal();
}

function hapusBaris(tombol) {
    const baris = document.querySelectorAll('.item');
    if (baris.length > 1) {
        tombol.closest('.item').remove();
    } else {
        baris[0].querySelector('select').value = '';
        baris[0].querySelector('input').value = 1;
    }
    hitungTotal();
}

formSewa.addEventListener('input', hitungTotal);
formSewa.addEventListener('change', hitungTotal);
hitungTotal();
</script>

<?php include 'footer.php'; ?>
