<?php

declare(strict_types=1);

require_once __DIR__ . '/db.php';
startAppSession();
$currentUser = requireLogin();
$csrfToken = ensureCsrfToken();

$rawStartDate = isset($_GET['start_date']) && is_string($_GET['start_date']) ? $_GET['start_date'] : null;
$rawEndDate = isset($_GET['end_date']) && is_string($_GET['end_date']) ? $_GET['end_date'] : null;
$dateError = '';
try {
    [$startDate, $endDate] = normalizeReportDateRange($rawStartDate, $rawEndDate);
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    $dateError = $e->getMessage();
    [$startDate, $endDate] = [null, null];
}

$reports = $dateError === '' ? loadReports(50, $startDate, $endDate) : [];
$stats = $dateError === '' ? getReportStats($startDate, $endDate) : [
    'total' => 0,
    'total_kerugian' => 0,
    'avg_confidence' => 0,
    'status_counts' => ['Kritis' => 0, 'Bahaya' => 0, 'Waspada' => 0, 'Aman' => 0],
    'room_counts' => [],
    'room_kerugian' => [],
    'confidence_buckets' => [
        '0-30% (Belum jelas)' => 0,
        '31-60% (Rendah)' => 0,
        '61-79% (Sedang)' => 0,
        '80-100% (Tinggi)' => 0,
    ],
];
$statusCounts = $stats['status_counts'];
$roomKerugian = $stats['room_kerugian'];
$confidenceBuckets = $stats['confidence_buckets'];
$totalReports = $stats['total'];
$totalKerugian = $stats['total_kerugian'];
$avgConfidence = $stats['avg_confidence'];

function statusMeta(string $status): array
{
    return match (strtolower(trim($status))) {
        'kritis'  => ['class' => 'status-kritis',  'icon' => '🔴'],
        'bahaya'  => ['class' => 'status-bahaya',  'icon' => '🟠'],
        'waspada' => ['class' => 'status-waspada', 'icon' => '🟡'],
        default   => ['class' => 'status-aman',    'icon' => '🔵'],
    };
}

function reportWorkflowStatusMeta(string $status): array
{
    return match (strtolower(trim($status))) {
        'in progress' => ['value' => 'In Progress', 'label' => 'Sedang Dikerjakan', 'class' => 'report-workflow-in-progress'],
        'resolved' => ['value' => 'Resolved', 'label' => 'Selesai', 'class' => 'report-workflow-resolved'],
        default => ['value' => 'Pending', 'label' => 'Menunggu', 'class' => 'report-workflow-pending'],
    };
}

$activeNav = 'dashboard';
$pageTitle = 'Hasil Laporan — MBG Clean Control';
$includeChartJs = true;
require __DIR__ . '/includes/header.php';
?>
  <main class="page-container">
    <?php if (!empty($_SESSION['flash'])): ?>
      <div class="alert-banner alert-success">
        <?= htmlspecialchars((string) $_SESSION['flash'], ENT_QUOTES, 'UTF-8') ?>
      </div>
      <?php unset($_SESSION['flash']); ?>
    <?php endif; ?>

    <?php if (!empty($_SESSION['flash_error'])): ?>
      <div class="alert-banner alert-error">
        <?= htmlspecialchars((string) $_SESSION['flash_error'], ENT_QUOTES, 'UTF-8') ?>
      </div>
      <?php unset($_SESSION['flash_error']); ?>
    <?php endif; ?>

    <div class="page-header-row">
      <div>
        <p class="eyebrow">Monitoring &amp; Analisis Dampak Finansial</p>
        <h1 class="page-title">Dashboard Hasil Laporan</h1>
        <p class="page-subtitle"><?= $currentUser['role'] === 'admin'
          ? 'Ringkasan seluruh laporan user, estimasi kerugian, confidence, dan prioritas tindakan.'
          : 'Ringkasan laporan yang kamu buat, estimasi kerugian, confidence, dan rekomendasi solusi.' ?></p>
      </div>
      <div class="btn-group">
        <a href="index.php?page=denah" class="btn-primary"><?= $currentUser['role'] === 'admin' ? 'Lihat Denah' : '+ Buat Laporan Baru' ?></a>
      </div>
    </div>

    <div class="card-white card-pad mt-section">
      <?php if ($dateError !== ''): ?>
        <div class="alert-banner alert-error"><?= htmlspecialchars($dateError, ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>
      <form method="get" action="dashboard.php" style="display:flex;flex-wrap:wrap;align-items:flex-end;gap:12px;">
        <label class="manager-field">
          <span>Tanggal mulai</span>
          <input class="notes-input" type="date" name="start_date" value="<?= htmlspecialchars((string) $rawStartDate, ENT_QUOTES, 'UTF-8') ?>">
        </label>
        <label class="manager-field">
          <span>Tanggal akhir</span>
          <input class="notes-input" type="date" name="end_date" value="<?= htmlspecialchars((string) $rawEndDate, ENT_QUOTES, 'UTF-8') ?>">
        </label>
        <button class="btn-primary" type="submit">Filter</button>
        <a href="dashboard.php" class="btn-secondary">Reset</a>
        <?php $exportQuery = http_build_query(array_filter([
            'start_date' => $startDate,
            'end_date' => $endDate,
        ], static fn(?string $value): bool => $value !== null)); ?>
        <?php if ($dateError === ''): ?>
          <a href="export_pdf.php<?= $exportQuery !== '' ? '?' . htmlspecialchars($exportQuery, ENT_QUOTES, 'UTF-8') : '' ?>" class="btn-secondary">Export PDF</a>
        <?php endif; ?>
      </form>
    </div>

    <!-- Primary KPI Summary Cards -->
    <div class="kpi-grid">
      <div class="card-white card-pad">
        <p class="kpi-label">Total Laporan</p>
        <p class="kpi-value"><?= $totalReports ?></p>
        <div class="report-status-badges flex flex-wrap gap-2 mt-3">
          <span class="report-status-badge report-status-critical px-2 py-1 bg-red-100 text-red-700 text-xs rounded-md font-semibold"><?= (int) ($statusCounts['Kritis'] ?? 0) ?> Kritis</span>
          <span class="report-status-badge report-status-danger px-2 py-1 bg-orange-100 text-orange-700 text-xs rounded-md font-semibold"><?= (int) ($statusCounts['Bahaya'] ?? 0) ?> Bahaya</span>
          <span class="report-status-badge report-status-warning px-2 py-1 bg-yellow-100 text-yellow-700 text-xs rounded-md font-semibold"><?= (int) ($statusCounts['Waspada'] ?? 0) ?> Waspada</span>
          <span class="report-status-badge report-status-safe px-2 py-1 bg-blue-100 text-blue-700 text-xs rounded-md font-semibold"><?= (int) ($statusCounts['Aman'] ?? 0) ?> Aman</span>
        </div>
      </div>
      <div class="card-white card-pad">
        <p class="kpi-label kpi-label-red">Total Estimasi Kerugian</p>
        <p class="kpi-value"><?= htmlspecialchars(formatRupiah($totalKerugian), ENT_QUOTES, 'UTF-8') ?></p>
        <p class="kpi-sub">Per hari (<?= htmlspecialchars(formatRupiah($totalKerugian * 30), ENT_QUOTES, 'UTF-8') ?>/bln)</p>
      </div>
      <div class="card-white card-pad">
        <p class="kpi-label kpi-label-cyan">Rata-rata Confidence</p>
        <p class="kpi-value kpi-value-cyan"><?= $totalReports > 0 ? $avgConfidence . '%' : '—' ?></p>
        <p class="kpi-sub">Keyakinan sistem pakar</p>
      </div>
      <div class="card-white card-pad">
        <p class="kpi-label kpi-label-orange">Kasus Kritis &amp; Bahaya</p>
        <p class="kpi-value kpi-value-orange"><?= (int) ($statusCounts['Kritis'] + $statusCounts['Bahaya']) ?></p>
        <p class="kpi-sub">Memerlukan tindakan prioritas</p>
      </div>
    </div>

    <!-- Charts Grid -->
    <div class="charts-grid">
      <div class="card-white card-pad">
        <h2 class="chart-title">Total Estimasi Kerugian per Ruangan (Rp/hari)</h2>
        <?php if (empty($roomKerugian)): ?>
          <div class="chart-empty">Belum ada data kerugian. Laporkan kondisi ruangan dari Denah Area MBG.</div>
        <?php else: ?>
          <canvas id="lossBarChart" height="190"></canvas>
          <div id="lossBarFallback" class="offline-bar-list hidden"></div>
        <?php endif; ?>
      </div>
      <div class="card-white card-pad">
        <h2 class="chart-title">Distribusi Status Masalah</h2>
        <?php if ($totalReports === 0): ?>
          <div class="chart-empty">Belum ada laporan tersimpan.</div>
        <?php else: ?>
          <div class="chart-pie-wrap">
            <canvas id="statusPieChart" height="220"></canvas>
          </div>
          <div id="statusPieFallback" class="offline-bar-list hidden"></div>
        <?php endif; ?>
      </div>
    </div>

    <div class="card-white card-pad mt-section">
      <h2 class="chart-title">Distribusi Tingkat Confidence (%)</h2>
      <?php if ($totalReports === 0): ?>
        <div class="chart-empty" style="height: 140px;">Belum ada distribusi confidence yang tercatat.</div>
      <?php else: ?>
        <canvas id="confidenceChart" height="90"></canvas>
        <div id="confidenceFallback" class="offline-bar-list hidden"></div>
      <?php endif; ?>
    </div>

    <!-- Recent Reports Table with Delete -->
    <div class="card-white table-card mt-section">
      <div class="card-head">
        <h2><?= $currentUser['role'] === 'admin' ? 'Semua Laporan User' : 'Laporan Saya' ?> (Maks. 50)</h2>
        <span class="chip-muted">Menampilkan <?= count($reports) ?> laporan</span>
      </div>
      <div class="table-scroll">
        <table class="data-table">
          <thead>
            <tr>
              <th>Ruangan</th>
              <?php if ($currentUser['role'] === 'admin'): ?><th>Dibuat oleh</th><?php endif; ?>
              <th>Masalah Terdeteksi</th>
              <th>Confidence</th>
              <th>Kerugian / Hari</th>
              <th>Solusi</th>
              <th>Tanggal</th>
              <th>Status</th>
              <?php if ($currentUser['role'] === 'admin'): ?><th class="cell-right">Aksi</th><?php endif; ?>
            </tr>
          </thead>
          <tbody>
            <?php if (!$reports): ?>
              <tr>
                <td colspan="<?= $currentUser['role'] === 'admin' ? 9 : 7 ?>" class="cell-empty">
                  <?= $currentUser['role'] === 'admin' ? 'Belum ada laporan user tersimpan.' : 'Kamu belum membuat laporan. Mulai inspeksi dari halaman' ?>
                  <?php if ($currentUser['role'] !== 'admin'): ?><a href="index.php?page=denah" class="link-accent">Denah Area MBG</a>.<?php endif; ?>
                </td>
              </tr>
            <?php else: ?>
              <?php foreach ($reports as $report): ?>
                <?php $meta = statusMeta((string) $report['status_akhir']); ?>
                <?php $workflowMeta = reportWorkflowStatusMeta((string) ($report['status'] ?? 'Pending')); ?>
                <tr
                  data-report-row
                  data-report-id="<?= (int) $report['id'] ?>"
                  data-report-status="<?= htmlspecialchars($workflowMeta['value'], ENT_QUOTES, 'UTF-8') ?>"
                >
                  <td>
                    <div class="cell-strong"><?= htmlspecialchars((string) $report['room_name'], ENT_QUOTES, 'UTF-8') ?></div>
                    <div style="margin-top: 5px;">
                      <span class="status-badge <?= $meta['class'] ?>">
                        <?= $meta['icon'] ?> <?= htmlspecialchars((string) $report['status_akhir'], ENT_QUOTES, 'UTF-8') ?>
                      </span>
                    </div>
                  </td>
                  <?php if ($currentUser['role'] === 'admin'): ?>
                    <td class="cell-strong"><?= htmlspecialchars((string) $report['user_name'], ENT_QUOTES, 'UTF-8') ?></td>
                  <?php endif; ?>
                  <td class="cell-wrap-sm">
                    <div class="cell-strong"><?= htmlspecialchars((string) $report['problem'], ENT_QUOTES, 'UTF-8') ?></div>
                    <?php if (!empty($report['notes'])): ?>
                      <div class="cell-note">Catatan: <?= htmlspecialchars((string) $report['notes'], ENT_QUOTES, 'UTF-8') ?></div>
                    <?php endif; ?>
                  </td>
                  <td class="cell-nowrap cell-strong" style="color: #0891B2;">
                    <?= number_format((float) $report['confidence'], 1) ?>%
                  </td>
                  <td class="cell-nowrap cell-strong">
                    <?= htmlspecialchars(formatRupiah((int) $report['kerugian_rp']), ENT_QUOTES, 'UTF-8') ?>
                  </td>
                  <td class="cell-wrap-sm">
                    <?= nl2br(htmlspecialchars((string) ($report['solusi'] ?: '-'), ENT_QUOTES, 'UTF-8')) ?>
                  </td>
                  <td class="cell-nowrap cell-muted">
                    <?= htmlspecialchars((string) $report['report_date'], ENT_QUOTES, 'UTF-8') ?>
                  </td>
                  <td class="cell-nowrap">
                    <span class="report-workflow-badge <?= $workflowMeta['class'] ?>"><?= $workflowMeta['label'] ?></span>
                  </td>
                  <?php if ($currentUser['role'] === 'admin'): ?><td class="cell-nowrap cell-right">
                    <div class="report-workflow-actions">
                      <button
                        type="button"
                        class="report-status-action report-status-start"
                        data-report-id="<?= (int) $report['id'] ?>"
                        data-next-status="In Progress"
                        <?= in_array($workflowMeta['value'], ['In Progress', 'Resolved'], true) ? 'disabled' : '' ?>
                      >Sedang Dikerjakan</button>
                      <button
                        type="button"
                        class="report-status-action report-status-resolve"
                        data-report-id="<?= (int) $report['id'] ?>"
                        data-next-status="Resolved"
                        <?= $workflowMeta['value'] === 'Resolved' ? 'disabled' : '' ?>
                      >Tandai Selesai</button>
                    </div>
                  </td><?php endif; ?>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </main>

  <?php if ($totalReports > 0): ?>
    <script>
      document.addEventListener('DOMContentLoaded', function () {
        const roomLabels = <?= json_encode(array_keys($roomKerugian), JSON_UNESCAPED_UNICODE) ?>;
        const roomLosses = <?= json_encode(array_values($roomKerugian)) ?>;
        const statusLabels = ['Kritis', 'Bahaya', 'Waspada', 'Aman'];
        const statusValues = [
          <?= (int) ($statusCounts['Kritis'] ?? 0) ?>,
          <?= (int) ($statusCounts['Bahaya'] ?? 0) ?>,
          <?= (int) ($statusCounts['Waspada'] ?? 0) ?>,
          <?= (int) ($statusCounts['Aman'] ?? 0) ?>
        ];
        const confLabels = <?= json_encode(array_keys($confidenceBuckets), JSON_UNESCAPED_UNICODE) ?>;
        const confValues = <?= json_encode(array_values($confidenceBuckets)) ?>;

        function renderFallbackBars(canvasId, fallbackId, labels, values, formatter) {
          const cv = document.getElementById(canvasId);
          const fb = document.getElementById(fallbackId);
          if (cv) cv.classList.add('hidden');
          if (!fb) return;
          const maxVal = Math.max(1, ...values);
          fb.innerHTML = labels.map(function (lbl, idx) {
            const pct = Math.round((values[idx] / maxVal) * 100);
            return '<div class="offline-bar-item">' +
              '<div class="offline-bar-head"><span>' + lbl + '</span><span>' + formatter(values[idx]) + '</span></div>' +
              '<div class="offline-bar-track"><div class="offline-bar-fill" style="width:' + pct + '%"></div></div>' +
            '</div>';
          }).join('');
          fb.classList.remove('hidden');
        }

        if (typeof window.Chart !== 'function') {
          renderFallbackBars('lossBarChart', 'lossBarFallback', roomLabels, roomLosses, (v) => 'Rp ' + Number(v).toLocaleString('id-ID'));
          renderFallbackBars('statusPieChart', 'statusPieFallback', statusLabels, statusValues, (v) => v + ' laporan');
          renderFallbackBars('confidenceChart', 'confidenceFallback', confLabels, confValues, (v) => v + ' laporan');
          return;
        }

        const lossEl = document.getElementById('lossBarChart');
        if (lossEl && roomLabels.length > 0) {
          new Chart(lossEl, {
            type: 'bar',
            data: {
              labels: roomLabels,
              datasets: [{
                label: 'Estimasi Kerugian (Rp/hari)',
                data: roomLosses,
                backgroundColor: 'rgba(249, 115, 22, 0.78)',
                borderColor: '#EA580C',
                borderWidth: 1,
                borderRadius: 6
              }]
            },
            options: {
              responsive: true,
              plugins: {
                legend: { display: false },
                tooltip: {
                  callbacks: {
                    label: (ctx) => 'Rp ' + Number(ctx.raw || 0).toLocaleString('id-ID') + ' / hari'
                  }
                }
              },
              scales: {
                x: { ticks: { color: '#475569', font: { size: 11 } }, grid: { display: false } },
                y: {
                  beginAtZero: true,
                  ticks: {
                    color: '#475569',
                    font: { size: 11 },
                    callback: (val) => 'Rp ' + Number(val).toLocaleString('id-ID')
                  },
                  grid: { color: '#E2E8F0' }
                }
              }
            }
          });
        }

        const pieEl = document.getElementById('statusPieChart');
        if (pieEl) {
          new Chart(pieEl, {
            type: 'doughnut',
            data: {
              labels: statusLabels,
              datasets: [{
                data: statusValues,
                backgroundColor: ['#EF4444', '#F97316', '#F59E0B', '#22D3EE'],
                borderColor: '#FFFFFF',
                borderWidth: 3
              }]
            },
            options: {
              responsive: true,
              plugins: {
                legend: {
                  position: 'bottom',
                  labels: { color: '#111827', padding: 12, font: { size: 12, weight: '600' } }
                }
              }
            }
          });
        }

        const confEl = document.getElementById('confidenceChart');
        if (confEl) {
          new Chart(confEl, {
            type: 'bar',
            data: {
              labels: confLabels,
              datasets: [{
                label: 'Jumlah Laporan',
                data: confValues,
                backgroundColor: ['#94A3B8', '#F59E0B', '#22D3EE', '#10B981'],
                borderRadius: 6
              }]
            },
            options: {
              responsive: true,
              plugins: { legend: { display: false } },
              scales: {
                x: { ticks: { color: '#475569', font: { size: 11 } }, grid: { display: false } },
                y: { beginAtZero: true, ticks: { precision: 0, color: '#475569' }, grid: { color: '#E2E8F0' } }
              }
            }
          });
        }
      });
    </script>
  <?php endif; ?>
  <script src="assets/app.js" defer></script>
  <script src="assets/report-status.js" defer></script>
</body>
</html>
