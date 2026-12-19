let currentStorageId = null;
let storages = [];
let searchDebounce = null;
const money = (n) => Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

document.addEventListener('DOMContentLoaded', () => {
  if (!document.getElementById('storageList')) return;
  loadStorages();

  on('btnAddStorage', 'click', () => { newStorageName.value = ''; openModal('modalAddStorage'); });
  on('confirmAddStorage', 'click', async () => {
    const name = newStorageName.value.trim();
    if (!name) { showToast('اكتب اسم المخزن'); return; }
    try { await apiPost('api/storages_api.php?action=add', { name }); closeModal('modalAddStorage'); loadStorages(); }
    catch (e) { showToast(e.message); }
  });
  on('btnDeleteStorage', 'click', async () => {
    if (!currentStorageId || !confirm('متأكد؟ هيتمسح المخزن وكل الأصناف اللي جواه.')) return;
    try {
      await apiPost('api/storages_api.php?action=delete', { id: currentStorageId });
      currentStorageId = null; storageContent.style.display = 'none'; loadStorages();
    } catch (e) { showToast(e.message); }
  });
  on('btnAddMedicine', 'click', () => openMedicineModal(null));
  on('searchInput', 'input', (e) => { clearTimeout(searchDebounce); searchDebounce = setTimeout(() => loadMedicines(e.target.value), 250); });
  on('btnAddBatch', 'click', () => { addBatchRow({}); });
  ['medPrice', 'medDiscount'].forEach(id => on(id, 'input', showValue));
  on('batchRows', 'input', showValue);
  on('confirmMedicine', 'click', saveMedicine);
  on('btnDeleteMedicine', 'click', deleteMedicine);
});

async function loadStorages() {
  try {
    const d = await apiGet('api/storages_api.php?action=list');
    storages = d.storages;
    const t = d.totals || { value_gross: 0, value_net: 0, units: 0 };
    tGross.textContent = money(t.value_gross);
    tNet.textContent = money(t.value_net);
    tDiff.textContent = money(t.value_gross - t.value_net);
    tUnits.textContent = Number(t.units).toLocaleString('en-US');
    const list = document.getElementById('storageList');
    list.innerHTML = storages.length ? '' : '<div class="empty">لسه مفيش مخازن</div>';
    storages.forEach(s => {
      const b = document.createElement('button');
      b.className = 'storage-card' + (s.id === currentStorageId ? ' on' : '');
      b.innerHTML = `<b>${escapeHtml(s.name)}</b><span class="v">${money(s.value_net)}</span>`
        + `<span class="muted">قبل الخصم ${money(s.value_gross)} · فرق ${money(s.value_gross - s.value_net)}</span>`
        + `<span class="muted">${s.items} صنف · ${s.units} وحدة</span>`;
      b.addEventListener('click', () => selectStorage(s.id, s.name));
      list.appendChild(b);
    });
  } catch (e) { showToast(e.message); }
}

function selectStorage(id, name) {
  currentStorageId = id;
  storageContent.style.display = 'block';
  storageTitle.textContent = name;
  searchInput.value = '';
  loadStorages();
  loadMedicines('');
  storageContent.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

async function loadMedicines(q) {
  if (!currentStorageId) return;
  try {
    const d = await apiGet('api/medicines_api.php?action=list&storage_id=' + encodeURIComponent(currentStorageId) + (q ? '&q=' + encodeURIComponent(q) : ''));
    const grid = document.getElementById('medicineGrid');
    grid.innerHTML = d.medicines.length ? '' : '<div class="empty">مفيش أصناف</div>';
    d.medicines.forEach(m => {
      const gross = m.stock * m.price, net = gross * (100 - m.discount_pct) / 100;
      const r = document.createElement('button');
      r.className = 'med-row';
      const low = m.stock < 10 ? ' style="color:var(--warn)"' : '';
      r.innerHTML = `<b>${escapeHtml(m.name)}</b><span class="val">${money(net)}</span>`
        + `<span class="muted"><span${low}>${m.stock} وحدة</span> × ${money(m.price)} · خصم ${Number(m.discount_pct)}%`
        + `${m.expiry_date ? ' · صلاحية ' + escapeHtml(m.expiry_date.slice(0, 7)) : ''}</span>`
        + `<span class="muted" style="text-align:left">قبل ${money(gross)}</span>`;
      r.addEventListener('click', () => openMedicineModal(m));
      grid.appendChild(r);
    });
  } catch (e) { showToast(e.message); }
}

let origBatches = '[]';
function addBatchRow(b, ro) {
  const row = document.createElement('div');
  row.className = 'batch-row';
  row.innerHTML = `<input class="input b-no" placeholder="التشغيلة" maxlength="50" dir="ltr" value="${escapeHtml(b.batch_no || '')}">
    <input class="input b-exp" type="date" value="${escapeHtml(b.expiry_date || '')}">
    <input class="input b-qty" type="text" autocomplete="off" inputmode="numeric" min="0" placeholder="الكمية" value="${b.qty ?? ''}">
    <button type="button" class="del" aria-label="حذف التشغيلة">✕</button>`;
  if (ro) row.querySelectorAll('input,button').forEach(x => x.disabled = true);
  row.querySelector('.del').addEventListener('click', () => { row.remove(); showValue(); });
  const exp = b.expiry_date && b.expiry_date < new Date().toISOString().slice(0, 10);
  if (exp) row.querySelector('.b-exp').style.color = 'var(--danger)';
  batchRows.appendChild(row);
}
function readBatches() {
  return [...batchRows.querySelectorAll('.batch-row')].map(r => ({
    batch_no: r.querySelector('.b-no').value.trim(),
    expiry_date: r.querySelector('.b-exp').value,
    qty: parseInt(arNorm(r.querySelector('.b-qty').value) || '0', 10),
  })).filter(b => b.qty > 0);
}
function totalQty() { return readBatches().reduce((a, b) => a + b.qty, 0); }

function showValue() {
  const gross = totalQty() * (Number(medPrice.value) || 0);
  const net = gross * (100 - (Number(medDiscount.value) || 0)) / 100;
  medValue.textContent = 'قيمة الصنف: ' + money(gross) + ' · بعد الخصم ' + money(net);
}

function openMedicineModal(med) {
  medicineModalTitle.textContent = med ? (IS_ADMIN ? 'تعديل الصنف' : 'بيانات الصنف') : 'إضافة صنف';
  medId.value = med ? med.id : '';
  medName.value = med ? med.name : '';
  medPrice.value = med ? med.price : '';
  medDiscount.value = med ? med.discount_pct : 0;
  batchRows.innerHTML = '';
  origBatches = '[]';
  medImage.value = '';
  const ro = med && !IS_ADMIN;
  ['medName', 'medPrice', 'medDiscount'].forEach(id => document.getElementById(id).disabled = ro);
  ['medImageWrap', 'btnAddBatch', 'confirmMedicine'].forEach(id => document.getElementById(id).style.display = ro ? 'none' : '');
  if (med) {
    apiGet('api/medicines_api.php?action=batches&id=' + med.id).then(d => {
      d.batches.forEach(b => addBatchRow(b, ro));
      origBatches = JSON.stringify(readBatches());
      showValue();
    }).catch(e => showToast(e.message));
  } else addBatchRow({});
  btnDeleteMedicine.style.display = (med && IS_ADMIN) ? 'inline-block' : 'none';
  showValue();
  openModal('modalMedicine');
}

async function saveMedicine() {
  const name = medName.value.trim();
  if (!name) { showToast('اكتب اسم الصنف'); return; }
  const fd = new FormData();
  fd.append('name', name);
  fd.append('price', medPrice.value || '0');
  fd.append('discount_pct', medDiscount.value || '0');
  const batches = JSON.stringify(readBatches());
  fd.append('batches', batches);
  if (medImage.files[0]) fd.append('image', medImage.files[0]);
  try {
    if (medId.value) {
      fd.append('id', medId.value);
      await apiPost('api/medicines_api.php?action=update', fd);
      if (batches !== origBatches) await apiPost('api/medicines_api.php?action=save_batches', { id: medId.value, batches });
    } else { fd.append('storage_id', currentStorageId); await apiPost('api/medicines_api.php?action=add', fd); }
    closeModal('modalMedicine');
    loadMedicines(searchInput.value);
    loadStorages();
  } catch (e) { showToast(e.message); }
}

async function deleteMedicine() {
  if (!medId.value || !confirm('متأكد إنك عايز تمسح الصنف ده؟')) return;
  try {
    await apiPost('api/medicines_api.php?action=delete', { id: medId.value });
    closeModal('modalMedicine'); loadMedicines(searchInput.value); loadStorages();
  } catch (e) { showToast(e.message); }
}
