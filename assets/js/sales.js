document.addEventListener('DOMContentLoaded', () => {
  if (!document.getElementById('assignmentsList')) return;
  loadAssignments(); loadHistory();
  confirmSell.addEventListener('click', async () => {
    const quantity = sellQty.value, reason = sellReason.value.trim();
    if (!quantity || Number(quantity) <= 0) { showToast('اكتب كمية صحيحة'); return; }
    if (!reason) { showToast('التفاصيل إجبارية'); return; }
    confirmSell.disabled = true;
    try {
      await apiPost('api/assignments_api.php?action=sell', { assignment_id: sellAssignmentId.value, quantity, reason });
      closeModal('modalSell');
      showToast('اتسجل البيع');
      loadAssignments(); loadHistory();
    } catch (e) { showToast(e.message); } finally { confirmSell.disabled = false; }
  });
});

async function loadAssignments() {
  try {
    const d = await apiGet('api/assignments_api.php?action=my_list');
    assignmentsList.innerHTML = d.assignments.length ? '' : '<div class="muted">لسه مفيش أدوية متخصصة ليك</div>';
    d.assignments.forEach(a => {
      const row = document.createElement('div');
      row.className = 'visit-row';
      row.innerHTML = `<div class="visit-date">${escapeHtml(a.medicine_name)}</div>
        <div class="visit-note">متبقي <b>${a.remaining_qty}</b> من ${a.allocated_qty} · ${escapeHtml(a.storage_name)}</div>
        <button class="btn btn-sm btn-primary" ${a.remaining_qty <= 0 ? 'disabled' : ''}>تسجيل بيع</button>`;
      row.querySelector('button').addEventListener('click', () => {
        sellModalTitle.textContent = 'بيع من: ' + a.medicine_name;
        sellAssignmentId.value = a.id;
        sellQty.value = ''; sellQty.max = a.remaining_qty; sellReason.value = '';
        openModal('modalSell');
      });
      assignmentsList.appendChild(row);
    });
  } catch (e) { showToast(e.message); }
}

async function loadHistory() {
  try {
    const d = await apiGet('api/assignments_api.php?action=my_history');
    salesHistory.innerHTML = d.sales.length ? '' : '<div class="muted">لسه مسجلتش بيع</div>';
    d.sales.forEach(s => {
      const row = document.createElement('div');
      row.className = 'visit-row';
      row.innerHTML = `<div class="visit-date">${escapeHtml(s.medicine_name || 'صنف ممسوح')} × ${s.quantity}</div>
        <div class="visit-note">${escapeHtml(s.reason)}</div><div class="muted">${escapeHtml(s.created_at)}</div>`;
      salesHistory.appendChild(row);
    });
  } catch (e) { showToast(e.message); }
}
