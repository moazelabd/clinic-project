const LABELS = {
  sale_create: 'فاتورة بيع', sale_cancel: 'إلغاء فاتورة', sale_return: 'مرتجع',
  payment_add: 'تحصيل دفعة', payment_delete: 'حذف دفعة',
  medicine_add: 'إضافة صنف', medicine_update: 'تعديل صنف', medicine_delete: 'حذف صنف', batches_update: 'تعديل كميات/تشغيلات',
  purchase_create: 'فاتورة مشتريات', transfer_create: 'تحويل بين مخازن',
  user_create: 'مستخدم جديد', user_update: 'تعديل مستخدم', user_password_reset: 'تغيير كلمة سر مستخدم',
  user_activate: 'تفعيل مستخدم', user_deactivate: 'إيقاف مستخدم', backup_download: 'تنزيل نسخة احتياطية',
  assignment_create: 'تخصيص للفريق', team_sale: 'بيع من تخصيص',
};
let entries = [];
const iso = (d) => new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10);

document.addEventListener('DOMContentLoaded', () => {
  aFrom.value = iso(new Date(Date.now() - 7 * 864e5));
  aTo.value = iso(new Date());
  aFrom.addEventListener('change', load); aTo.addEventListener('change', load);
  aQ.addEventListener('input', render);
  load();
});

async function load() {
  try {
    const d = await apiGet('api/audit_api.php?from=' + aFrom.value + '&to=' + aTo.value);
    entries = d.entries; render();
  } catch (e) { showToast(e.message); }
}

function render() {
  const q = arNorm(aQ.value.trim());
  const rows = entries.filter(e => !q || arNorm([e.username, e.details, LABELS[e.action], e.entity_id].join(' ')).includes(q));
  aList.innerHTML = rows.length ? '' : '<div class="muted">مفيش عمليات</div>';
  rows.forEach(e => {
    const div = document.createElement('div');
    div.className = 'li';
    div.style.flexWrap = 'wrap';
    div.innerHTML = `<span><b>${escapeHtml(LABELS[e.action] || e.action)}</b>${e.entity_id ? ' #' + e.entity_id : ''} · ${escapeHtml(e.username || '-')}<div class="muted">${escapeHtml(e.details || '')}</div></span><span class="muted">${escapeHtml(e.created_at)}</span>`;
    aList.appendChild(div);
  });
}
