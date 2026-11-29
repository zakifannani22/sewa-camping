<?php
require_once 'koneksi.php';

if (!empty($_SESSION['user'])) {
    header('Location: index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validasi_csrf();

    $username = trim(post_string('username') ?? '');
    $password = post_string('password') ?? '';
    $stmt = $pdo->prepare(
        'SELECT id_petugas, nama_petugas, username, password, role
         FROM petugas
         WHERE username = ?'
    );
    $stmt->execute([$username]);
    $petugas = $stmt->fetch();

    if ($petugas && password_verify($password, $petugas['password'])) {
        session_regenerate_id(true);
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $_SESSION['user'] = [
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
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk - Sewa Camping</title>
    <link href="https://fonts.googleapis.com/css2?family=Figtree:wght@400;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            min-height: 100vh;
            background: #1f3d2f;
            font-family: 'Figtree', sans-serif;
        }

        .box {
            max-width: 360px;
            border-top: 6px solid #e9b824;
            border-radius: 6px;
        }
    </style>
</head>
<body class="d-flex align-items-center justify-content-center p-3">
<form method="post" class="box bg-white p-4 w-100">
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
    <h1 class="h4 mb-1">Sewa Camping</h1>
    <p class="text-secondary mb-4">Masuk untuk mengelola penyewaan.</p>
    <?php if ($error !== ''): ?>
        <div class="alert alert-danger"><?= e($error) ?></div>
    <?php endif; ?>

    <label class="form-label" for="username">Username</label>
    <input id="username" name="username" class="form-control mb-3"
           autocomplete="username" required autofocus>

    <label class="form-label" for="password">Password</label>
    <input id="password" name="password" type="password" class="form-control mb-4"
           autocomplete="current-password" required>

    <button class="btn w-100 text-white" style="background: #1f3d2f">Masuk</button>
</form>
</body>
</html>
