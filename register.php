<?php

declare(strict_types=1);

require_once __DIR__ . '/db.php';
startAppSession();

if (getCurrentUser() !== null) {
    header('Location: index.php?page=denah');
    exit;
}

$csrfToken = ensureCsrfToken();
$errors = [];
$name = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim((string) ($_POST['name'] ?? ''));
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $passwordConfirm = (string) ($_POST['password_confirm'] ?? '');

    if (!verifyCsrfToken((string) ($_POST['csrf_token'] ?? ''))) {
        $errors[] = 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.';
    } elseif (mb_strlen($name) < 2 || mb_strlen($name) > 80) {
        $errors[] = 'Nama harus terdiri dari 2 sampai 80 karakter.';
    } elseif (!preg_match('/^[A-Za-z0-9._-]{3,32}$/', $username)) {
        $errors[] = 'Nama pengguna harus 3–32 karakter dan hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung.';
    } elseif (strlen($password) < 10) {
        $errors[] = 'Kata sandi minimal 10 karakter.';
    } elseif ($password !== $passwordConfirm) {
        $errors[] = 'Konfirmasi kata sandi tidak sama.';
    } else {
        try {
            $stmt = getDatabase()->prepare('INSERT INTO users (name, role, username, password_hash) VALUES (:name, \'user\', :username, :password_hash)');
            $stmt->execute([
                'name' => $name,
                'username' => $username,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ]);
            $_SESSION['flash'] = 'Akun berhasil dibuat. Silakan login.';
            header('Location: login.php');
            exit;
        } catch (PDOException $e) {
            if (str_contains(strtolower($e->getMessage()), 'unique')) {
                $errors[] = 'Nama pengguna sudah digunakan.';
            } else {
                throw $e;
            }
        }
    }
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Daftar — MBG Clean Control</title>
  <link rel="stylesheet" href="assets/app.css">
</head>
<body>
  <main class="auth-page">
    <section class="auth-card">
      <a href="login.php" class="brand auth-brand">
        <span class="brand-mark">MB</span>
        <span class="brand-copy">
          <span class="brand-name">MBG Clean Control</span>
          <span class="brand-sub">Forward Chaining Expert System</span>
        </span>
      </a>
      <h1 class="page-title">Daftar akun user</h1>
      <p class="page-subtitle">Akun yang dibuat di halaman ini hanya mendapat role user.</p>

      <?php if ($errors): ?>
        <div class="alert-banner alert-error">
          <?php foreach ($errors as $error): ?>
            <div><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <form method="post" action="register.php" class="auth-form">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
        <label class="field-label" for="name">Nama</label>
        <input class="notes-input" id="name" name="name" type="text" required maxlength="80" autocomplete="name" value="<?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>">
        <label class="field-label" for="username">Nama pengguna</label>
        <input class="notes-input" id="username" name="username" type="text" required minlength="3" maxlength="32" pattern="[A-Za-z0-9._\-]+" autocomplete="username" value="<?= htmlspecialchars($username, ENT_QUOTES, 'UTF-8') ?>">
        <label class="field-label" for="password">Kata sandi (minimal 10 karakter)</label>
        <input class="notes-input" id="password" name="password" type="password" required minlength="10" autocomplete="new-password">
        <label class="field-label" for="password_confirm">Ulangi kata sandi</label>
        <input class="notes-input" id="password_confirm" name="password_confirm" type="password" required minlength="10" autocomplete="new-password">
        <button class="btn-primary auth-submit" type="submit">Buat akun</button>
      </form>

      <p class="auth-links">Sudah punya akun? <a class="link-accent" href="login.php">Login</a></p>
    </section>
  </main>
</body>
</html>
