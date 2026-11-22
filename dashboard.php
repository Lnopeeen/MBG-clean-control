<?php

declare(strict_types=1);

require_once __DIR__ . '/db.php';
startAppSession();
$csrfToken = ensureCsrfToken();

$reports = loadReports(50);
$stats = getReportStats();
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
        <p class="page-subtitle">Ringkasan deteksi masalah Forward Chaining, tingkat confidence, estimasi kerugian rupiah, dan rekomendasi solusi.</p>
      </div>
      <div class="btn-group">
        <a href="index.php?page=denah" class="btn-primary">+ Buat Laporan Baru</a>
      </div>
    </div>

    <!-- Primary KPI Summary Cards -->
    <div class="kpi-grid">
      <div class="card-white card-pad">
        <p class="kpi-label">Total Laporan</p>
        <p class="kpi-value"><?= $totalReports ?></p>
        <p class="kpi-sub">
          🔴 <?= (int) $statusCounts['Kritis'] ?> · 🟠 <?= (int) $statusCounts['Bahaya'] ?> · 🟡 <?= (int) $statusCounts['Waspada'] ?> · 🔵 <?= (int) $statusCounts['Aman'] ?>
        </p>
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
        <h2>Riwayat Laporan Terbaru (Maks. 50)</h2>
        <span class="chip-muted">Menampilkan <?= count($reports) ?> laporan</span>
      </div>
      <div class="table-scroll">
        <table class="data-table">
          <thead>
            <tr>
              <th>Ruangan</th>
              <th>Masalah Terdeteksi</th>
              <th>Confidence</th>
              <th>Kerugian / Hari</th>
              <th>Solusi</th>
              <th>Tanggal</th>
              <th class="cell-right">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$reports): ?>
              <tr>
                <td colspan="7" class="cell-empty">
                  Belum ada laporan tersimpan. Mulai inspeksi dari halaman <a href="index.php?page=denah" class="link-accent">Denah Area MBG</a>.
                </td>
              </tr>
            <?php else: ?>
              <?php foreach ($reports as $report): ?>
                <?php $meta = statusMeta((string) $report['status_akhir']); ?>
                <tr>
                  <td>
                    <div class="cell-strong"><?= htmlspecialchars((string) $report['room_name'], ENT_QUOTES, 'UTF-8') ?></div>
                    <div style="margin-top: 5px;">
                      <span class="status-badge <?= $meta['class'] ?>">
                        <?= $meta['icon'] ?> <?= htmlspecialchars((string) $report['status_akhir'], ENT_QUOTES, 'UTF-8') ?>
                      </span>
                    </div>
                  </td>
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
                  <td class="cell-nowrap cell-right">
                    <form
                      method="post"
                      action="includes/delete_report.php"
                      style="display:inline;"
                      onsubmit="return confirm('Hapus laporan #<?= (int) $report['id'] ?> (<?= htmlspecialchars((string) $report['room_name'], ENT_QUOTES, 'UTF-8') ?>) secara permanen?');"
                    >
                      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                      <input type="hidden" name="report_id" value="<?= (int) $report['id'] ?>">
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
</body>
</html>
