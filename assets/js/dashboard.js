const money = (n) => Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
document.addEventListener('DOMContentLoaded', async () => {
  if (!document.getElementById('dToday')) return;
  try {
    const d = await apiGet('api/dashboard_api.php');
    dToday.textContent = money(d.today);
    dTodayCount.textContent = d.today_count + ' فاتورة';
    dMonth.textContent = money(d.month);
    dStock.textContent = money(d.stock_value);
    dDebt.textContent = money(d.debt);
    fill('dLow', d.low, r => [r.name + ' · ' + r.storage, '<span class="low">' + r.stock + ' وحدة</span>'], 'كل الأصناف ستوكها كويس');
    fill('dExpired', d.expired, r => [r.name, '<span style="color:var(--danger)">انتهت ' + escapeHtml(r.expiry_date) + '</span>'], 'مفيش أصناف منتهية');
    fill('dExp', d.expiring, r => [r.name, '<span class="low">' + escapeHtml(r.expiry_date) + '</span>'], 'مفيش أصناف قربت تخلص');
    fill('dDebts', d.debts, r => [r.name, '<a href="customers.php"><b>' + money(r.balance) + '</b></a>'], 'مفيش مديونيات');
    fill('dLast', d.last, r => ['#' + r.id + ' · ' + r.customer, '<a href="invoice.php?ids=' + r.id + '" target="_blank">' + money(r.total) + '</a>'], 'لسه مفيش فواتير');
  } catch (e) { showToast(e.message); }
});
function fill(id, rows, fn, emptyText) {
  const box = document.getElementById(id);
  box.innerHTML = rows.length ? '' : '<div class="muted" style="padding:8px 0">' + emptyText + '</div>';
  rows.forEach(r => {
    const [left, right] = fn(r);
    const div = document.createElement('div');
    div.className = 'li';
    div.innerHTML = '<span>' + escapeHtml(left) + '</span><span>' + right + '</span>';
    box.appendChild(div);
  });
}
