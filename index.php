<?php

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/forward_chaining.php';

$page = (string) ($_GET['page'] ?? 'denah');
startAppSession();
$currentUser = requireLogin();

// Stateless JSON endpoint for live Forward Chaining evaluation
if ($page === 'evaluate' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $payload = json_decode((string) file_get_contents('php://input'), true);
    $items = is_array($payload['indicators'] ?? null) ? $payload['indicators'] : [];
    echo json_encode(cek_aturan($items), JSON_UNESCAPED_UNICODE);
    exit;
}

if ($page === 'dashboard') {
    require __DIR__ . '/dashboard.php';
    exit;
}

if ($page === 'rules') {
    require __DIR__ . '/rules.php';
    exit;
}

$roomsWithStatus = getAllRoomsWithStatus($currentUser['role'] === 'admin' ? null : (int) $currentUser['id']);

$activeNav = 'denah';
$pageTitle = 'Denah Area MBG — MBG Clean Control';
require __DIR__ . '/includes/header.php';
?>
  <main>
    <?php if (!empty($_SESSION['flash'])): ?>
      <div class="alert-banner alert-success alert-inline">
        <?= htmlspecialchars((string) $_SESSION['flash'], ENT_QUOTES, 'UTF-8') ?>
      </div>
      <?php unset($_SESSION['flash']); ?>
    <?php endif; ?>

    <?php if (!empty($_SESSION['flash_error'])): ?>
      <div class="alert-banner alert-error alert-inline">
        <?= htmlspecialchars((string) $_SESSION['flash_error'], ENT_QUOTES, 'UTF-8') ?>
      </div>
      <?php unset($_SESSION['flash_error']); ?>
    <?php endif; ?>

    <section class="mbg-stage">
      <!-- Left Panel: 3D Isometric Floor Plan (with automatic 2D fallback if offline) -->
      <div class="mbg-left-panel">
        <div class="stage-heading">
          <h1>Denah Area MBG</h1>
          <p><?= $currentUser['role'] === 'admin'
            ? 'Klik ruangan untuk melihat laporan yang dibuat user. Geser denah untuk memutar dan scroll untuk zoom.'
            : 'Klik ruangan untuk mengisi indikator sanitasi dan membuat laporan. Geser denah untuk memutar dan scroll untuk zoom.' ?></p>
          <div class="stage-legend" aria-label="Legenda status kebersihan">
            <span class="legend-pill"><span class="legend-dot dot-aman"></span>Aman</span>
            <span class="legend-pill"><span class="legend-dot dot-waspada"></span>Waspada</span>
            <span class="legend-pill"><span class="legend-dot dot-bahaya"></span>Bahaya</span>
            <span class="legend-pill"><span class="legend-dot dot-kritis"></span>Kritis</span>
          </div>
        </div>

        <div id="mbg-3d">
          <canvas id="mbg-canvas"></canvas>
          <div id="mbg-labels" class="mbg-labels-layer"></div>
        </div>

        <div class="mbg-toolbar">
          <button id="mbg-open" type="button" class="btn-denah-toggle">Buka denah</button>
          <button id="mbg-reset-cam" type="button" class="btn-denah-reset">Reset kamera</button>
        </div>
      </div>

      <!-- Right Sidebar: Numbered Room List (01–18) -->
      <aside id="room-panel" class="room-panel" aria-label="Daftar Ruangan">
        <div class="room-panel-header">
          <div class="room-panel-top">
            <h2>Daftar Ruangan</h2>
            <span class="chip-muted">
              01–<?= str_pad((string) count($roomsWithStatus), 2, '0', STR_PAD_LEFT) ?>
            </span>
          </div>
          <p class="room-panel-copy">Setiap ruangan hanya menampilkan indikator yang relevan dengan fungsinya.</p>
          <input
            id="room-search"
            type="search"
            class="room-search"
            placeholder="Cari ruangan atau kode..."
            autocomplete="off"
          >
        </div>
        <div id="room-list" class="room-list"></div>
      </aside>
    </section>

    <!-- Shared room dialog; available actions depend on the signed-in role. -->
    <div id="report-modal" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="modal-room-title">
      <div class="modal-card<?= $currentUser['role'] === 'admin' ? ' modal-dashboard-card' : '' ?>">
        <div class="modal-header">
          <div>
            <div class="modal-tag-row">
              <span class="eyebrow">Laporan Kondisi Ruangan</span>
              <span id="modal-room-code" class="code-pill">CODE</span>
              <span id="modal-room-ind-count" class="chip-muted">0 indikator relevan</span>
            </div>
            <h2 id="modal-room-title" class="modal-title">Nama Ruangan</h2>
            <p id="modal-room-function" class="modal-func"></p>
            <p id="modal-room-connections" class="modal-conn"></p>
          </div>
          <button id="modal-close-btn" type="button" class="modal-close" aria-label="Tutup modal">&times;</button>
        </div>

        <form id="room-report-form">
          <input type="hidden" id="modal-room-id" name="room_id">

          <div class="modal-toolbar-row" id="modal-report-toolbar">
            <div>
              <span class="modal-instruction-title">Centang kondisi bermasalah yang benar-benar terjadi di ruangan ini</span>
              <p class="modal-instruction-sub">Atur bobot masalah: 1 = Rendah, 2 = Sedang, 3 = Tinggi. Biarkan kosong jika kondisi normal.</p>
            </div>
            <div class="modal-counter-group">
              <span id="indicator-counter" class="chip-muted">0 aktif</span>
              <button id="btn-reset-indicators" type="button" class="btn-secondary btn-xs">Reset</button>
            </div>
          </div>

          <div id="modal-indicators" class="indicator-scroll-list"></div>
          <section id="modal-room-reports" class="room-reports-view hidden" aria-live="polite">
            <div class="room-dashboard-heading">
              <div>
                <h3>Ringkasan Laporan Ruangan</h3>
                <p>Data laporan khusus untuk ruangan yang dipilih.</p>
              </div>
              <div class="room-report-date-filter">
                <label class="manager-field">
                  <span>Tanggal mulai</span>
                  <input id="room-report-start-date" class="notes-input" type="date">
                </label>
                <label class="manager-field">
                  <span>Tanggal akhir</span>
                  <input id="room-report-end-date" class="notes-input" type="date">
                </label>
                <button id="room-report-apply-filter" class="btn-primary btn-xs" type="button">Filter</button>
                <button id="room-report-reset-filter" class="btn-secondary btn-xs" type="button">Reset</button>
              </div>
            </div>

            <div class="room-report-kpi-grid grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
              <article class="card-white card-pad p-4">
                <p class="kpi-label">Total Laporan</p>
                <p id="room-kpi-total" class="kpi-value">0</p>
                <div id="room-kpi-statuses" class="report-status-badges flex flex-wrap gap-2 mt-3" aria-label="Jumlah laporan per tingkat status"></div>
              </article>
              <article class="card-white card-pad p-4">
                <p class="kpi-label kpi-label-red">Total Estimasi Kerugian</p>
                <p id="room-kpi-loss" class="kpi-value">Rp 0</p>
                <p id="room-kpi-monthly-loss" class="kpi-sub">Per hari (Rp 0/bln)</p>
                <p class="kpi-sub kpi-help-copy">Potensi kerugian/denda jika masalah tidak segera ditangani.</p>
              </article>
              <article class="card-white card-pad p-4">
                <p class="kpi-label kpi-label-cyan">Tingkat Keyakinan Sistem</p>
                <p id="room-kpi-confidence" class="kpi-value kpi-value-cyan">—</p>
                <p class="kpi-sub kpi-help-copy">(Berdasarkan tingkat keparahan indikator yang dipilih)</p>
              </article>
              <article class="card-white card-pad p-4">
                <p class="kpi-label kpi-label-orange">Kasus Kritis &amp; Bahaya</p>
                <p id="room-kpi-priority" class="kpi-value kpi-value-orange">0</p>
                <p class="kpi-sub">Memerlukan tindakan prioritas</p>
              </article>
            </div>

            <section class="room-report-list-section">
              <div class="room-report-list-heading">
                <h4>Laporan Ruangan</h4>
                <span id="room-report-result-count" class="chip-muted">Menampilkan 0 laporan</span>
              </div>
              <div id="modal-room-reports-list" class="room-report-list" aria-live="polite">
                <div class="room-report-list-empty">Memuat laporan ruangan...</div>
              </div>
            </section>
          </section>

          <div class="notes-group" id="modal-notes-group">
            <label for="modal-notes" class="field-label">Catatan Lapangan (Opsional)</label>
            <textarea
              id="modal-notes"
              name="notes"
              rows="2"
              maxlength="1000"
              placeholder="Contoh: Genangan di dekat pintu masuk sisi kiri, perlu segera dikeringkan..."
              class="notes-input"
            ></textarea>
          </div>

          <!-- Forward Chaining Output Card -->
          <div id="modal-fc-result" class="fc-output-card status-aman">
            <div class="fc-top-row">
              <div class="fc-status-group">
                <span id="fc-status-icon" class="fc-status-icon">🔵</span>
                <div>
                  <span class="fc-eyebrow">Hasil Analisis Forward Chaining</span>
                  <strong id="fc-status-text" class="fc-status-title">Aman</strong>
                </div>
              </div>
              <span id="fc-confidence-badge" class="fc-conf-pill">Confidence: 100% · Kondisi Aman</span>
            </div>

            <div class="fc-bar-track">
              <div id="fc-confidence-bar" class="fc-bar-fill" style="width: 100%; background: #06B6D4;"></div>
            </div>

            <div class="fc-grid-2">
              <div class="fc-subbox">
                <p class="fc-subbox-label fc-subbox-label-problem text-lg font-bold text-red-600">Masalah yang Ditemukan:</p>
                <ul id="fc-problems-list" class="fc-list">
                  <li>Tidak ada masalah</li>
                </ul>
              </div>
              <div class="fc-subbox">
                <p class="fc-subbox-label">Estimasi Kerugian Finansial</p>
                <p id="fc-loss-day" class="fc-loss-big">Rp 0 / hari</p>
                <p id="fc-loss-period" class="fc-loss-sub">Rp 0 / minggu · Rp 0 / bulan</p>
              </div>
            </div>

            <div class="fc-subbox fc-subbox-full">
              <p class="fc-subbox-label fc-subbox-label-action text-base font-semibold text-green-700">Tindakan yang Harus Dilakukan:</p>
              <ul id="fc-solutions-list" class="fc-list">
                <li>Pembersihan rutin dan pemantauan berkala.</li>
              </ul>
            </div>

            <p id="fc-detail-text" class="fc-detail-foot">
              Seluruh indikator dinyatakan normal (tidak ada masalah terdeteksi).
            </p>
          </div>

          <div id="modal-save-feedback" class="alert-banner hidden" style="margin-top: 12px; margin-bottom: 0;"></div>

          <div class="modal-footer" id="modal-footer">
            <a id="modal-dashboard-link" href="dashboard.php" class="btn-secondary hidden">Lihat Dashboard</a>
            <button id="modal-cancel-btn" type="button" class="btn-secondary">Batal</button>
            <button id="modal-submit-btn" type="submit" class="btn-primary">Simpan Laporan</button>
          </div>
        </form>
      </div>
    </div>

    <div id="toast-container" class="toast-container" aria-live="polite"></div>
  </main>

  <script>
    window.MBG_INITIAL_ROOMS = <?= json_encode($roomsWithStatus, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    window.MBG_CSRF_TOKEN = <?= json_encode($csrfToken) ?>;
    window.MBG_USER_ROLE = <?= json_encode((string) $currentUser['role']) ?>;
  </script>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/three.js/r128/three.min.js" defer></script>
  <script src="assets/app.js" defer></script>
  <script src="assets/report-status.js" defer></script>
  <script src="assets/mbg-3d.js" defer></script>
</body>
</html>
