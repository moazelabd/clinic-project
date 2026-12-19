let groups = [];
let me = 0;
const groupOptions = (sel) => '<option value="">بدون جروب</option>' + groups.map(g => `<option value="${g.id}" ${String(g.id) === String(sel) ? 'selected' : ''}>${escapeHtml(g.name)}</option>`).join('');

document.addEventListener('DOMContentLoaded', () => {
  load();
  btnCreate.addEventListener('click', async () => {
    try {
      await apiPost('api/users_api.php?action=create', { username: nUser.value.trim(), full_name: nName.value.trim(), password: nPass.value, role: nRole.value, group_id: nGroup.value });
      nUser.value = nName.value = nPass.value = '';
      showToast('اتضاف المستخدم');
      load();
    } catch (e) { showToast(e.message); }
  });
});

async function load() {
  try {
    const d = await apiGet('api/users_api.php?action=list');
    groups = d.groups; me = d.me;
    nGroup.innerHTML = groupOptions('');
    usersList.innerHTML = '';
    d.users.forEach(u => {
      const row = document.createElement('div');
      row.className = 'visit-row';
      if (!Number(u.is_active)) row.style.opacity = '.55';
      row.innerHTML = `
        <div class="visit-date">${escapeHtml(u.full_name || u.username)}<div class="muted" dir="ltr" style="text-align:right">@${escapeHtml(u.username)}</div></div>
        <div class="row" style="gap:6px;flex:1 1 320px">
          <select class="input role" style="flex:1 1 120px"><option value="user" ${u.role === 'user' ? 'selected' : ''}>بائع</option><option value="admin" ${u.role === 'admin' ? 'selected' : ''}>أدمن</option></select>
          <select class="input grp" style="flex:1 1 140px">${groupOptions(u.group_id)}</select>
        </div>
        <div class="row" style="gap:6px">
          <button class="btn btn-sm save">حفظ</button>
          <button class="btn btn-sm pw">كلمة سر جديدة</button>
          ${u.id === me ? '' : `<button class="btn btn-sm ${Number(u.is_active) ? 'btn-danger' : ''} act">${Number(u.is_active) ? 'إيقاف' : 'تفعيل'}</button>`}
        </div>`;
      row.querySelector('.save').addEventListener('click', async () => {
        try { await apiPost('api/users_api.php?action=update', { id: u.id, role: row.querySelector('.role').value, group_id: row.querySelector('.grp').value, full_name: u.full_name || '' }); showToast('اتحفظ'); load(); }
        catch (e) { showToast(e.message); }
      });
      row.querySelector('.pw').addEventListener('click', async () => {
        const p = prompt('كلمة السر الجديدة لـ ' + u.username + ' (8 حروف على الأقل):');
        if (!p) return;
        try { await apiPost('api/users_api.php?action=reset_password', { id: u.id, password: p }); showToast('اتغيرت كلمة السر'); }
        catch (e) { showToast(e.message); }
      });
      row.querySelector('.act')?.addEventListener('click', async () => {
        const on = !Number(u.is_active);
        if (!on && !confirm('توقف حساب ' + u.username + '؟ مش هيقدر يدخل لحد ما تفعّله تاني.')) return;
        try { await apiPost('api/users_api.php?action=set_active', { id: u.id, active: on ? 1 : '' }); load(); }
        catch (e) { showToast(e.message); }
      });
      usersList.appendChild(row);
    });
  } catch (e) { showToast(e.message); }
}
