<?php

declare(strict_types=1);

require_once __DIR__ . '/db.php';
startAppSession();

if (getCurrentUser() !== null) {
    header('Location: index.php?page=denah');
    exit;
}

$csrfToken = ensureCsrfToken();
$error = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if (!verifyCsrfToken((string) ($_POST['csrf_token'] ?? ''))) {
        $error = 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.';
    } else {
        $stmt = getDatabase()->prepare('SELECT id, password_hash FROM users WHERE username = :username LIMIT 1');
        $stmt->execute(['username' => $username]);
        $user = $stmt->fetch();

        if ($user && is_string($user['password_hash']) && password_verify($password, $user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $user['id'];
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            header('Location: index.php?page=denah');
            exit;
        }

        $error = 'Nama pengguna atau kata sandi tidak sesuai.';
    }
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Login — MBG Clean Control</title>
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
      <h1 class="page-title">Masuk ke sistem</h1>
      <p class="page-subtitle">Masuk untuk membuka denah dan laporan sesuai hak akses akun.</p>

      <?php if (!empty($_SESSION['flash'])): ?>
        <div class="alert-banner alert-success"><?= htmlspecialchars((string) $_SESSION['flash'], ENT_QUOTES, 'UTF-8') ?></div>
        <?php unset($_SESSION['flash']); ?>
      <?php endif; ?>
      <?php if ($error !== ''): ?>
        <div class="alert-banner alert-error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>

      <form method="post" action="login.php" class="auth-form">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
        <label class="field-label" for="username">Nama pengguna</label>
        <input class="notes-input" id="username" name="username" type="text" required maxlength="32" autocomplete="username" value="<?= htmlspecialchars($username, ENT_QUOTES, 'UTF-8') ?>">
        <label class="field-label" for="password">Kata sandi</label>
        <input class="notes-input" id="password" name="password" type="password" required autocomplete="current-password">
        <button class="btn-primary auth-submit" type="submit">Login</button>
      </form>

      <p class="auth-links">
        Akun dikelola oleh Admin. Silakan hubungi Admin untuk pendaftaran.
      </p>
      <?php if (!isAdminSetupComplete()): ?>
        <p class="auth-links"><a class="link-accent" href="setup_admin.php">Siapkan akun admin pertama</a></p>
      <?php endif; ?>
    </section>
  </main>
</body>
</html>
