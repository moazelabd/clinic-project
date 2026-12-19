let meds = [];
document.addEventListener('DOMContentLoaded', async () => {
  if (!document.getElementById('tLines')) return;
  try {
    const st = await apiGet('api/storages_api.php?action=list');
    const opts = st.storages.map(s => `<option value="${s.id}">${escapeHtml(s.name)}</option>`).join('');
    tFrom.innerHTML = opts; tTo.innerHTML = opts;
    if (st.storages.length > 1) tTo.selectedIndex = 1;
  } catch (e) { showToast(e.message); }
  tFrom.addEventListener('change', async () => { await loadMeds(); tLines.innerHTML = ''; addLine(); });
  btnAddT.addEventListener('click', addLine);
  btnTransfer.addEventListener('click', go);
  await loadMeds(); addLine(); loadList();
});

async function loadMeds() {
  try { meds = (await apiGet('api/medicines_api.php?action=list&storage_id=' + tFrom.value)).medicines.filter(m => m.stock > 0); }
  catch (e) { showToast(e.message); }
}

function addLine() {
  const el = document.createElement('div');
  el.className = 'row';
  el.style.gap = '8px';
  el.innerHTML = `<select class="input t-med" style="flex:3 1 220px">${meds.map(m => `<option value="${m.id}">${escapeHtml(m.name)} · متاح ${m.stock}</option>`).join('') || '<option value="">مفيش أصناف فيها ستوك</option>'}</select>
    <input class="input t-qty" type="text" autocomplete="off" inputmode="numeric" min="1" placeholder="الكمية" style="flex:1 1 90px">
    <button class="del" aria-label="حذف السطر">✕</button>`;
  el.querySelector('.del').addEventListener('click', () => el.remove());
  tLines.appendChild(el);
}

async function go() {
  if (tFrom.value === tTo.value) { showToast('اختار مخزنين مختلفين'); return; }
  const items = [...tLines.children].map(el => ({ medicine_id: el.querySelector('.t-med').value, qty: Number(arNorm(el.querySelector('.t-qty').value)) || 0 })).filter(i => i.medicine_id && i.qty > 0);
  if (!items.length) { showToast('ضيف صنف وكمية'); return; }
  btnTransfer.disabled = true;
  try {
    await apiPost('api/transfers_api.php?action=create', { from_storage_id: tFrom.value, to_storage_id: tTo.value, note: tNote.value.trim(), items: JSON.stringify(items) });
    showToast('اتنقلت البضاعة');
    tNote.value = ''; await loadMeds(); tLines.innerHTML = ''; addLine(); loadList();
  } catch (e) { showToast(e.message); } finally { btnTransfer.disabled = false; }
}

async function loadList() {
  try {
    const d = await apiGet('api/transfers_api.php?action=list');
    tList.innerHTML = d.transfers.length ? '' : '<div class="muted">لسه مفيش تحويلات</div>';
    d.transfers.forEach(t => {
      const div = document.createElement('div');
      div.className = 'li';
      div.innerHTML = `<span><b>${escapeHtml(t.from_name)} ← ${escapeHtml(t.to_name)}</b><div class="muted">${escapeHtml(t.items || '')}${t.note ? ' · ' + escapeHtml(t.note) : ''}</div></span><span class="muted">${escapeHtml(t.created_at.slice(0, 16))}<br>${escapeHtml(t.by_name)}</span>`;
      tList.appendChild(div);
    });
  } catch (e) { showToast(e.message); }
}
