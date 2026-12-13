<?php
require_once 'koneksi.php';

if (!empty($_SESSION['user'])) {
    header('Location: index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validasi_csrf();

    $username = trim(post_string('username') ?? '');$password = post_string('password') ?? '';
    $stmt =$pdo->prepare(
        'SELECT id_petugas, nama_petugas, username, password, role
         FROM petugas
         WHERE username = ?'
    );
    $stmt->execute([$username]);
    $petugas =$stmt->fetch();

    if ($petugas && password_verify($password,$petugas['password'])) {
        session_regenerate_id(true);
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));$_SESSION['user'] = [
            'id_petugas' => $petugas['id_petugas'],
            'nama_petugas' => $petugas['nama_petugas'],
            'role' => $petugas['role'],
        ];

        header('Location: index.php');
        exit;
    }

    $error = 'Username atau password salah. Coba lagi.';
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Masuk — Sewa Camping</title>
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
          'headline-lg': ['24px', { lineHeight: '32px', letterSpacing: '-0.3px', fontWeight: '700' }],
          'body-md': ['14px', { lineHeight: '20px', letterSpacing: '0px', fontWeight: '400' }],
          'body-sm': ['13px', { lineHeight: '18px', letterSpacing: '0px', fontWeight: '400' }],
          'label-lg': ['14px', { lineHeight: '20px', letterSpacing: '0px', fontWeight: '600' }],
          'label-md': ['12px', { lineHeight: '16px', letterSpacing: '0.2px', fontWeight: '600' }],
        },
        transitionDuration: {
          'state-change': '120ms',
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
<body class="bg-primary text-on-surface font-body antialiased">
  <main class="min-h-screen w-full flex items-center justify-center px-gutter-md py-gutter-xl relative overflow-hidden"
        style="background-image: radial-gradient(circle at 50% 22%, rgba(217, 107, 39, 0.22), rgba(30, 63, 32, 0) 58%), radial-gradient(circle at 80% 85%, rgba(247, 246, 242, 0.10), rgba(30, 63, 32, 0) 50%);">
    <div class="w-full max-w-[380px] flex flex-col gap-gutter-lg relative z-10">
      <article class="bg-surface-container rounded-md border border-on-primary/15 shadow-[0_2px_6px_rgba(10,20,15,0.16),0_20px_48px_-12px_rgba(10,20,15,0.45)] overflow-hidden">
        <div class="h-1.5 w-full bg-accent" aria-hidden="true"></div>

        <div class="p-gutter-lg sm:p-gutter-xl flex flex-col gap-gutter-lg">
          <header class="flex flex-col items-center text-center gap-gutter-sm">
            <div class="w-12 h-12 rounded-md bg-primary text-accent flex items-center justify-center shadow-[0_2px_6px_rgba(16,24,20,0.15)]">
              <span class="material-symbols-outlined text-[24px]" aria-hidden="true">camping</span>
            </div>
            <div>
              <h1 class="font-headline text-headline-lg text-on-surface">Sewa Camping</h1>
              <p class="font-body text-body-md text-on-surface-variant mt-1">Masuk untuk mengelola penyewaan.</p>
            </div>
          </header>

          <?php if ($error !== ''): ?>
            <div id="login-error-alert" role="alert" class="flex items-start justify-between gap-gutter-sm px-3 py-2.5 rounded bg-danger-container text-on-danger-container border border-danger/20">
              <div class="flex items-start gap-2">
                <span class="material-symbols-outlined text-[18px] shrink-0 mt-0.5" aria-hidden="true">error</span>
                <span class="font-body text-body-sm"><?= e($error) ?></span>
              </div>
              <button id="dismiss-login-error" type="button" aria-label="Tutup pesan kesalahan" class="p-0.5 rounded hover:bg-danger/10 transition-colors duration-state-change shrink-0">
                <span class="material-symbols-outlined text-[16px]" aria-hidden="true">close</span>
              </button>
            </div>
          <?php endif; ?>

          <form method="post" action="login.php" class="flex flex-col gap-gutter-md">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

            <div class="flex flex-col gap-1.5">
              <label for="username" class="font-label text-label-md text-on-surface">Username</label>
              <div class="relative">
                <span class="material-symbols-outlined text-[18px] text-on-surface-variant absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true">person</span>
                <input id="username" name="username" type="text" autocomplete="username" required autofocus
                       placeholder="Masukkan username"
                       class="w-full pl-9 pr-3 py-2.5 rounded bg-surface-container-low border border-outline-variant font-body text-body-md text-on-surface placeholder:text-on-surface-variant focus:bg-surface-container focus:border-primary focus:ring-2 focus:ring-primary/25 focus:outline-none transition-colors duration-state-change">
              </div>
            </div>

            <div class="flex flex-col gap-1.5">
              <label for="password" class="font-label text-label-md text-on-surface">Password</label>
              <div class="relative">
                <span class="material-symbols-outlined text-[18px] text-on-surface-variant absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true">lock</span>
                <input id="password" name="password" type="password" autocomplete="current-password" required
                       placeholder="Masukkan password"
                       class="w-full pl-9 pr-10 py-2.5 rounded bg-surface-container-low border border-outline-variant font-body text-body-md text-on-surface placeholder:text-on-surface-variant focus:bg-surface-container focus:border-primary focus:ring-2 focus:ring-primary/25 focus:outline-none transition-colors duration-state-change">
                <button id="toggle-password-btn" type="button" aria-label="Tampilkan password"
                        class="absolute right-2.5 top-1/2 -translate-y-1/2 p-1 rounded text-on-surface-variant hover:text-on-surface focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary/30">
                  <span id="toggle-password-icon" class="material-symbols-outlined text-[18px]" aria-hidden="true">visibility</span>
                </button>
              </div>
            </div>

            <button type="submit"
                    class="w-full mt-1 inline-flex items-center justify-center gap-gutter-sm px-gutter-md py-2.5 rounded bg-primary text-on-primary hover:bg-primary-hover focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-2 transition-colors duration-state-change shadow-[0_1px_2px_rgba(16,24,20,0.12)]">
              <span class="font-label text-label-lg">Masuk</span>
            </button>
          </form>
        </div>
      </article>

      <p class="text-center font-body text-body-sm text-on-primary/90">
        Portal staf &amp; kasir · Sewa Camping
      </p>
    </div>
  </main>

  <script>
  (function () {
    const errorAlert = document.getElementById('login-error-alert');
    const dismissBtn = document.getElementById('dismiss-login-error');
    const passwordInput = document.getElementById('password');
    const togglePasswordBtn = document.getElementById('toggle-password-btn');
    const togglePasswordIcon = document.getElementById('toggle-password-icon');

    if (dismissBtn && errorAlert) {
      dismissBtn.addEventListener('click', function () {
        errorAlert.classList.add('hidden');
      });
    }

    if (togglePasswordBtn && passwordInput && togglePasswordIcon) {
      togglePasswordBtn.addEventListener('click', function () {
        const isPassword = passwordInput.getAttribute('type') === 'password';
        passwordInput.setAttribute('type', isPassword ? 'text' : 'password');
        togglePasswordIcon.textContent = isPassword ? 'visibility_off' : 'visibility';
        togglePasswordBtn.setAttribute('aria-label', isPassword ? 'Sembunyikan password' : 'Tampilkan password');
      });
    }
  })();