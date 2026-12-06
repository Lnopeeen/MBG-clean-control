<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db.php';
startAppSession();
$csrfToken = ensureCsrfToken();

$activeNav = $activeNav ?? 'denah';
$pageTitle = $pageTitle ?? 'MBG Clean Control';
$includeChartJs = $includeChartJs ?? false;
$appUser = getCurrentUser();
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
  <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
  <?php if ($includeChartJs): ?>
    <script src="https://cdn.jsdelivr.net/npm/chart.js" defer></script>
  <?php endif; ?>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/app.css">
</head>
<body>
  <header class="app-header">
    <a href="index.php?page=denah" class="brand" aria-label="MBG Clean Control">
      <span class="brand-mark">MB</span>
      <span class="brand-copy">
        <span class="brand-name">MBG Clean Control</span>
        <span class="brand-sub">Forward Chaining Expert System</span>
      </span>
    </a>
    <nav class="main-nav" aria-label="Navigasi utama">
      <?php if ($appUser !== null): ?>
        <a href="index.php?page=denah" class="<?= $activeNav === 'denah' ? 'active' : '' ?>">Denah Area MBG</a>
        <?php if ($appUser['role'] !== 'admin'): ?>
          <a href="dashboard.php" class="<?= $activeNav === 'dashboard' ? 'active' : '' ?>">Hasil Laporan</a>
        <?php endif; ?>
        <?php if ($appUser['role'] === 'admin'): ?>
          <a href="rules.php" class="<?= $activeNav === 'rules' ? 'active' : '' ?>">Aturan</a>
          <a href="manage.php" class="<?= $activeNav === 'manage' ? 'active' : '' ?>">Kelola Data</a>
          <a href="cek_sistem.php" class="<?= $activeNav === 'check' ? 'active' : '' ?>">Cek Sistem</a>
        <?php endif; ?>
        <span class="user-nav-label">
          <?= htmlspecialchars((string) $appUser['name'], ENT_QUOTES, 'UTF-8') ?>
          <span><?= $appUser['role'] === 'admin' ? 'Admin' : 'User' ?></span>
        </span>
        <form method="post" action="logout.php" class="logout-form">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
          <button type="submit" class="nav-logout">Keluar</button>
        </form>
      <?php else: ?>
        <a href="login.php">Login</a>
      <?php endif; ?>
    </nav>
  </header>
