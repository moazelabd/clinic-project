const money = (n) => Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const iso = (d) => new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10);

document.addEventListener('DOMContentLoaded', () => {
  if (!document.getElementById('rFrom')) return;
  setRange('month');
  rFrom.addEventListener('change', load); rTo.addEventListener('change', load);
  document.querySelectorAll('[data-range]').forEach(b => b.addEventListener('click', () => setRange(b.dataset.range)));
});

function setRange(r) {
  const now = new Date();
  if (r === 'today') { rFrom.value = rTo.value = iso(now); }
  if (r === 'month') { rFrom.value = iso(new Date(now.getFullYear(), now.getMonth(), 1)); rTo.value = iso(now); }
  if (r === 'last') { rFrom.value = iso(new Date(now.getFullYear(), now.getMonth() - 1, 1)); rTo.value = iso(new Date(now.getFullYear(), now.getMonth(), 0)); }
  load();
}

async function load() {
  const qs = 'from=' + rFrom.value + '&to=' + rTo.value;
  document.querySelectorAll('.csv').forEach(a => a.href = 'api/reports_api.php?format=csv&type=' + a.dataset.type + '&' + qs);
  try {
    const d = await apiGet('api/reports_api.php?' + qs);
    sNet.textContent = money(d.summary.net); sCount.textContent = d.summary.invoices;
    sDisc.textContent = money(d.summary.discounts); sRet.textContent = money(d.summary.returns); sPaid.textContent = money(d.summary.collected);
    list(tSellers, d.sellers, r => [r.name + ' · ' + r.invoices + ' فاتورة', money(r.net)]);
    list(tCustomers, d.customers, r => [r.name + ' · ' + r.invoices + ' فاتورة', money(r.net)]);
    list(tItems, d.items, r => [r.name + ' · ' + r.qty + ' وحدة', money(r.net)]);
  } catch (e) { showToast(e.message); }
}

function list(box, rows, fn) {
  box.innerHTML = rows.length ? '' : '<div class="muted" style="padding:8px 0">مفيش بيانات في الفترة دي</div>';
  rows.forEach(r => {
    const [a, b] = fn(r);
    const div = document.createElement('div');
    div.className = 'li';
    div.innerHTML = '<span>' + escapeHtml(a) + '</span><b>' + b + '</b>';
    box.appendChild(div);
  });
}
