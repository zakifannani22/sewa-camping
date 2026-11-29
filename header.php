<?php
require_once 'koneksi.php';
wajib_login();

$halamanAktif = basename($_SERVER['PHP_SELF'] ?? '');
$menu = [
    'index.php' => 'Dashboard',
    'barang.php' => 'Barang',
    'pelanggan.php' => 'Pelanggan',
    'sewa.php' => 'Sewa baru',
    'kembali.php' => 'Pengembalian',
];

$pesan = $_SESSION['pesan'] ?? null;
unset($_SESSION['pesan']);
$jenisPesan = is_array($pesan) ? ($pesan[0] ?? '') : '';
$isiPesan = is_array($pesan) && is_scalar($pesan[1] ?? null)
    ? (string) $pesan[1]
    : '';
$kelasPesan = in_array($jenisPesan, ['success', 'danger', 'warning', 'info'], true)
    ? $jenisPesan
    : 'info';
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($judul ?? 'Sewa Camping') ?> - Sewa Camping</title>
    <link href="https://fonts.googleapis.com/css2?family=Figtree:wght@400;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        :root {
            --pine: #1f3d2f;
            --ink: #1c2420;
            --stone: #edf0ec;
            --marker: #e9b824;
        }

        body {
            background: var(--stone);
            color: var(--ink);
            font-family: 'Figtree', sans-serif;
        }

        .side {
            position: fixed;
            top: 0;
            left: 0;
            width: 220px;
            min-height: 100vh;
            background: var(--pine);
        }

        .side a {
            display: block;
            padding: .6rem 1.25rem;
            border-left: 4px solid transparent;
            color: #cfdcd2;
            text-decoration: none;
        }

        .side a.on {
            border-left-color: var(--marker);
            background: rgba(255, 255, 255, .1);
            color: #fff;
        }

        .side a:focus-visible,
        .btn:focus-visible {
            outline: 3px solid var(--marker);
            outline-offset: 2px;
        }

        .main {
            max-width: 1100px;
            margin-left: 220px;
            padding: 2rem;
        }

        .stat {
            height: 100%;
            padding: 1rem;
            border-radius: 6px;
            background: #fff;
        }

        .stat b {
            display: block;
            color: var(--pine);
            font-size: 1.75rem;
        }

        .stat.warn b {
            color: #a85400;
        }

        .btn-pine {
            border: 0;
            background: var(--pine);
            color: #fff;
        }

        .btn-pine:hover {
            background: #2b5642;
            color: #fff;
        }

        .card {
            border: 0;
            border-radius: 6px;
        }

        @media (max-width: 768px) {
            .side {
                position: static;
                width: 100%;
                min-height: 0;
            }

            .main {
                margin-left: 0;
                padding: 1rem;
            }
        }
    </style>
</head>
<body>
<nav class="side d-flex flex-column" aria-label="Navigasi utama">
    <div class="p-3 fs-5 fw-bold text-white">Sewa Camping</div>
    <?php foreach ($menu as $file => $namaMenu): ?>
        <a href="<?= e($file) ?>"
           class="<?= $halamanAktif === $file ? 'on' : '' ?>"><?= e($namaMenu) ?></a>
    <?php endforeach; ?>
    <div class="mt-auto p-3 small text-white-50">
        <?= e($_SESSION['user']['nama_petugas'] ?? '') ?>
        (<?= e($_SESSION['user']['role'] ?? '') ?>)
        <form method="post" action="logout.php" class="mt-2">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <button type="submit" class="btn btn-link text-white p-0 text-decoration-none">Keluar</button>
        </form>
    </div>
</nav>

<main class="main">
    <h1 class="h3 mb-4"><?= e($judul ?? 'Sewa Camping') ?></h1>
    <?php if ($isiPesan !== ''): ?>
        <div class="alert alert-<?= e($kelasPesan) ?>"><?= e($isiPesan) ?></div>
    <?php endif; ?>
