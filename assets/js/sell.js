const cart = [];               // {medicine_id, name, stock, price, discount_pct, qty, meta}
let customers = [];
let searchTimer = null;
const money = (n) => Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

document.addEventListener('DOMContentLoaded', () => {
  if (!document.getElementById('cart')) return;
  loadCustomers();
  if (IS_ADMIN) loadSellers();

  const search = document.getElementById('medSearch');
  search.addEventListener('input', () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => searchMeds(search.value.trim()), 200);
  });
  document.addEventListener('click', (e) => {
    if (!e.target.closest('.search-wrap')) document.getElementById('results').hidden = true;
  });
  document.getElementById('customerInput').addEventListener('input', updateCustomerHint);
  document.getElementById('btnSave').addEventListener('click', () => save(false));
  document.getElementById('btnSavePrint').addEventListener('click', () => save(true));
});

async function loadCustomers() {
  try {
    const d = await apiGet('api/customers_api.php?action=list');
    customers = d.customers;
    const dl = document.getElementById('customerList');
    dl.innerHTML = '';
    customers.forEach(c => { const o = document.createElement('option'); o.value = c.name; dl.appendChild(o); });
    updateCustomerHint();
  } catch (e) { showToast(e.message); }
}

async function loadSellers() {
  try {
    const d = await apiGet('api/sales_api.php?action=sellers');
    const sel = document.getElementById('sellerSelect');
    const me = document.querySelector('meta[name="user-id"]').content;
    d.sellers.filter(u => String(u.id) !== me).forEach(u => {
      const o = document.createElement('option'); o.value = u.id; o.textContent = u.username; sel.appendChild(o);
    });
  } catch (e) { showToast(e.message); }
}

function currentCustomer() {
  const name = document.getElementById('customerInput').value.trim();
  return customers.find(c => c.name === name) || null;
}

function updateCustomerHint() {
  const name = document.getElementById('customerInput').value.trim();
  const c = currentCustomer();
  document.getElementById('customerHint').textContent =
    !name ? '' : c ? 'المديونية الحالية: ' + money(c.balance) : 'مخزن جديد — هيتضاف مع الفاتورة';
  render();
}

async function searchMeds(q) {
  const box = document.getElementById('results');
  if (!q) { box.hidden = true; return; }
  try {
    const d = await apiGet('api/sales_api.php?action=search_medicines&q=' + encodeURIComponent(q));
    box.innerHTML = '';
    if (!d.medicines.length) box.innerHTML = '<div class="empty">مفيش نتايج</div>';
    d.medicines.forEach(m => {
      const b = document.createElement('button');
      const low = m.stock < 10 ? ' low' : '';
      const expired = m.expiry_date && m.expiry_date < new Date().toISOString().slice(0, 10);
      b.innerHTML = `<span><b>${escapeHtml(m.name)}</b> <span class="muted">${escapeHtml(m.storage_name)}</span></span>`
        + (expired ? '<span style="color:var(--danger);font-weight:700">منتهي الصلاحية</span>' : `<span class="muted${low}">ستوك ${m.stock} · ${money(m.price)}</span>`);
      b.addEventListener('click', () => addToCart(m));
      box.appendChild(b);
    });
    box.hidden = false;
  } catch (e) { showToast(e.message); }
}

function addToCart(m) {
  document.getElementById('results').hidden = true;
  document.getElementById('medSearch').value = '';
  if (m.stock <= 0) { showToast('الصنف ده خلص من الستوك'); return; }
  if (m.expiry_date && m.expiry_date < new Date().toISOString().slice(0, 10)) { showToast('الصنف ده صلاحيته منتهية'); return; }
  const found = cart.find(i => i.medicine_id === m.id);
  if (found) { found.qty = Math.min(found.qty + 1, found.stock); }
  else {
    const meta = [m.expiry_date ? m.expiry_date.slice(0, 7) : '', m.batch_no || ''].filter(Boolean).join(' · ');
    cart.push({ medicine_id: m.id, name: m.name, stock: m.stock, price: Number(m.price), discount_pct: Number(m.discount_pct || 0), maxDisc: IS_ADMIN ? 100 : Number(m.discount_pct || 0), qty: 1, meta });
  }
  render();
}

function lineCalc(i) {
  const gross = i.qty * i.price;
  const disc = Math.round(gross * i.discount_pct) / 100;
  return { gross, disc, total: gross - disc };
}

function render() {
  const box = document.getElementById('cart');
  box.innerHTML = '';
  if (!cart.length) box.innerHTML = '<div class="empty">لسه مفيش أصناف</div>';
  cart.forEach((i, idx) => {
    const el = document.createElement('div');
    el.className = 'item';
    el.innerHTML = `
      <div><div class="name">${escapeHtml(i.name)}</div><div class="muted">${escapeHtml(i.meta)} · متاح ${i.stock}</div></div>
      <button class="del" aria-label="حذف">✕</button>
      <div class="ctrl">
        <button class="step" data-d="1" aria-label="زيادة">+</button>
        <input class="input qty" type="number" inputmode="numeric" min="1" max="${i.stock}" value="${i.qty}" aria-label="الكمية">
        <button class="step" data-d="-1" aria-label="نقص">−</button>
        <label class="muted">السعر <input class="input pct price" type="number" inputmode="decimal" step="0.01" min="0" value="${i.price}" ${IS_ADMIN ? '' : 'disabled'}></label>
        <label class="muted">خصم % <input class="input pct disc" type="number" inputmode="decimal" step="0.5" min="0" max="${i.maxDisc}" value="${i.discount_pct}"></label>
        <span class="line-total">${money(lineCalc(i).total)}</span>
      </div>`;
    el.querySelector('.del').addEventListener('click', () => { cart.splice(idx, 1); render(); });
    el.querySelectorAll('.step').forEach(b => b.addEventListener('click', () => {
      i.qty = Math.max(1, Math.min(i.stock, i.qty + Number(b.dataset.d))); render();
    }));
    const upd = (sel, key, min, max) => el.querySelector(sel).addEventListener('change', (e) => {
      let v = Number(e.target.value); if (isNaN(v)) v = min;
      i[key] = Math.max(min, Math.min(max, key === 'qty' ? Math.floor(v) : v)); render();
    });
    upd('.qty', 'qty', 1, i.stock); upd('.price', 'price', 0, 1e9); upd('.disc', 'discount_pct', 0, i.maxDisc);
    box.appendChild(el);
  });

  let sub = 0, disc = 0;
  cart.forEach(i => { const c = lineCalc(i); sub += c.gross; disc += c.disc; });
  const total = sub - disc;
  const c = currentCustomer();
  const prev = c ? Number(c.balance) : 0;
  document.getElementById('sCount').textContent = cart.length;
  document.getElementById('sSub').textContent = money(sub);
  document.getElementById('sDisc').textContent = '− ' + money(disc);
  document.getElementById('sPrev').textContent = money(prev);
  document.getElementById('sTotal').textContent = money(total);
  document.getElementById('sAfter').textContent = money(prev + total);
}

async function save(print) {
  const name = document.getElementById('customerInput').value.trim();
  if (!name) { showToast('اختار المخزن'); return; }
  if (!cart.length) { showToast('ضيف أصناف الأول'); return; }
  const btns = [document.getElementById('btnSave'), document.getElementById('btnSavePrint')];
  btns.forEach(b => b.disabled = true);
  // open the tab now (inside the click) so phones don't block it as a popup
  const win = print ? window.open('', '_blank') : null;
  try {
    let c = currentCustomer();
    if (!c) {
      const r = await apiPost('api/customers_api.php?action=add', { name });
      c = { id: r.id };
    }
    const seller = IS_ADMIN ? document.getElementById('sellerSelect').value : '';
    const r = await apiPost('api/sales_api.php?action=create', {
      customer_id: c.id,
      seller_id: seller,
      items: JSON.stringify(cart.map(i => ({ medicine_id: i.medicine_id, qty: i.qty, price: i.price, discount_pct: i.discount_pct }))),
    });
    showToast('اتحفظت فاتورة رقم ' + r.id);
    if (win) win.location = 'invoice.php?print=1&ids=' + r.id;
    cart.length = 0;
    document.getElementById('customerInput').value = '';
    loadCustomers();
  } catch (e) {
    if (win) win.close();
    showToast(e.message);
  } finally {
    btns.forEach(b => b.disabled = false);
  }
}
