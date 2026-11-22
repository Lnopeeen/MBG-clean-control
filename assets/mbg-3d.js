document.addEventListener('DOMContentLoaded', function () {
  const container = document.getElementById('mbg-3d');
  if (!container) return;

  const DEFAULT_ROOMS = [
    { id: 1,  code: 'AREA_CCTV',   name: 'Area CCTV',                           x: 740, y:  60, width: 100, height:  70, latest_status: 'Aman', indicator_count: 6 },
    { id: 2,  code: 'KANTOR',      name: 'Area Kantor',                         x: 740, y: 170, width: 100, height: 120, latest_status: 'Aman', indicator_count: 8 },
    { id: 3,  code: 'GAK',         name: 'Gudang Alat Kebersihan',              x: 740, y: 330, width: 100, height:  80, latest_status: 'Aman', indicator_count: 8 },
    { id: 4,  code: 'GUDANG_BM',   name: 'Gudang Persiapan Bahan Makanan',      x: 300, y: 170, width: 120, height:  60, latest_status: 'Aman', indicator_count: 9 },
    { id: 5,  code: 'GUDANG_AM',   name: 'Gudang Persiapan Alat Masak',         x: 450, y: 170, width: 120, height:  60, latest_status: 'Aman', indicator_count: 7 },
    { id: 6,  code: 'GM',          name: 'Gudang Penyimpanan Makanan',          x: 600, y: 170, width: 120, height:  60, latest_status: 'Aman', indicator_count: 7 },
    { id: 7,  code: 'AREA_MASAK',  name: 'Area Masak',                          x:  70, y: 190, width: 150, height: 270, latest_status: 'Aman', indicator_count: 12 },
    { id: 8,  code: 'GUDANG_PM',   name: 'Gudang Persiapan Makanan',            x: 350, y: 320, width:  90, height: 160, latest_status: 'Aman', indicator_count: 9 },
    { id: 9,  code: 'LOKER_1',     name: 'Loker Relawan 1',                     x: 480, y: 320, width:  80, height:  70, latest_status: 'Aman', indicator_count: 7 },
    { id: 10, code: 'LOKER_2',     name: 'Loker Relawan 2',                     x: 480, y: 410, width:  80, height:  70, latest_status: 'Aman', indicator_count: 7 },
    { id: 11, code: 'APBM',        name: 'Area Pembersihan Bahan Makanan',      x: 655, y: 390, width:  80, height: 100, latest_status: 'Aman', indicator_count: 8 },
    { id: 12, code: 'PENGERINGAN', name: 'Area Pengeringan',                    x: 100, y: 490, width:  60, height: 120, latest_status: 'Aman', indicator_count: 7 },
    { id: 13, code: 'ASMSA',       name: 'Area Penyimpanan Makanan Siap Antar', x: 355, y: 520, width: 100, height:  90, latest_status: 'Aman', indicator_count: 7 },
    { id: 14, code: 'ACKO',        name: 'Area Cuci Kotor (Ompreng)',           x:  85, y: 660, width:  90, height: 120, latest_status: 'Aman', indicator_count: 11 },
    { id: 15, code: 'LOBBY',       name: 'Lobby',                               x: 265, y: 670, width: 490, height: 140, latest_status: 'Aman', indicator_count: 8 },
    { id: 16, code: 'TOILET',      name: 'Toilet',                              x:  70, y: 840, width:  80, height:  60, latest_status: 'Aman', indicator_count: 10 },
    { id: 17, code: 'ALP',         name: 'Area Luar untuk Parkir',              x: 450, y: 900, width: 120, height:  60, latest_status: 'Aman', indicator_count: 7 },
    { id: 18, code: 'TPS',         name: 'Tempat Pembuangan Sampah',            x:  70, y: 980, width: 120, height:  60, latest_status: 'Aman', indicator_count: 10 }
  ];

  const roomData = Array.isArray(window.MBG_INITIAL_ROOMS) && window.MBG_INITIAL_ROOMS.length
    ? window.MBG_INITIAL_ROOMS.map(function (r) {
        return {
          id: Number(r.id),
          code: String(r.code || ''),
          name: String(r.name || ''),
          x: Number(r.x || 0),
          y: Number(r.y || 0),
          width: Number(r.width || 100),
          height: Number(r.height || 80),
          function_desc: String(r.function_desc || ''),
          connections: String(r.connections || ''),
          latest_status: String(r.latest_status || 'Aman'),
          latest_kerugian_rp: Number(r.latest_kerugian_rp || 0),
          report_count: Number(r.report_count || 0),
          indicator_count: Number(r.indicator_count || 0)
        };
      })
    : DEFAULT_ROOMS;

  function formatRupiah(amount) {
    const num = Math.round(Number(amount || 0));
    return 'Rp ' + num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  }

  function escapeHtml(str) {
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function getStatusVisual(status) {
    const key = String(status || 'Aman').toLowerCase();
    if (key === 'kritis') {
      return { hex: 0xEF4444, cssBg: '#EF4444', hoverHex: 0xDC2626, edgeHex: 0x991B1B, cssClass: 'status-kritis', dotClass: 'dot-kritis', barColor: '#EF4444', icon: '🔴', label: 'Kritis' };
    }
    if (key === 'bahaya') {
      return { hex: 0xF97316, cssBg: '#F97316', hoverHex: 0xEA580C, edgeHex: 0x9A3412, cssClass: 'status-bahaya', dotClass: 'dot-bahaya', barColor: '#F97316', icon: '🟠', label: 'Bahaya' };
    }
    if (key === 'waspada') {
      return { hex: 0xF59E0B, cssBg: '#F59E0B', hoverHex: 0xD97706, edgeHex: 0x92400E, cssClass: 'status-waspada', dotClass: 'dot-waspada', barColor: '#F59E0B', icon: '🟡', label: 'Waspada' };
    }
    return { hex: 0x10B981, cssBg: '#10B981', hoverHex: 0x059669, edgeHex: 0x065F46, cssClass: 'status-aman', dotClass: 'dot-aman', barColor: '#06B6D4', icon: '🔵', label: 'Aman' };
  }

  // DOM References
  const roomListEl = document.getElementById('room-list');
  const roomSearchEl = document.getElementById('room-search');
  const modal = document.getElementById('report-modal');
  const modalCloseBtn = document.getElementById('modal-close-btn');
  const modalCancelBtn = document.getElementById('modal-cancel-btn');
  const modalRoomId = document.getElementById('modal-room-id');
  const modalRoomTitle = document.getElementById('modal-room-title');
  const modalRoomCode = document.getElementById('modal-room-code');
  const modalRoomIndCount = document.getElementById('modal-room-ind-count');
  const modalRoomFunc = document.getElementById('modal-room-function');
  const modalRoomConn = document.getElementById('modal-room-connections');
  const btnResetIndicators = document.getElementById('btn-reset-indicators');
  const indicatorCounter = document.getElementById('indicator-counter');
  const modalIndicatorsEl = document.getElementById('modal-indicators');
  const modalNotesEl = document.getElementById('modal-notes');
  const modalFcResult = document.getElementById('modal-fc-result');
  const fcStatusIcon = document.getElementById('fc-status-icon');
  const fcStatusText = document.getElementById('fc-status-text');
  const fcConfidenceBadge = document.getElementById('fc-confidence-badge');
  const fcConfidenceBar = document.getElementById('fc-confidence-bar');
  const fcProblemsList = document.getElementById('fc-problems-list');
  const fcLossDay = document.getElementById('fc-loss-day');
  const fcLossPeriod = document.getElementById('fc-loss-period');
  const fcSolutionsList = document.getElementById('fc-solutions-list');
  const fcDetailText = document.getElementById('fc-detail-text');
  const modalFeedback = document.getElementById('modal-save-feedback');
  const modalDashboardLink = document.getElementById('modal-dashboard-link');
  const modalSubmitBtn = document.getElementById('modal-submit-btn');
  const reportForm = document.getElementById('room-report-form');

  let activeRoomIndex = -1;
  let totalRoomIndicators = 0;
  let isModalOpen = false;
  let hover = -1;
  let selected = -1;
  const listButtons = [];
  const indicatorCache = new Map();
  let evalTimer = null;
  let evalAbort = null;
  let onStatusChangedHook = function () {};
  let onModalToggleHook = function () {};

  function renderSidebarList(filterText) {
    const query = String(filterText || '').trim().toLowerCase();
    const frag = document.createDocumentFragment();
    listButtons.length = 0;

    roomData.forEach(function (room, index) {
      if (query && !room.name.toLowerCase().includes(query) && !room.code.toLowerCase().includes(query)) {
        listButtons[index] = null;
        return;
      }

      const vis = getStatusVisual(room.latest_status);
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'room-list-item' + (index === selected ? ' active' : '');
      btn.innerHTML =
        '<span class="room-list-left">' +
          '<span class="room-list-number">' + String(index + 1).padStart(2, '0') + '</span>' +
          '<span class="room-list-meta">' +
            '<span class="room-list-name" title="' + escapeHtml(room.name) + '">' + escapeHtml(room.name) + '</span>' +
            '<span class="room-list-sub">' + room.indicator_count + ' indikator relevan</span>' +
          '</span>' +
        '</span>' +
        '<span class="room-status-pill ' + vis.cssClass + '">' + escapeHtml(vis.label) + '</span>';

      btn.addEventListener('mouseenter', function () { hover = index; });
      btn.addEventListener('mouseleave', function () { hover = -1; });
      btn.addEventListener('click', function () {
        selected = index;
        highlightSidebarItem(index);
        openRoomModal(index);
      });

      frag.appendChild(btn);
      listButtons[index] = btn;
    });

    roomListEl.innerHTML = '';
    roomListEl.appendChild(frag);
  }

  function highlightSidebarItem(index) {
    listButtons.forEach(function (btn, idx) {
      if (btn) btn.classList.toggle('active', idx === index);
    });
  }

  if (roomSearchEl) {
    roomSearchEl.addEventListener('input', function () {
      renderSidebarList(roomSearchEl.value);
    });
  }

  function renderInferenceCard(data) {
    const status = data.status || 'Aman';
    const vis = getStatusVisual(status);
    const conf = Number(data.confidence_pct !== undefined ? data.confidence_pct : 100);
    const confLevel = data.confidence_level || 'Kondisi Aman';
    const lossDay = Number(data.kerugian_rp || 0);
    const lossWeek = Number(data.kerugian_minggu_rp !== undefined ? data.kerugian_minggu_rp : lossDay * 7);
    const lossMonth = Number(data.kerugian_bulan_rp !== undefined ? data.kerugian_bulan_rp : lossDay * 30);
    const problems = Array.isArray(data.problems) && data.problems.length ? data.problems : ['Tidak ada masalah'];
    const solutions = Array.isArray(data.solusi) && data.solusi.length ? data.solusi : ['Pembersihan rutin dan pemantauan berkala.'];

    modalFcResult.className = 'fc-output-card ' + vis.cssClass;
    fcStatusIcon.textContent = vis.icon;
    fcStatusText.textContent = status;
    fcConfidenceBadge.textContent = 'Confidence: ' + conf + '% · ' + confLevel;
    fcConfidenceBar.style.width = Math.max(0, Math.min(100, conf)) + '%';
    fcConfidenceBar.style.backgroundColor = vis.barColor;

    fcProblemsList.innerHTML = problems.map(function (p) {
      return '<li>' + escapeHtml(p) + '</li>';
    }).join('');

    fcLossDay.textContent = formatRupiah(lossDay) + ' / hari';
    fcLossPeriod.textContent = formatRupiah(lossWeek) + ' / minggu · ' + formatRupiah(lossMonth) + ' / bulan';

    fcSolutionsList.innerHTML = solutions.map(function (s) {
      return '<li>' + escapeHtml(s) + '</li>';
    }).join('');

    fcDetailText.textContent = data.detail || 'Seluruh indikator dinyatakan normal (tidak ada masalah terdeteksi).';
  }

  function collectIndicatorFacts() {
    const rows = modalIndicatorsEl.querySelectorAll('.indicator-row');
    const active = [];
    rows.forEach(function (row) {
      const cb = row.querySelector('input[type="checkbox"]');
      const sel = row.querySelector('select');
      if (cb && cb.checked) {
        active.push({
          indicator_code: cb.value,
          status: 'ya',
          weight: sel ? Number(sel.value || 1) : 1
        });
      }
    });
    return active;
  }

  function updateCounterAndRowStyles() {
    const rows = modalIndicatorsEl.querySelectorAll('.indicator-row');
    let activeCount = 0;
    rows.forEach(function (row) {
      const cb = row.querySelector('input[type="checkbox"]');
      const sel = row.querySelector('select');
      const isChecked = !!(cb && cb.checked);
      if (isChecked) activeCount++;
      row.classList.toggle('is-active', isChecked);
      if (sel) sel.disabled = !isChecked;
    });
    indicatorCounter.textContent = activeCount + ' / ' + totalRoomIndicators + ' aktif';
  }

  function scheduleEvaluation() {
    updateCounterAndRowStyles();
    if (evalTimer) clearTimeout(evalTimer);
    evalTimer = setTimeout(runLiveEvaluation, 80);
  }

  async function runLiveEvaluation() {
    const activeFacts = collectIndicatorFacts();
    if (activeFacts.length === 0) {
      renderInferenceCard({
        status: 'Aman',
        problems: ['Tidak ada masalah'],
        confidence_pct: 100,
        confidence_level: 'Kondisi Aman',
        kerugian_rp: 0,
        kerugian_minggu_rp: 0,
        kerugian_bulan_rp: 0,
        solusi: ['Pembersihan rutin dan pemantauan berkala.'],
        detail: 'Seluruh indikator ruangan ini dinyatakan normal (tidak ada masalah terdeteksi).'
      });
      return;
    }

    if (evalAbort) evalAbort.abort();
    evalAbort = new AbortController();

    try {
      const response = await fetch('index.php?page=evaluate', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ indicators: activeFacts }),
        signal: evalAbort.signal
      });
      const data = await response.json();
      renderInferenceCard(data);
    } catch (err) {
      if (err && err.name === 'AbortError') return;
      fcDetailText.textContent = 'Gagal memproses inferensi Forward Chaining.';
    }
  }

  function renderIndicatorRows(indicators) {
    modalIndicatorsEl.innerHTML = '';
    if (!Array.isArray(indicators) || indicators.length === 0) {
      totalRoomIndicators = 0;
      modalRoomIndCount.textContent = '0 indikator relevan';
      modalIndicatorsEl.innerHTML = '<div class="cell-empty">Belum ada indikator terdaftar untuk ruangan ini.</div>';
      updateCounterAndRowStyles();
      return;
    }

    totalRoomIndicators = indicators.length;
    modalRoomIndCount.textContent = indicators.length + ' indikator relevan';

    const frag = document.createDocumentFragment();
    indicators.forEach(function (ind, idx) {
      const row = document.createElement('div');
      row.className = 'indicator-row';
      row.innerHTML =
        '<label class="indicator-row-main">' +
          '<input type="checkbox" name="indicator_check[]" value="' + escapeHtml(ind.code) + '">' +
          '<span class="indicator-row-num">' + String(idx + 1).padStart(2, '0') + '</span>' +
          '<span class="indicator-text-wrap">' +
            '<span class="indicator-name">' + escapeHtml(ind.name) + '</span>' +
            (ind.description ? '<span class="indicator-desc">' + escapeHtml(ind.description) + '</span>' : '') +
            '<span class="indicator-cat-row">' +
              '<span class="cat-badge">' + escapeHtml(ind.category || 'Sanitasi') + '</span>' +
              '<span class="code-inline">' + escapeHtml(ind.code) + '</span>' +
            '</span>' +
          '</span>' +
        '</label>' +
        '<div class="indicator-weight-wrap">' +
          '<span class="indicator-weight-label">Bobot</span>' +
          '<select class="indicator-weight-select" aria-label="Bobot ' + escapeHtml(ind.name) + '" disabled>' +
            '<option value="1" selected>1 - Rendah</option>' +
            '<option value="2">2 - Sedang</option>' +
            '<option value="3">3 - Tinggi</option>' +
          '</select>' +
        '</div>';
      frag.appendChild(row);
    });

    modalIndicatorsEl.appendChild(frag);
    updateCounterAndRowStyles();
  }

  async function loadRoomIndicators(roomId) {
    if (indicatorCache.has(roomId)) {
      renderIndicatorRows(indicatorCache.get(roomId));
      return;
    }

    modalIndicatorsEl.innerHTML = '<div class="cell-empty">Memuat indikator relevan dari database...</div>';
    try {
      const res = await fetch('includes/get_indicators.php?room_id=' + encodeURIComponent(roomId));
      const data = await res.json();
      if (!data.success) throw new Error(data.error || 'Gagal memuat indikator.');
      indicatorCache.set(roomId, data.indicators || []);
      renderIndicatorRows(data.indicators || []);
    } catch (err) {
      modalIndicatorsEl.innerHTML = '<div class="alert-banner alert-error">Gagal memuat daftar indikator ruangan.</div>';
    }
  }

  function openRoomModal(index) {
    const room = roomData[index];
    if (!room) return;

    activeRoomIndex = index;
    isModalOpen = true;
    onModalToggleHook(true);

    modalRoomId.value = String(room.id);
    modalRoomTitle.textContent = String(index + 1).padStart(2, '0') + '. ' + room.name;
    modalRoomCode.textContent = room.code;
    modalRoomIndCount.textContent = room.indicator_count + ' indikator relevan';
    modalRoomFunc.textContent = room.function_desc || 'Area fasilitas layanan sanitasi MBG.';
    modalRoomConn.textContent = room.connections ? 'Terhubung dengan: ' + room.connections : '';
    if (modalNotesEl) modalNotesEl.value = '';

    modalFeedback.classList.add('hidden');
    modalDashboardLink.classList.add('hidden');
    modalSubmitBtn.disabled = false;
    modalSubmitBtn.textContent = 'Simpan Laporan';

    renderInferenceCard({
      status: 'Aman',
      problems: ['Tidak ada masalah'],
      confidence_pct: 100,
      confidence_level: 'Kondisi Aman',
      kerugian_rp: 0,
      kerugian_minggu_rp: 0,
      kerugian_bulan_rp: 0,
      solusi: ['Pembersihan rutin dan pemantauan berkala.'],
      detail: 'Pilih kondisi bermasalah di atas untuk menjalankan analisis Forward Chaining.'
    });

    modal.classList.add('open');
    loadRoomIndicators(room.id);
  }

  function closeRoomModal() {
    modal.classList.remove('open');
    activeRoomIndex = -1;
    isModalOpen = false;
    onModalToggleHook(false);
  }

  modalCloseBtn.addEventListener('click', closeRoomModal);
  modalCancelBtn.addEventListener('click', closeRoomModal);
  modal.addEventListener('click', function (e) {
    if (e.target === modal) closeRoomModal();
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && isModalOpen) closeRoomModal();
  });

  if (btnResetIndicators) {
    btnResetIndicators.addEventListener('click', function () {
      modalIndicatorsEl.querySelectorAll('input[type="checkbox"]').forEach(function (cb) { cb.checked = false; });
      modalIndicatorsEl.querySelectorAll('select').forEach(function (sel) { sel.value = '1'; });
      scheduleEvaluation();
    });
  }

  modalIndicatorsEl.addEventListener('change', scheduleEvaluation);

  reportForm.addEventListener('submit', async function (event) {
    event.preventDefault();
    const roomId = Number(modalRoomId.value);
    if (!roomId) return;

    const activeFacts = collectIndicatorFacts();
    const notes = modalNotesEl ? modalNotesEl.value.trim() : '';

    modalSubmitBtn.disabled = true;
    modalSubmitBtn.textContent = 'Menyimpan...';
    modalFeedback.classList.add('hidden');

    try {
      const response = await fetch('includes/save_report.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-CSRF-Token': window.MBG_CSRF_TOKEN || ''
        },
        body: JSON.stringify({
          room_id: roomId,
          indicators: activeFacts,
          notes: notes,
          csrf_token: window.MBG_CSRF_TOKEN || ''
        })
      });
      const data = await response.json();
      if (!response.ok || !data.success) {
        throw new Error(data.error || 'Gagal menyimpan laporan.');
      }

      renderInferenceCard(data.result);

      if (activeRoomIndex >= 0 && roomData[activeRoomIndex]) {
        roomData[activeRoomIndex].latest_status = data.result.status;
        roomData[activeRoomIndex].latest_kerugian_rp = data.result.kerugian_rp;
        roomData[activeRoomIndex].report_count += 1;
        onStatusChangedHook(activeRoomIndex);
        renderSidebarList(roomSearchEl ? roomSearchEl.value : '');
      }

      modalFeedback.className = 'alert-banner alert-success';
      modalFeedback.style.marginTop = '12px';
      modalFeedback.style.marginBottom = '0';
      modalFeedback.textContent =
        'Laporan #' + data.report_id + ' tersimpan — Status: ' + data.result.status +
        ', Confidence: ' + data.result.confidence_pct + '%, Kerugian: ' + formatRupiah(data.result.kerugian_rp) + '/hari.';
      modalFeedback.classList.remove('hidden');
      modalDashboardLink.classList.remove('hidden');

      if (window.showToast) {
        window.showToast('Laporan ' + data.room.name + ' tersimpan (' + data.result.status + ').');
      }
    } catch (err) {
      modalFeedback.className = 'alert-banner alert-error';
      modalFeedback.style.marginTop = '12px';
      modalFeedback.style.marginBottom = '0';
      modalFeedback.textContent = err.message || 'Gagal menyimpan laporan ke database.';
      modalFeedback.classList.remove('hidden');
    } finally {
      modalSubmitBtn.disabled = false;
      modalSubmitBtn.textContent = 'Simpan Laporan';
    }
  });

  renderSidebarList('');

  // --- Graceful 2D Interactive Fallback (if offline / no WebGL) ---
  function mount2DFallback() {
    const canvasEl = document.getElementById('mbg-canvas');
    const labelsEl = document.getElementById('mbg-labels');
    if (canvasEl) canvasEl.style.display = 'none';
    if (labelsEl) labelsEl.style.display = 'none';

    const wrap = document.createElement('div');
    wrap.className = 'fallback-2d-wrap';
    const board = document.createElement('div');
    board.className = 'fallback-2d-board';

    const roomEls = [];
    roomData.forEach(function (room, index) {
      const vis = getStatusVisual(room.latest_status);
      const box = document.createElement('button');
      box.type = 'button';
      box.className = 'fallback-2d-room';
      box.style.left = ((room.x / 880) * 100) + '%';
      box.style.top = ((room.y / 1080) * 100) + '%';
      box.style.width = ((room.width / 880) * 100) + '%';
      box.style.height = ((room.height / 1080) * 100) + '%';
      box.style.background = vis.cssBg;
      box.textContent = String(index + 1).padStart(2, '0') + '. ' + room.name;
      box.addEventListener('click', function () {
        selected = index;
        highlightSidebarItem(index);
        openRoomModal(index);
      });
      board.appendChild(box);
      roomEls.push(box);
    });

    wrap.appendChild(board);
    container.appendChild(wrap);

    onStatusChangedHook = function (idx) {
      const vis = getStatusVisual(roomData[idx].latest_status);
      if (roomEls[idx]) roomEls[idx].style.background = vis.cssBg;
    };
  }

  // Try Three.js WebGL; fall back automatically if offline or WebGL disabled
  if (!window.THREE) {
    mount2DFallback();
    return;
  }

  let renderer;
  const canvas = document.getElementById('mbg-canvas');
  try {
    renderer = new THREE.WebGLRenderer({
      canvas: canvas,
      antialias: true,
      alpha: false,
      powerPreference: 'high-performance'
    });
  } catch (e) {
    mount2DFallback();
    return;
  }

  const labels = document.getElementById('mbg-labels');
  const toggleBtn = document.getElementById('mbg-open');
  const resetCamBtn = document.getElementById('mbg-reset-cam');

  renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 1.5));
  renderer.setClearColor(0xFFFFFF, 1);

  const scene = new THREE.Scene();
  scene.background = new THREE.Color(0xFFFFFF);

  const camera = new THREE.PerspectiveCamera(30, 1, 0.1, 200);
  const group = new THREE.Group();
  scene.add(group);

  scene.add(new THREE.AmbientLight(0xFFFFFF, 0.78));
  const dirLight = new THREE.DirectionalLight(0xFFFFFF, 0.42);
  dirLight.position.set(16, 28, 18);
  scene.add(dirLight);

  const shadowCanvas = document.createElement('canvas');
  shadowCanvas.width = shadowCanvas.height = 128;
  const ctx = shadowCanvas.getContext('2d');
  const grad = ctx.createRadialGradient(64, 64, 0, 64, 64, 64);
  grad.addColorStop(0, 'rgba(15, 23, 42, 0.09)');
  grad.addColorStop(1, 'rgba(15, 23, 42, 0)');
  ctx.fillStyle = grad;
  ctx.fillRect(0, 0, 128, 128);

  const shadow = new THREE.Mesh(
    new THREE.PlaneGeometry(26, 30),
    new THREE.MeshBasicMaterial({ map: new THREE.CanvasTexture(shadowCanvas), transparent: true, depthWrite: false })
  );
  shadow.rotation.x = -Math.PI / 2;
  shadow.position.y = 0.01;
  scene.add(shadow);

  const S = 0.02, CX = 455, CY = 550, H = 0.62, PT = 0.18, GAP = 0.82;

  const plate = new THREE.Mesh(
    new THREE.BoxGeometry(16.6, PT, 20.8),
    new THREE.MeshLambertMaterial({ color: 0xF1F5F9 })
  );
  plate.add(new THREE.LineSegments(
    new THREE.EdgesGeometry(plate.geometry),
    new THREE.LineBasicMaterial({ color: 0xCBD5E1 })
  ));
  group.add(plate);

  const rooms = [];
  const roomEdges = [];
  const feet = [];
  const roomLabels = [];
  const labelDims = [];
  const lastLabelPos = [];
  const hoverValues = roomData.map(function () { return 0; });

  function updateRoomLabelStatus(index) {
    const room = roomData[index];
    const vis = getStatusVisual(room.latest_status);
    const lbl = roomLabels[index];
    if (lbl) {
      lbl.innerHTML =
        '<span class="legend-dot ' + vis.dotClass + '"></span>' +
        '<span>' + escapeHtml(String(index + 1).padStart(2, '0') + '. ' + room.name) + '</span>';
    }
    if (roomEdges[index]) {
      roomEdges[index].material.color.setHex(vis.edgeHex);
    }
  }

  const labelFrag = document.createDocumentFragment();
  roomData.forEach(function (room, index) {
    const width = room.width * S;
    const depth = room.height * S;
    const x = (room.x + room.width / 2 - CX) * S;
    const z = (room.y + room.height / 2 - CY) * S;
    const y0 = PT / 2 + 0.01;
    const hw = width / 2;
    const hd = depth / 2;
    const vis = getStatusVisual(room.latest_status);

    group.add(new THREE.LineLoop(
      new THREE.BufferGeometry().setFromPoints([[-hw, -hd], [hw, -hd], [hw, hd], [-hw, hd]].map(function (pt) {
        return new THREE.Vector3(x + pt[0], y0, z + pt[1]);
      })),
      new THREE.LineBasicMaterial({ color: 0xCBD5E1 })
    ));

    const foot = new THREE.Mesh(
      new THREE.PlaneGeometry(width, depth),
      new THREE.MeshBasicMaterial({ color: 0xE2E8F0, transparent: true, opacity: 0, depthWrite: false })
    );
    foot.rotation.x = -Math.PI / 2;
    foot.position.set(x, y0 + 0.005, z);
    group.add(foot);
    feet.push(foot);

    const geometry = new THREE.BoxGeometry(width * 0.95, H, depth * 0.95);
    const mesh = new THREE.Mesh(
      geometry,
      new THREE.MeshLambertMaterial({ color: vis.hex, transparent: true, opacity: 0.92 })
    );
    const edges = new THREE.LineSegments(
      new THREE.EdgesGeometry(geometry),
      new THREE.LineBasicMaterial({ color: vis.edgeHex })
    );
    mesh.add(edges);
    mesh.userData = { index: index, x: x, z: z };
    mesh.visible = true;
    group.add(mesh);
    rooms.push(mesh);
    roomEdges.push(edges);

    const label = document.createElement('div');
    label.className = 'mbg-label';
    label.style.visibility = 'hidden';
    labelFrag.appendChild(label);
    roomLabels.push(label);
    labelDims.push({ w: 135, h: 26 });
    lastLabelPos.push({ x: -9999, y: -9999, vis: false, sel: false });
    updateRoomLabelStatus(index);
  });
  labels.appendChild(labelFrag);

  // Measure label dimensions ONCE outside the render loop (eliminates layout thrashing!)
  function measureLabelDims() {
    roomLabels.forEach(function (lbl, i) {
      const rect = lbl.getBoundingClientRect();
      labelDims[i] = {
        w: Math.max(80, Math.round(rect.width) || 135),
        h: Math.max(22, Math.round(rect.height) || 26)
      };
    });
  }
  measureLabelDims();

  onStatusChangedHook = function (idx) {
    updateRoomLabelStatus(idx);
    measureLabelDims();
  };

  let azimuth = 0.42;
  let polar = 0.78;
  let radius = 26;
  let open = true;
  let progress = 1;
  let down = null;
  let moved = 0;
  let viewWidth = 1;
  let viewHeight = 1;
  const SMALL = 0.28;
  const raycaster = new THREE.Raycaster();
  const pointer = new THREE.Vector2();
  const pickables = [plate].concat(rooms);

  function resize() {
    const rect = container.getBoundingClientRect();
    if (rect.width <= 0 || rect.height <= 0) return;
    viewWidth = rect.width;
    viewHeight = rect.height;
    renderer.setSize(viewWidth, viewHeight, false);
    camera.aspect = viewWidth / viewHeight;
    camera.updateProjectionMatrix();
    measureLabelDims();
  }
  window.addEventListener('resize', resize);
  resize();

  function hitAtClientXY(clientX, clientY) {
    const rect = canvas.getBoundingClientRect();
    pointer.set((clientX - rect.left) / rect.width * 2 - 1, -(clientY - rect.top) / rect.height * 2 + 1);
    raycaster.setFromCamera(pointer, camera);
    const hits = raycaster.intersectObjects(pickables, false);
    for (let i = 0; i < hits.length; i++) {
      if (hits[i].object.visible) return hits[i].object;
    }
    return null;
  }

  function toggleFloorPlan() {
    open = !open;
    if (!open) selected = -1;
    toggleBtn.textContent = open ? 'Tutup denah' : 'Buka denah';
    highlightSidebarItem(selected);
  }

  toggleBtn.addEventListener('click', toggleFloorPlan);
  if (resetCamBtn) {
    resetCamBtn.addEventListener('click', function () {
      azimuth = 0.42;
      polar = 0.78;
      radius = 26;
    });
  }

  // Throttle hover raycast to 1x per animation frame
  let pendingHoverEvent = null;
  canvas.addEventListener('pointerdown', function (event) {
    down = { x: event.clientX, y: event.clientY };
    moved = 0;
    canvas.setPointerCapture(event.pointerId);
  });

  canvas.addEventListener('pointermove', function (event) {
    if (down) {
      const dx = event.clientX - down.x;
      const dy = event.clientY - down.y;
      moved += Math.abs(dx) + Math.abs(dy);
      azimuth -= dx * 0.006;
      polar = Math.min(1.42, Math.max(0.28, polar - dy * 0.006));
      down = { x: event.clientX, y: event.clientY };
    } else if (!isModalOpen) {
      pendingHoverEvent = { x: event.clientX, y: event.clientY };
    }
  });

  canvas.addEventListener('pointerup', function (event) {
    down = null;
    if (moved >= 6) return;
    const obj = hitAtClientXY(event.clientX, event.clientY);
    if (!obj) return;
    if (open && obj.userData.index !== undefined) {
      selected = obj.userData.index;
      highlightSidebarItem(selected);
      openRoomModal(selected);
    } else if (!open) {
      toggleFloorPlan();
    }
  });

  canvas.addEventListener('wheel', function (event) {
    event.preventDefault();
    radius = Math.min(55, Math.max(13, radius + event.deltaY * 0.02));
  }, { passive: false });

  const projected = new THREE.Vector3();
  function ease(v) { return v * v * (3 - 2 * v); }

  let frameId = null;

  function startLoop() {
    if (frameId === null && !isModalOpen && !document.hidden) {
      frameId = requestAnimationFrame(loop);
    }
  }

  function stopLoop() {
    if (frameId !== null) {
      cancelAnimationFrame(frameId);
      frameId = null;
    }
  }

  onModalToggleHook = function (modalVisible) {
    if (modalVisible) {
      stopLoop();
    } else {
      startLoop();
    }
  };

  document.addEventListener('visibilitychange', function () {
    if (document.hidden) stopLoop();
    else startLoop();
  });

  function loop(now) {
    frameId = null;
    if (isModalOpen || document.hidden) return;
    frameId = requestAnimationFrame(loop);

    // Run throttled hover raycast once per frame
    if (pendingHoverEvent) {
      const obj = hitAtClientXY(pendingHoverEvent.x, pendingHoverEvent.y);
      hover = obj && obj.userData.index !== undefined ? obj.userData.index : -1;
      canvas.style.cursor = obj ? 'pointer' : 'grab';
      pendingHoverEvent = null;
    }

    const time = now * 0.001;
    progress += ((open ? 1 : 0) - progress) * 0.09;
    const scale = SMALL + (1 - SMALL) * ease(progress);
    if (!open && !down) azimuth += 0.004;

    group.scale.setScalar(scale);
    shadow.scale.setScalar(scale);
    group.position.y = 1.6 + Math.sin(time * 1.1) * 0.1;
    shadow.material.opacity = 0.85 - Math.sin(time * 1.1) * 0.08;
    group.updateMatrixWorld(true);

    camera.position.set(
      radius * Math.sin(polar) * Math.sin(azimuth),
      1.6 + radius * Math.cos(polar),
      radius * Math.sin(polar) * Math.cos(azimuth)
    );
    camera.lookAt(0, 1.5, 0);

    const labelPositions = [];
    for (let index = 0; index < rooms.length; index++) {
      const mesh = rooms[index];
      const level = ease(Math.min(1, Math.max(0, progress * 1.5 - (index / roomData.length) * 0.45)));
      hoverValues[index] += ((index === hover || index === selected ? 1 : 0) - hoverValues[index]) * 0.18;
      mesh.visible = level > 0.02;

      const lift = GAP * level + hoverValues[index] * 0.42;
      mesh.position.set(mesh.userData.x, PT / 2 + H / 2 + lift, mesh.userData.z);
      mesh.material.opacity = 0.92 * level;

      const vis = getStatusVisual(roomData[index].latest_status);
      if (index === selected) {
        mesh.material.color.setHex(0x22D3EE);
      } else if (index === hover) {
        mesh.material.color.setHex(vis.hoverHex);
      } else {
        mesh.material.color.setHex(vis.hex);
      }

      feet[index].material.opacity = 0.42 * level;

      const lbl = roomLabels[index];
      const cache = lastLabelPos[index];
      const shouldShow = level > 0.58;

      if (!shouldShow) {
        if (cache.vis) {
          lbl.style.visibility = 'hidden';
          cache.vis = false;
        }
        continue;
      }

      projected.set(mesh.userData.x, PT / 2 + H + lift + 0.14, mesh.userData.z);
      group.localToWorld(projected);
      projected.project(camera);

      const lw = labelDims[index].w;
      const lh = labelDims[index].h;
      let left = (projected.x * 0.5 + 0.5) * viewWidth;
      let top = (-projected.y * 0.5 + 0.5) * viewHeight;

      left = Math.max(lw / 2 + 8, Math.min(viewWidth - lw / 2 - 8, left));
      top = Math.max(lh + 8, Math.min(viewHeight - 66, top));

      for (let attempt = 0; attempt < 3; attempt++) {
        let overlaps = false;
        for (let j = 0; j < labelPositions.length; j++) {
          const pos = labelPositions[j];
          if (Math.abs(pos.left - left) < (pos.width + lw) * 0.5 + 4 &&
              Math.abs(pos.top - top) < (pos.height + lh) * 0.5 + 4) {
            overlaps = true;
            break;
          }
        }
        if (!overlaps) break;
        top = Math.min(viewHeight - 66, top + lh + 6);
      }

      labelPositions.push({ left: left, top: top, width: lw, height: lh });

      if (!cache.vis) {
        lbl.style.visibility = 'visible';
        cache.vis = true;
      }

      const isSel = index === selected;
      if (cache.sel !== isSel) {
        lbl.classList.toggle('selected', isSel);
        cache.sel = isSel;
      }

      const rx = Math.round(left * 2) * 0.5;
      const ry = Math.round(top * 2) * 0.5;
      if (Math.abs(rx - cache.x) >= 0.5 || Math.abs(ry - cache.y) >= 0.5) {
        lbl.style.transform = 'translate3d(' + rx + 'px,' + ry + 'px,0) translate(-50%,-100%)';
        cache.x = rx;
        cache.y = ry;
      }
    }

    renderer.render(scene, camera);
  }

  startLoop();

  window.addEventListener('beforeunload', function () {
    stopLoop();
    window.removeEventListener('resize', resize);
    renderer.dispose();
  });
});
