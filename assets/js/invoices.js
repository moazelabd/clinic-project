let sales = [];
const selected = new Set();
const money = (n) => Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const today = () => new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);

document.addEventListener('DOMContentLoaded', () => {
  if (!document.getElementById('invBody')) return;
  document.getElementById('fFrom').value = today();
  document.getElementById('fTo').value = today();
  ['fFrom', 'fTo', 'fSeller'].forEach(id => on(id, 'change', load));
  let t; on('fQ', 'input', () => { clearTimeout(t); t = setTimeout(load, 250); });
  if (IS_ADMIN) loadSellers();

  document.getElementById('btnMerge').addEventListener('click', () => openPdf('ids=' + [...selected].join(',') + '&mode=merge'));
  document.getElementById('btnEach').addEventListener('click', () => openPdf('ids=' + [...selected].join(',') + '&mode=each'));
  document.getElementById('btnDaily').addEventListener('click', () => {
    const seller = document.getElementById('fSeller')?.value || '';
    openPdf('daily=' + document.getElementById('fFrom').value + (seller ? '&seller_id=' + seller : ''));
  });
  load();
});

function openPdf(query) { window.open('invoice.php?print=1&' + query, '_blank'); }

async function loadSellers() {
  try {
    const d = await apiGet('api/sales_api.php?action=sellers');
    const sel = document.getElementById('fSeller');
    d.sellers.forEach(u => { const o = document.createElement('option'); o.value = u.id; o.textContent = u.username; sel.appendChild(o); });
  } catch (e) { showToast(e.message); }
}

async function load() {
  const p = new URLSearchParams({ action: 'list', from: fFrom.value, to: fTo.value });
  const seller = document.getElementById('fSeller')?.value; if (seller) p.set('seller_id', seller);
  const q = document.getElementById('fQ').value.trim(); if (q) p.set('q', q);
  try {
    const d = await apiGet('api/sales_api.php?' + p);
    sales = d.sales;
    selected.clear();
    document.getElementById('stTotal').textContent = money(d.total);
    document.getElementById('stCount').textContent = sales.length;
    render();
  } catch (e) { showToast(e.message); }
}

function fmtDate(s) {
  const d = new Date(s.replace(' ', 'T'));
  return d.toLocaleDateString('ar-EG', { day: '2-digit', month: '2-digit' }) + ' · ' + d.toLocaleTimeString('ar-EG', { hour: '2-digit', minute: '2-digit' });
}

function cancelBtn(s) {
  return IS_ADMIN && s.status === 'active' ? ' <button class="btn btn-sm return-btn">مرتجع</button> <button class="btn btn-sm btn-danger cancel-btn">إلغاء</button>' : '';
}

let retSale = null, retRows = [];
async function openReturn(id) {
  try {
    const d = await apiGet('api/sales_api.php?action=detail&id=' + id);
    retSale = d.sale; retRows = d.items;
    retTitle.textContent = 'مرتجع من فاتورة #' + id + ' · ' + d.sale.customer;
    retItems.innerHTML = '';
    retReason.value = '';
    d.items.forEach(it => {
      const left = it.qty - it.returned_qty;
      const row = document.createElement('div');
      row.className = 'li';
      row.innerHTML = `<span><b>${escapeHtml(it.name)}</b><div class="muted">${escapeHtml(it.batch_no || '')} ${escapeHtml(it.expiry_date || '')} · اتباع ${it.qty}${it.returned_qty ? ' · رجع قبل كده ' + it.returned_qty : ''}</div></span>
        <input class="input" type="text" autocomplete="off" inputmode="numeric" min="0" max="${left}" value="0" style="width:80px;text-align:center" ${left <= 0 ? 'disabled' : ''} data-id="${it.id}">`;
      retItems.appendChild(row);
    });
    retItems.oninput = calcReturn;
    calcReturn();
    openModal('modalReturn');
  } catch (e) { showToast(e.message); }
}
function calcReturn() {
  let t = 0;
  retItems.querySelectorAll('input[data-id]').forEach(inp => {
    const it = retRows.find(r => String(r.id) === inp.dataset.id);
    const q = Math.min(Number(arNorm(inp.value)) || 0, it.qty - it.returned_qty);
    t += Number(it.line_total) * q / it.qty;
  });
  retTotal.textContent = 'قيمة المرتجع: ' + money(t);
}
document.addEventListener('DOMContentLoaded', () => {
  on('btnDoReturn', 'click', async () => {
    const items = [...retItems.querySelectorAll('input[data-id]')].map(i => ({ item_id: Number(i.dataset.id), qty: Number(arNorm(i.value)) || 0 })).filter(x => x.qty > 0);
    if (!items.length) { showToast('اكتب كمية راجعة'); return; }
    btnDoReturn.disabled = true;
    try {
      const r = await apiPost('api/sales_api.php?action=return', { id: retSale.id, reason: retReason.value.trim(), items: JSON.stringify(items) });
      closeModal('modalReturn');
      showToast('اتسجل مرتجع بقيمة ' + money(r.total));
      load();
    } catch (e) { showToast(e.message); } finally { btnDoReturn.disabled = false; }
  });
});

async function cancelSale(id) {
  const reason = prompt('إلغاء الفاتورة #' + id + '؟ الأصناف هترجع للستوك والمبلغ هيتشال من مديونية العميل.\nاكتب السبب (اختياري):');
  if (reason === null) return;
  try {
    await apiPost('api/sales_api.php?action=cancel', { id, reason });
    showToast('اتلغت الفاتورة #' + id);
    load();
  } catch (e) { showToast(e.message); }
}

function toggle(id, on) { on ? selected.add(id) : selected.delete(id); render(); }

function render() {
  const body = document.getElementById('invBody');
  const cards = document.getElementById('invCards');
  body.innerHTML = ''; cards.innerHTML = '';
  if (!sales.length) {
    body.innerHTML = '<tr><td colspan="8" class="empty">مفيش فواتير في الفترة دي</td></tr>';
    cards.innerHTML = '<div class="empty">مفيش فواتير في الفترة دي</div>';
  }
  sales.forEach(s => {
    const isSel = selected.has(s.id);
    const off = s.status !== 'active';
    const tr = document.createElement('tr');
    if (isSel) tr.className = 'sel';
    if (off) tr.style.cssText = 'opacity:.55';
    tr.innerHTML = `<td><input type="checkbox" class="chk" ${isSel ? 'checked' : ''} aria-label="اختيار ${s.id}"></td>
      <td><b>${s.id}</b></td><td>${fmtDate(s.created_at)}</td><td>${escapeHtml(s.seller)}</td>
      <td>${escapeHtml(s.customer)}</td><td>${s.items}</td><td><b style="${off ? 'text-decoration:line-through' : ''}">${money(s.total - s.returned_total)}</b>${Number(s.returned_total) > 0 ? ' <span class="pill">مرتجع ' + money(s.returned_total) + '</span>' : ''}${off ? ' <span class="pill" style="background:#FEF3F2;color:var(--danger)">ملغاة</span>' : ''}</td>
      <td><a href="invoice.php?ids=${s.id}" target="_blank">PDF</a>${cancelBtn(s)}</td>`;
    tr.querySelector('input').addEventListener('change', (e) => toggle(s.id, e.target.checked));
    tr.querySelector('.cancel-btn')?.addEventListener('click', () => cancelSale(s.id));
    tr.querySelector('.return-btn')?.addEventListener('click', () => openReturn(s.id));
    body.appendChild(tr);

    const card = document.createElement('label');
    card.className = 'card';
    card.style.cssText = 'display:flex;gap:12px;align-items:center;cursor:pointer;padding:12px 14px;' + (isSel ? 'border:2px solid var(--brand-2)' : '');
    card.innerHTML = `<input type="checkbox" class="chk" ${isSel ? 'checked' : ''}>
      <div style="flex:1;min-width:0"><div style="display:flex;justify-content:space-between"><b>#${s.id}</b><b>${money(s.total - s.returned_total)}</b></div>
      <div class="muted">${escapeHtml(s.customer)}${off ? ' · <b style="color:var(--danger)">ملغاة</b>' : ''}</div><div class="muted">${fmtDate(s.created_at)} · ${escapeHtml(s.seller)}</div></div>
      <div style="display:flex;flex-direction:column;gap:6px"><a href="invoice.php?ids=${s.id}" target="_blank" class="btn" style="padding:8px 12px;text-decoration:none;text-align:center">PDF</a>${cancelBtn(s)}</div>`;
    card.querySelector('input').addEventListener('change', (e) => toggle(s.id, e.target.checked));
    card.querySelector('.cancel-btn')?.addEventListener('click', (e) => { e.preventDefault(); cancelSale(s.id); });
    card.querySelector('.return-btn')?.addEventListener('click', (e) => { e.preventDefault(); openReturn(s.id); });
    cards.appendChild(card);
  });
  const selTotal = sales.filter(s => selected.has(s.id) && s.status === 'active').reduce((a, s) => a + Number(s.total) - Number(s.returned_total), 0);
  document.getElementById('selCount').textContent = selected.size;
  document.getElementById('selTotal').textContent = money(selTotal);
  document.getElementById('bulk').classList.toggle('show', selected.size > 0);
  document.getElementById('btnMerge').disabled = selected.size < 2;
}
