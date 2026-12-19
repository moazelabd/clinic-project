let customers = [];
let currentId = null;
const money = (n) => Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

document.addEventListener('DOMContentLoaded', () => {
  if (!document.getElementById('cList')) return;
  loadList();
  on('cSearch', 'input', renderList);
  on('btnBack', 'click', () => md.classList.remove('show-detail'));
  on('btnPay', 'click', pay);
});

async function loadList() {
  try {
    const d = await apiGet('api/customers_api.php?action=list');
    customers = d.customers;
    cTotal.textContent = money(customers.reduce((a, c) => a + Number(c.balance), 0));
    cCount.textContent = customers.length;
    renderList();
  } catch (e) { showToast(e.message); }
}

function renderList() {
  const q = arNorm(cSearch.value.trim());
  cList.innerHTML = '';
  const rows = customers.filter(c => !q || arNorm(c.name).includes(q)).sort((a, b) => b.balance - a.balance);
  if (!rows.length) cList.innerHTML = '<div class="muted" style="padding:10px">مفيش عملاء</div>';
  rows.forEach(c => {
    const div = document.createElement('div');
    div.className = 'sidebar-item' + (c.id === currentId ? ' active' : '');
    div.innerHTML = `<span>${escapeHtml(c.name)}</span><b style="color:${Number(c.balance) > 0 ? 'var(--warn)' : 'var(--dim)'}">${money(c.balance)}</b>`;
    div.addEventListener('click', () => openCustomer(c.id));
    cList.appendChild(div);
  });
}

async function openCustomer(id) {
  currentId = id;
  renderList();
  try {
    const d = await apiGet('api/customers_api.php?action=statement&id=' + id);
    cNone.style.display = 'none';
    cDetail.style.display = 'flex';
    md.classList.add('show-detail');
    cName.textContent = d.customer.name;
    cPhone.textContent = d.customer.phone || '';
    cBalance.textContent = money(d.customer.balance);
    btnStatement.href = 'statement.php?id=' + id;
    cEntries.innerHTML = d.entries.length ? '' : '<div class="muted">لسه مفيش حركات</div>';
    d.entries.forEach(en => {
      const row = document.createElement('div');
      row.className = 'li';
      const date = escapeHtml(en.created_at.slice(0, 16));
      if (en.kind === 'sale') {
        row.innerHTML = `<span><a href="invoice.php?ids=${en.id}" target="_blank">فاتورة #${en.id}</a> · <span class="muted">${date}</span></span>`
          + `<span><b>+ ${money(en.amount)}</b> <span class="muted">= ${money(en.balance)}</span></span>`;
      } else if (en.kind === 'return') {
        row.innerHTML = `<span>مرتجع من <a href="invoice.php?ids=${en.ref}" target="_blank">#${en.ref}</a> · <span class="muted">${date}${en.note ? ' · ' + escapeHtml(en.note) : ''}</span></span>`
          + `<span><b style="color:var(--brand)">− ${money(en.amount)}</b> <span class="muted">= ${money(en.balance)}</span></span>`;
      } else {
        row.innerHTML = `<span>دفعة · <span class="muted">${date}${en.note ? ' · ' + escapeHtml(en.note) : ''}</span></span>`
          + `<span><b style="color:var(--brand)">− ${money(en.amount)}</b> <span class="muted">= ${money(en.balance)}</span>${IS_ADMIN ? ' <button class="btn btn-sm btn-danger">حذف</button>' : ''}</span>`;
        const b = row.querySelector('button');
        if (b) b.addEventListener('click', () => deletePayment(en.id));
      }
      cEntries.appendChild(row);
    });
  } catch (e) { showToast(e.message); }
}

async function pay() {
  const amount = payAmount.value.trim();
  if (!amount || Number(amount) <= 0) { showToast('اكتب المبلغ'); return; }
  btnPay.disabled = true;
  try {
    await apiPost('api/customers_api.php?action=pay', { customer_id: currentId, amount, note: payNote.value.trim() });
    payAmount.value = ''; payNote.value = '';
    showToast('اتسجلت الدفعة');
    await loadList();
    openCustomer(currentId);
  } catch (e) { showToast(e.message); } finally { btnPay.disabled = false; }
}

async function deletePayment(id) {
  if (!confirm('تمسح الدفعة دي؟ المبلغ هيرجع على مديونية العميل.')) return;
  try {
    await apiPost('api/customers_api.php?action=delete_payment', { id });
    await loadList();
    openCustomer(currentId);
  } catch (e) { showToast(e.message); }
}
