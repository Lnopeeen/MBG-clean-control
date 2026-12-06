(function () {
  const statusMeta = {
    'Pending': { label: 'Menunggu', className: 'report-workflow-pending' },
    'In Progress': { label: 'Sedang Dikerjakan', className: 'report-workflow-in-progress' },
    'Resolved': { label: 'Selesai', className: 'report-workflow-resolved' }
  };

  function updateReportRow(row, status) {
    const meta = statusMeta[status] || statusMeta.Pending;
    row.dataset.reportStatus = statusMeta[status] ? status : 'Pending';

    const badge = row.querySelector('.report-workflow-badge');
    if (badge) {
      badge.className = 'report-workflow-badge ' + meta.className;
      badge.textContent = meta.label;
    }

    row.querySelectorAll('.report-status-action').forEach(function (action) {
      action.disabled = row.dataset.reportStatus === 'Resolved'
        || action.dataset.nextStatus === row.dataset.reportStatus;
    });
  }

  document.addEventListener('click', async function (event) {
    const target = event.target;
    if (!target || typeof target.closest !== 'function') return;

    const button = target.closest('.report-status-action');
    if (!button || button.disabled) return;

    const row = button.closest('[data-report-row]');
    const reportId = Number(button.dataset.reportId || (row && row.dataset.reportId));
    const nextStatus = button.dataset.nextStatus;
    if (!row || !Number.isInteger(reportId) || reportId <= 0 || !statusMeta[nextStatus]) return;

    const previousStatus = row.dataset.reportStatus || 'Pending';
    row.querySelectorAll('.report-status-action').forEach(function (action) {
      action.disabled = true;
    });

    try {
      const csrfMeta = document.querySelector('meta[name="csrf-token"]');
      const csrfToken = csrfMeta ? csrfMeta.content : '';
      const response = await fetch('update_status.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-CSRF-Token': csrfToken
        },
        body: JSON.stringify({
          report_id: reportId,
          status: nextStatus,
          csrf_token: csrfToken
        })
      });
      const result = await response.json();
      if (!response.ok || !result.success) {
        throw new Error(result.error || 'Gagal memperbarui status laporan.');
      }

      updateReportRow(row, result.status);
      if (window.showToast) window.showToast(result.message || 'Status laporan berhasil diperbarui.');
    } catch (error) {
      updateReportRow(row, previousStatus);
      if (window.showToast) window.showToast(error.message || 'Gagal memperbarui status laporan.', true);
    }
  });
})();
