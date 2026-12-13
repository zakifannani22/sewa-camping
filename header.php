<?php
require_once 'koneksi.php';
wajib_login();

$halamanAktif = basename($_SERVER['PHP_SELF'] ?? '');
$menu = [
    'index.php' => ['label' => 'Dashboard', 'icon' => 'dashboard'],
    'barang.php' => ['label' => 'Barang', 'icon' => 'backpack'],
    'pelanggan.php' => ['label' => 'Pelanggan', 'icon' => 'group'],
    'sewa.php' => ['label' => 'Sewa baru', 'icon' => 'add_shopping_cart'],
    'kembali.php' => ['label' => 'Pengembalian', 'icon' => 'assignment_return'],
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

$namaUser = (string) ($_SESSION['user']['nama_petugas'] ?? 'Petugas');
$roleUser = (string) ($_SESSION['user']['role'] ?? 'kasir');
$inisialUser = strtoupper(mb_substr(trim($namaUser), 0, 2) ?: 'PT');

$alertClasses = [
    'success' => 'bg-success-container text-on-success-container border-success/25',
    'danger' => 'bg-danger-container text-on-danger-container border-danger/25',
    'warning' => 'bg-warning-container text-on-warning-container border-warning/25',
    'info' => 'bg-info-container text-on-info-container border-info/25',
];
$alertIcons = [
    'success' => 'check_circle',
    'danger' => 'error',
    'warning' => 'warning',
    'info' => 'info',
];
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($judul ?? 'Sewa Camping') ?> — Sewa Camping</title>
  <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
  <script id="tailwind-config">
  globalThis.tailwind = globalThis.tailwind || {};
  globalThis.tailwind.config = {
    darkMode: 'class',
    theme: {
      extend: {
        colors: {
          'primary': '#1E3F20',
          'on-primary': '#FFFFFF',
          'primary-hover': '#163018',
          'primary-container': '#E4ECE5',
          'on-primary-container': '#1E3F20',
          'accent': '#D96B27',
          'on-accent': '#232323',
          'accent-container': '#FBECE2',
          'on-accent-container': '#7C350B',
          'surface': '#F7F6F2',
          'on-surface': '#18201B',
          'surface-container': '#FFFFFF',
          'surface-container-low': '#ECE9E2',
          'surface-container-high': '#E4ECE5',
          'on-surface-variant': '#525C55',
          'outline': '#C2BBAF',
          'outline-variant': '#DDD7CC',
          'success': '#1E3F20',
          'on-success': '#FFFFFF',
          'success-container': '#E4ECE5',
          'on-success-container': '#1E3F20',
          'warning': '#B45309',
          'on-warning': '#FFFFFF',
          'warning-container': '#FEF3C7',
          'on-warning-container': '#78350F',
          'danger': '#B91C1C',
          'on-danger': '#FFFFFF',
          'danger-container': '#FEE2E2',
          'on-danger-container': '#991B1B',
          'info': '#1E3F20',
          'on-info': '#FFFFFF',
          'info-container': '#E4ECE5',
          'on-info-container': '#1E3F20',
        },
        borderRadius: {
          'sm': '4px',
          'DEFAULT': '8px',
          'md': '12px',
          'lg': '16px',
          'full': '9999px',
        },
        spacing: {
          'gutter-xs': '4px',
          'gutter-sm': '8px',
          'gutter-md': '16px',
          'gutter-lg': '24px',
          'gutter-xl': '32px',
        },
        fontFamily: {
          'display': ['"Figtree"', 'sans-serif'],
          'headline': ['"Figtree"', 'sans-serif'],
          'title': ['"Figtree"', 'sans-serif'],
          'body': ['"Figtree"', 'sans-serif'],
          'label': ['"Figtree"', 'sans-serif'],
          'mono': ['"Spline Sans Mono"', 'monospace'],
        },
        fontSize: {
          'display-md': ['32px', { lineHeight: '38px', letterSpacing: '-0.5px', fontWeight: '700' }],
          'headline-lg': ['24px', { lineHeight: '32px', letterSpacing: '-0.3px', fontWeight: '700' }],
          'headline-md': ['20px', { lineHeight: '28px', letterSpacing: '-0.2px', fontWeight: '600' }],
          'title-md': ['16px', { lineHeight: '24px', letterSpacing: '0px', fontWeight: '600' }],
          'body-md': ['14px', { lineHeight: '20px', letterSpacing: '0px', fontWeight: '400' }],
          'body-sm': ['13px', { lineHeight: '18px', letterSpacing: '0px', fontWeight: '400' }],
          'label-lg': ['14px', { lineHeight: '20px', letterSpacing: '0px', fontWeight: '600' }],
          'label-md': ['12px', { lineHeight: '16px', letterSpacing: '0.2px', fontWeight: '600' }],
          'label-sm': ['11px', { lineHeight: '14px', letterSpacing: '0.3px', fontWeight: '600' }],
          'mono-sm': ['12px', { lineHeight: '16px', letterSpacing: '0px', fontWeight: '500' }],
        },
        transitionDuration: {
          'state-change': '120ms',
          'surface-enter': '220ms',
        },
        transitionTimingFunction: {
          'state-change': 'ease-out',
          'surface-enter': 'cubic-bezier(0.2, 0, 0, 1)',
        },
      },
    },
  };
  </script>
  <link href="https://fonts.googleapis.com/css2?family=Figtree:wght@400;500;600;700&amp;family=Spline+Sans+Mono:wght@500&amp;display=swap" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=block" rel="stylesheet">
  <style>
    .material-symbols-outlined {
      display: inline-block;
      width: 1em;
      height: 1em;
      line-height: 1 !important;
      box-sizing: content-box;
      overflow: hidden;
      white-space: nowrap;
      direction: ltr;
      vertical-align: middle;
    }
  </style>
</head>
<body class="bg-surface text-on-surface font-body antialiased">
<div class="min-h-screen flex flex-col lg:flex-row items-stretch">
  <header class="lg:hidden flex items-center justify-between px-gutter-md py-3 bg-primary text-on-primary border-b border-on-primary/10 sticky top-0 z-30">
    <div class="flex items-center gap-gutter-sm">
      <div class="w-8 h-8 rounded bg-accent text-on-accent flex items-center justify-center shrink-0">
        <span class="material-symbols-outlined text-[20px]" aria-hidden="true">camping</span>
      </div>
      <span class="font-headline text-title-md text-on-primary">Sewa Camping</span>
    </div>
    <button id="mobile-menu-open" type="button" aria-label="Buka menu navigasi" class="inline-flex items-center justify-center w-9 h-9 rounded text-on-primary hover:bg-on-primary/10">
      <span class="material-symbols-outlined text-[22px]" aria-hidden="true">menu</span>
    </button>
  </header>

  <div id="sidebar-backdrop" class="fixed inset-0 bg-on-surface/40 z-40 hidden lg:hidden"></div>

  <aside id="app-sidebar"
         class="fixed inset-y-0 left-0 z-50 w-[240px] shrink-0 bg-primary text-on-primary flex flex-col justify-between h-screen lg:sticky lg:top-0 transform -translate-x-full lg:translate-x-0 transition-transform duration-surface-enter ease-surface-enter border-r border-primary-hover"
         aria-label="Navigasi utama">
    <div class="flex-1 overflow-y-auto">
      <div class="px-gutter-lg py-5 flex items-center justify-between border-b border-on-primary/10">
        <div class="flex items-center gap-3">
          <div class="w-9 h-9 rounded bg-accent text-on-accent flex items-center justify-center shrink-0">
            <span class="material-symbols-outlined text-[20px]" aria-hidden="true">camping</span>
          </div>
          <div>
            <span class="block font-headline text-title-md text-on-primary leading-tight">Sewa Camping</span>
            <span class="block font-body text-label-sm text-on-primary/80">Operasional Gerai</span>
          </div>
        </div>
        <button id="mobile-menu-close" type="button" aria-label="Tutup menu navigasi" class="lg:hidden inline-flex items-center justify-center w-8 h-8 rounded text-on-primary hover:bg-on-primary/10">
          <span class="material-symbols-outlined text-[20px]" aria-hidden="true">close</span>
        </button>
      </div>

      <nav class="px-3 py-gutter-lg flex flex-col gap-1.5">
        <?php foreach ($menu as $file => $itemMenu): ?>
          <?php $aktifMenu = ($halamanAktif === $file); ?>
          <a href="<?= e($file) ?>" <?= $aktifMenu ? 'aria-current="page"' : '' ?>
             class="flex items-center justify-between px-3 py-2.5 rounded transition-colors duration-state-change <?= $aktifMenu ? 'bg-on-primary/15 text-on-primary border border-accent/35' : 'text-on-primary/90 hover:bg-on-primary/10 hover:text-on-primary' ?>">
            <span class="flex items-center gap-3">
              <span class="material-symbols-outlined text-[20px] <?= $aktifMenu ? 'text-accent' : '' ?>"
                    <?= $aktifMenu ? 'style="font-variation-settings: \'FILL\' 1;"' : '' ?>
                    aria-hidden="true"><?= e($itemMenu['icon']) ?></span>
              <span class="font-label text-label-lg"><?= e($itemMenu['label']) ?></span>
            </span>
            <?php if ($aktifMenu): ?>
              <span class="w-1.5 h-1.5 rounded-full bg-accent" aria-hidden="true"></span>
            <?php endif; ?>
          </a>
        <?php endforeach; ?>
      </nav>
    </div>

    <div class="mt-auto p-gutter-md border-t border-on-primary/10 bg-primary-hover/60">
      <div class="flex items-center gap-3 mb-3">
        <div class="w-9 h-9 rounded-full bg-primary-container text-on-primary-container flex items-center justify-center shrink-0">
          <span class="font-label text-label-md"><?= e($inisialUser) ?></span>
        </div>
        <div class="min-w-0 flex-1">
          <p class="font-label text-label-lg text-on-primary truncate"><?= e($namaUser) ?></p>
          <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-primary-container text-on-primary-container font-label text-label-sm"><?= e($roleUser) ?></span>
        </div>
      </div>
      <form method="post" action="logout.php">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <button type="submit" class="w-full flex items-center justify-center gap-2 px-3 py-2 rounded bg-on-primary/10 hover:bg-on-primary/15 text-on-primary transition-colors duration-state-change">
          <span class="material-symbols-outlined text-[18px]" aria-hidden="true">logout</span>
          <span class="font-label text-label-md">Keluar</span>
        </button>
      </form>
    </div>
  </aside>

  <main class="flex-1 min-w-0 px-gutter-md py-gutter-lg sm:px-gutter-lg lg:px-gutter-xl lg:py-gutter-xl">
    <div class="max-w-7xl mx-auto flex flex-col gap-gutter-lg">
      <?php if ($isiPesan !== ''): ?>
        <div role="alert" class="flex items-center gap-gutter-sm px-gutter-md py-3 rounded-md border <?= e($alertClasses[$kelasPesan] ?? $alertClasses['info']) ?>">
          <span class="material-symbols-outlined text-[20px] shrink-0" aria-hidden="true"><?= e($alertIcons[$kelasPesan] ?? 'info') ?></span>
          <span class="font-body text-body-md"><?= e($isiPesan) ?></span>
        </div>
      <?php endif; ?>