document.addEventListener('DOMContentLoaded', () => {
  if (!document.getElementById('assignmentsList')) return;
  loadUsers(); loadMedicines(); loadAssignments(); loadHistory();
  btnAssign.addEventListener('click', async () => {
    const user_id = selectUser.value, medicine_id = selectMedicine.value, qty = assignQty.value;
    if (!user_id) { showToast('لسه مفيش أعضاء في الجروب ده'); return; }
    if (!medicine_id) { showToast('لسه مفيش أدوية في الجروب ده'); return; }
    if (!qty || Number(qty) <= 0) { showToast('اكتب كمية صحيحة'); return; }
    try {
      const res = await apiPost('api/assignments_api.php?action=create', { user_id, medicine_id, qty });
      assignQty.value = '';
      loadAssignments();
      showToast(res.merged ? 'اتضافت الكمية على تخصيص موجود' : 'تم التخصيص');
    } catch (e) { showToast(e.message); }
  });
});

async function loadUsers() {
  try {
    const d = await apiGet('api/assignments_api.php?action=group_users');
    selectUser.innerHTML = d.users.length ? '' : '<option value="">مفيش أعضاء</option>';
    d.users.forEach(u => { const o = document.createElement('option'); o.value = u.id; o.textContent = u.username; selectUser.appendChild(o); });
  } catch (e) { showToast(e.message); }
}

async function loadMedicines() {
  try {
    const d = await apiGet('api/assignments_api.php?action=available_medicines');
    selectMedicine.innerHTML = d.medicines.length ? '' : '<option value="">مفيش أدوية</option>';
    d.medicines.forEach(m => { const o = document.createElement('option'); o.value = m.id; o.textContent = `${m.name} (${m.storage_name}) · ستوك ${m.stock}`; selectMedicine.appendChild(o); });
  } catch (e) { showToast(e.message); }
}

async function loadAssignments() {
  try {
    const d = await apiGet('api/assignments_api.php?action=list_for_group');
    assignmentsList.innerHTML = d.assignments.length ? '' : '<div class="muted">مفيش تخصيصات لسه</div>';
    d.assignments.forEach(a => {
      const row = document.createElement('div');
      row.className = 'visit-row';
      row.innerHTML = `<div class="visit-date">${escapeHtml(a.username)}</div>
        <div class="visit-note">${escapeHtml(a.medicine_name)} — متبقي <b>${a.remaining_qty}</b> من ${a.allocated_qty}</div>
        <div class="row" style="gap:6px"><button class="btn btn-sm edit-btn">تعديل الكمية</button><button class="btn btn-sm btn-danger delete-btn">حذف</button></div>`;
      row.querySelector('.edit-btn').addEventListener('click', () => editAssignment(a));
      row.querySelector('.delete-btn').addEventListener('click', () => deleteAssignment(a));
      assignmentsList.appendChild(row);
    });
  } catch (e) { showToast(e.message); }
}

async function editAssignment(a) {
  const v = prompt(`الكمية الكلية الجديدة لـ "${a.medicine_name}" مع ${a.username} (الحالية: ${a.allocated_qty}):`, a.allocated_qty);
  if (v === null) return;
  const n = Number(arNorm(v));
  if (!Number.isInteger(n) || n < 0) { showToast('اكتب رقم صحيح'); return; }
  try { await apiPost('api/assignments_api.php?action=update', { id: a.id, allocated_qty: n }); loadAssignments(); }
  catch (e) { showToast(e.message); }
}

async function deleteAssignment(a) {
  if (!confirm(`تمسح تخصيص "${a.medicine_name}" بتاع ${a.username}؟ سجل البيع بتاعه هيفضل موجود.`)) return;
  try { await apiPost('api/assignments_api.php?action=delete', { id: a.id }); loadAssignments(); }
  catch (e) { showToast(e.message); }
}

async function loadHistory() {
  try {
    const d = await apiGet('api/assignments_api.php?action=group_history');
    salesHistory.innerHTML = d.sales.length ? '' : '<div class="muted">مفيش بيع متسجل لسه</div>';
    d.sales.forEach(s => {
      const row = document.createElement('div');
      row.className = 'visit-row';
      row.innerHTML = `<div class="visit-date">${escapeHtml(s.username)}</div>
        <div class="visit-note">باع ${s.quantity} من "${escapeHtml(s.medicine_name || 'صنف ممسوح')}" — ${escapeHtml(s.reason)}</div>
        <div class="muted">${escapeHtml(s.created_at)}</div>`;
      salesHistory.appendChild(row);
    });
  } catch (e) { showToast(e.message); }
}
