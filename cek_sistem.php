<?php

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/forward_chaining.php';
startAppSession();
requireAdmin();

$checks = [];

// 1. PHP Version
$phpOk = version_compare(PHP_VERSION, '8.0.0', '>=');
$checks[] = [
    'name' => 'Versi PHP',
    'status' => $phpOk,
    'detail' => 'PHP ' . PHP_VERSION . ($phpOk ? ' (OK, minimal PHP 8.0)' : ' (Disarankan PHP 8.0+)'),
];

// 2. PDO SQLite Extension
$sqliteOk = extension_loaded('pdo_sqlite');
$checks[] = [
    'name' => 'Ekstensi PDO SQLite',
    'status' => $sqliteOk,
    'detail' => $sqliteOk ? 'Aktif — tidak memerlukan MySQL/XAMPP DB terpisah.' : 'Tidak aktif — aktifkan extension=pdo_sqlite di php.ini.',
];

// 3. Database Connection & Schema
$dbOk = false;
$dbDetail = '';
$roomSummary = [];
try {
    $pdo = getDatabase();
    $roomCount = (int) $pdo->query('SELECT COUNT(*) FROM rooms')->fetchColumn();
    $indTotal = (int) $pdo->query('SELECT COUNT(*) FROM indicators')->fetchColumn();
    $indDistinct = (int) $pdo->query('SELECT COUNT(DISTINCT code) FROM indicators')->fetchColumn();
    $ruleCount = (int) $pdo->query('SELECT COUNT(*) FROM rules')->fetchColumn();
    $reportCount = (int) $pdo->query('SELECT COUNT(*) FROM reports')->fetchColumn();
    $dbOk = ($roomCount === 18 && $indDistinct === 20 && $ruleCount >= 20);
    $dbDetail = "{$roomCount} ruangan, {$indDistinct} indikator unik ({$indTotal} pemetaan per ruangan), {$ruleCount} aturan FC, {$reportCount} laporan tersimpan.";

    $roomSummary = $pdo->query('
        SELECT rm.id, rm.code, rm.name, COUNT(i.id) AS total_ind
        FROM rooms rm
        LEFT JOIN indicators i ON i.room_id = rm.id
        GROUP BY rm.id
        ORDER BY rm.id ASC
    ')->fetchAll();
} catch (Throwable $e) {
    $dbDetail = 'Error: ' . $e->getMessage();
}
$checks[] = [
    'name' => 'Database SQLite & Seed Data',
    'status' => $dbOk,
    'detail' => $dbDetail,
];

// 4. Session & CSRF
$csrfOk = strlen(ensureCsrfToken()) >= 32;
$checks[] = [
    'name' => 'Session & Keamanan CSRF',
    'status' => $csrfOk,
    'detail' => $csrfOk ? 'Session lokal aktif & token CSRF valid.' : 'Gagal membuat session.',
];

// 5. Inference Engine Smoke Test
$fcOk = false;
$fcDetail = '';
try {
    $t1 = cek_aturan([]);
    $t2 = cek_aturan([['indicator_code' => 'SAMPAH_KELUAR_SHIFT', 'status' => 'ya', 'weight' => 1]]);
    $t3 = cek_aturan([['indicator_code' => 'CUC_TANGAN', 'status' => 'ya', 'weight' => 3]]);
    $fcOk = ($t1['status'] === 'Aman' && $t2['problems'][0] === 'Kemacetan sampah' && $t3['status'] === 'Kritis' && $t2['inference_ms'] < 100);
    $fcDetail = sprintf(
        'Engine aktif (%.2f ms): T1=%s (%s%%), T2=%s (%s%%, %s/hari), T3=%s (%s%%, %s/hari).',
        $t2['inference_ms'],
        $t1['status'],
        $t1['confidence_pct'],
        $t2['problems'][0],
        $t2['confidence_pct'],
        formatRupiah($t2['kerugian_rp']),
        $t3['status'],
        $t3['confidence_pct'],
        formatRupiah($t3['kerugian_rp'])
    );
} catch (Throwable $e) {
    $fcDetail = 'Error: ' . $e->getMessage();
}
$checks[] = [
    'name' => 'Inference Engine Forward Chaining',
    'status' => $fcOk,
    'detail' => $fcDetail,
];

$allPassed = !in_array(false, array_column($checks, 'status'), true);

$activeNav = 'check';
$pageTitle = 'Cek Kesiapan Sistem — MBG Clean Control';
$includeChartJs = false;
require __DIR__ . '/includes/header.php';
?>
  <main class="page-container">
    <div class="page-header-row">
      <div>
        <p class="eyebrow">Diagnostik &amp; Verifikasi Otomatis</p>
        <h1 class="page-title">Cek Kesiapan Sistem</h1>
        <p class="page-subtitle">Halaman verifikasi cepat untuk memastikan database, Forward Chaining, dan filter indikator per ruangan siap dipresentasikan.</p>
      </div>
      <div class="btn-group">
        <a href="index.php?page=denah" class="btn-primary">Buka Denah Area MBG</a>
        <a href="dashboard.php" class="btn-secondary">Lihat Dashboard</a>
      </div>
    </div>

    <div class="alert-banner <?= $allPassed ? 'alert-success' : 'alert-error' ?>">
      <?= $allPassed
        ? 'Semua komponen sistem berjalan normal dan siap digunakan tanpa error.'
        : 'Ada komponen yang perlu diperiksa. Lihat detail di bawah.' ?>
    </div>

    <div class="card-white table-card">
      <div class="card-head">
        <h2>Status Komponen Utama</h2>
        <span class="chip-muted"><?= count($checks) ?> pemeriksaan</span>
      </div>
      <div class="table-scroll">
        <table class="data-table">
          <thead>
            <tr>
              <th>Komponen</th>
              <th>Status</th>
              <th>Keterangan</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($checks as $item): ?>
              <tr>
                <td class="cell-strong"><?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?></td>
                <td>
                  <span class="status-badge <?= $item['status'] ? 'status-aman' : 'status-kritis' ?>">
                    <?= $item['status'] ? '✓ SIAP' : '✕ PERLU CEK' ?>
                  </span>
                </td>
                <td class="cell-muted"><?= htmlspecialchars($item['detail'], ENT_QUOTES, 'UTF-8') ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="card-white table-card mt-section">
      <div class="card-head">
        <h2>Ringkasan Filter Indikator per Ruangan (01–18)</h2>
        <span class="chip-muted">Indikator disesuaikan dengan fungsi tiap ruangan</span>
      </div>
      <div class="table-scroll">
        <table class="data-table">
          <thead>
            <tr>
              <th>No</th>
              <th>Kode</th>
              <th>Nama Ruangan</th>
              <th>Jumlah Indikator Relevan</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($roomSummary as $idx => $rm): ?>
              <tr>
                <td class="cell-mono"><?= str_pad((string) ($idx + 1), 2, '0', STR_PAD_LEFT) ?></td>
                <td><span class="code-pill"><?= htmlspecialchars((string) $rm['code'], ENT_QUOTES, 'UTF-8') ?></span></td>
                <td class="cell-strong"><?= htmlspecialchars((string) $rm['name'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><strong><?= (int) $rm['total_ind'] ?></strong> indikator tersaring</td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </main>
  <script src="assets/app.js"></script>
</body>
</html>

