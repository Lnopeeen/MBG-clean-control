<?php

declare(strict_types=1);

require_once __DIR__ . '/db.php';
startAppSession();
$currentUser = requireAdmin();
$csrfToken = ensureCsrfToken();

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = (string) ($_POST['csrf_token'] ?? '');
    if (!verifyCsrfToken($submittedToken)) {
        $errors[] = 'Token keamanan (CSRF) tidak valid. Muat ulang halaman.';
    } else {
        $op = (string) ($_POST['op'] ?? '');
        if ($op === 'delete') {
            $ruleId = (int) ($_POST['rule_id'] ?? 0);
            if ($ruleId > 0 && deleteRuleById($ruleId)) {
                $_SESSION['flash'] = "Aturan #{$ruleId} berhasil dihapus dari database.";
                header('Location: rules.php');
                exit;
            }
            $errors[] = 'Aturan tidak ditemukan.';
        }
    }
}

$rules = getAllRules();

function ruleStatusClass(string $status): string
{
    return match (strtolower(trim($status))) {
        'kritis'  => 'status-kritis',
        'bahaya'  => 'status-bahaya',
        'waspada' => 'status-waspada',
        default   => 'status-aman',
    };
}

function ruleStatusIcon(string $status): string
{
    return match (strtolower(trim($status))) {
        'kritis'  => '🔴',
        'bahaya'  => '🟠',
        'waspada' => '🟡',
        default   => '🔵',
    };
}

$activeNav = 'rules';
$pageTitle = 'Basis Aturan — MBG Clean Control';
$includeChartJs = false;
require __DIR__ . '/includes/header.php';
?>
  <main class="page-container">
    <?php if (!empty($_SESSION['flash'])): ?>
      <div class="alert-banner alert-success">
        <?= htmlspecialchars((string) $_SESSION['flash'], ENT_QUOTES, 'UTF-8') ?>
      </div>
      <?php unset($_SESSION['flash']); ?>
    <?php endif; ?>

    <?php if (!empty($errors)): ?>
      <div class="alert-banner alert-error">
        <?php foreach ($errors as $err): ?>
          <div><?= htmlspecialchars($err, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <div class="page-header-row">
      <div>
        <p class="eyebrow">Knowledge Base (DB-Driven)</p>
        <h1 class="page-title">Daftar Aturan Forward Chaining</h1>
        <p class="page-subtitle">Aturan IF–THEN yang digunakan inference engine untuk memetakan indikator ruangan menjadi masalah, confidence, estimasi kerugian, dan solusi.</p>
      </div>
      <div class="btn-group">
        <input id="rules-search" type="search" class="rules-filter-input" placeholder="Cari kode indikator / masalah...">
        <span class="chip-muted">Total: <?= count($rules) ?> aturan</span>
      </div>
    </div>

    <div class="card-white table-card">
      <div class="table-scroll">
        <table class="data-table" id="rules-table">
          <thead>
            <tr>
              <th>ID</th>
              <th>Indikator (IF)</th>
              <th title="Batas minimal bobot indikator yang harus dicentang agar Rule ini dapat dieksekusi oleh sistem.">Min. Bobot</th>
              <th>Kesimpulan Masalah (THEN)</th>
              <th>Status</th>
              <th>Severity</th>
              <th>Kerugian Dasar</th>
              <th>Solusi</th>
              <th class="cell-right">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$rules): ?>
              <tr>
                <td colspan="9" class="cell-empty">
                  Belum ada aturan tersimpan. Jalankan <code>php seed.php</code> atau <code>python create_db.py --reset</code>.
                </td>
              </tr>
            <?php else: ?>
              <?php foreach ($rules as $rule): ?>
                <tr>
                  <td class="cell-mono">#<?= (int) $rule['id'] ?></td>
                  <td><span class="code-pill"><?= htmlspecialchars((string) $rule['indicator_code'], ENT_QUOTES, 'UTF-8') ?></span></td>
                  <td class="cell-nowrap cell-muted">&ge; <?= (int) $rule['indicator_value'] ?></td>
                  <td class="cell-strong"><?= htmlspecialchars((string) $rule['conclusion'], ENT_QUOTES, 'UTF-8') ?></td>
                  <td>
                    <span class="status-badge <?= ruleStatusClass((string) $rule['status_level']) ?>">
                      <?= ruleStatusIcon((string) $rule['status_level']) ?> <?= htmlspecialchars((string) $rule['status_level'], ENT_QUOTES, 'UTF-8') ?>
                    </span>
                  </td>
                  <td class="cell-strong"><?= (int) $rule['severity'] ?></td>
                  <td class="cell-nowrap cell-strong"><?= htmlspecialchars(formatRupiah((int) $rule['kerugian_rp']), ENT_QUOTES, 'UTF-8') ?></td>
                  <td class="cell-wrap-sm"><?= htmlspecialchars((string) $rule['solusi'], ENT_QUOTES, 'UTF-8') ?></td>
                  <td class="cell-nowrap cell-right">
                    <form
                      method="post"
                      action="rules.php"
                      style="display:inline;"
                      onsubmit="return confirm('Yakin ingin menghapus data ini?');"
                    >
                      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                      <input type="hidden" name="op" value="delete">
                      <input type="hidden" name="rule_id" value="<?= (int) $rule['id'] ?>">
                      <button type="submit" class="btn-danger-outline">Hapus</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </main>

  <script>
    document.addEventListener('DOMContentLoaded', function () {
      const searchInput = document.getElementById('rules-search');
      const rows = Array.from(document.querySelectorAll('#rules-table tbody tr'));
      if (!searchInput) return;
      searchInput.addEventListener('input', function () {
        const q = searchInput.value.trim().toLowerCase();
        rows.forEach(function (tr) {
          tr.style.display = (!q || tr.textContent.toLowerCase().includes(q)) ? '' : 'none';
        });
      });
    });
  </script>
  <script src="assets/app.js" defer></script>
</body>
</html>
