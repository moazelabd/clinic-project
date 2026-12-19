const money = (n) => Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
let medicines = [];

document.addEventListener('DOMContentLoaded', async () => {
  if (!document.getElementById('pLines')) return;
  try {
    const st = await apiGet('api/storages_api.php?action=list');
    pStorage.innerHTML = st.storages.map(s => `<option value="${s.id}">${escapeHtml(s.name)}</option>`).join('');
    const sup = await apiGet('api/purchases_api.php?action=suppliers');
    supList.innerHTML = sup.suppliers.map(s => `<option value="${escapeHtml(s)}">`).join('');
  } catch (e) { showToast(e.message); }
  pStorage.addEventListener('change', loadMeds);
  btnAddLine.addEventListener('click', () => addLine());
  pLines.addEventListener('input', calc);
  btnSavePurchase.addEventListener('click', save);
  await loadMeds();
  addLine();
  loadList();
});

async function loadMeds() {
  try {
    const d = await apiGet('api/medicines_api.php?action=list&storage_id=' + pStorage.value);
    medicines = d.medicines;
    medList.innerHTML = medicines.map(m => `<option value="${escapeHtml(m.name)}">`).join('');
  } catch (e) { showToast(e.message); }
}

function addLine() {
  const el = document.createElement('div');
  el.className = 'card';
  el.style.cssText = 'padding:10px;display:flex;flex-direction:column;gap:8px;background:#FAFBFC';
  el.innerHTML = `
    <div class="row" style="gap:8px">
      <label class="field" style="flex:3 1 220px">الصنف (اختار أو اكتب اسم جديد)<input class="input l-name" list="medList" dir="auto" autocomplete="off"></label>
      <label class="field" style="flex:1 1 90px">الكمية<input class="input l-qty" type="text" autocomplete="off" inputmode="numeric" min="1"></label>
      <button class="del l-del" aria-label="حذف السطر" style="align-self:center">✕</button>
    </div>
    <div class="row" style="gap:8px">
      <label class="field" style="flex:1 1 100px">سعر الشراء<input class="input l-cost" type="text" autocomplete="off" inputmode="decimal" step="0.01" min="0"></label>
      <label class="field" style="flex:1 1 80px">خصم المورد %<input class="input l-disc" type="text" autocomplete="off" inputmode="decimal" step="0.5" min="0" max="100" value="0"></label>
      <label class="field" style="flex:1 1 100px">سعر البيع (اختياري)<input class="input l-sell" type="text" autocomplete="off" inputmode="decimal" step="0.01" min="0"></label>
      <label class="field" style="flex:1 1 110px">التشغيلة<input class="input l-batch" dir="ltr"></label>
      <label class="field" style="flex:1 1 140px">الصلاحية<input class="input l-exp" type="date"></label>
    </div>`;
  el.querySelector('.l-del').addEventListener('click', () => { el.remove(); calc(); });
  el.querySelector('.l-name').addEventListener('change', (e) => {
    const m = medicines.find(x => arNorm(x.name) === arNorm(e.target.value));
    if (m && !el.querySelector('.l-sell').value) el.querySelector('.l-sell').placeholder = 'الحالي ' + m.price;
  });
  pLines.appendChild(el);
}

function lines() {
  return [...pLines.children].map(el => ({
    name: el.querySelector('.l-name').value.trim(),
    qty: Number(arNorm(el.querySelector('.l-qty').value)) || 0,
    cost: Number(arNorm(el.querySelector('.l-cost').value)) || 0,
    discount_pct: Number(arNorm(el.querySelector('.l-disc').value)) || 0,
    sell_price: Number(arNorm(el.querySelector('.l-sell').value)) || 0,
    batch_no: el.querySelector('.l-batch').value.trim(),
    expiry_date: el.querySelector('.l-exp').value,
  })).filter(l => l.name && l.qty > 0);
}

function calc() {
  pTotal.textContent = money(lines().reduce((a, l) => a + l.qty * l.cost * (100 - l.discount_pct) / 100, 0));
}

async function save() {
  const items = lines();
  if (!pSupplier.value.trim()) { showToast('اكتب اسم المورد'); return; }
  if (!items.length) { showToast('ضيف صنف واحد على الأقل بكميته'); return; }
  btnSavePurchase.disabled = true;
  const win = window.open('', '_blank');
  try {
    const r = await apiPost('api/purchases_api.php?action=create', {
      storage_id: pStorage.value, supplier: pSupplier.value.trim(), supplier_invoice_no: pSupInv.value.trim(),
      note: pNote.value.trim(), items: JSON.stringify(items),
    });
    showToast('اتحفظت فاتورة مشتريات #' + r.id + ' واتضافت للمخزن');
    if (win) win.location = 'purchase_invoice.php?print=1&id=' + r.id;
    pLines.innerHTML = ''; pSupInv.value = ''; pNote.value = ''; addLine(); calc();
    loadMeds(); loadList();
  } catch (e) { if (win) win.close(); showToast(e.message); } finally { btnSavePurchase.disabled = false; }
}

async function loadList() {
  try {
    const d = await apiGet('api/purchases_api.php?action=list');
    pList.innerHTML = d.purchases.length ? '' : '<div class="muted">لسه مفيش مشتريات</div>';
    d.purchases.forEach(p => {
      const div = document.createElement('div');
      div.className = 'li';
      div.innerHTML = `<span><a href="purchase_invoice.php?id=${p.id}" target="_blank">#${p.id}</a> · ${escapeHtml(p.supplier)}${p.supplier_invoice_no ? ' (' + escapeHtml(p.supplier_invoice_no) + ')' : ''}<div class="muted">${escapeHtml(p.storage)} · ${p.items} صنف · ${escapeHtml(p.created_at.slice(0, 16))} · ${escapeHtml(p.by_name)}</div></span><b>${money(p.total)}</b>`;
      pList.appendChild(div);
    });
  } catch (e) { showToast(e.message); }
}
