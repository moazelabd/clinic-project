let currentDoctorId = null;
let currentDoctorData = null;

let allDoctors = [];

document.addEventListener('DOMContentLoaded', () => {
  if (!document.getElementById('doctorList')) return;
  loadDoctors();
  on('doctorSearch', 'input', renderDoctors);
  on('btnBack', 'click', () => document.getElementById('md').classList.remove('show-detail'));

  on('btnAddDoctor', 'click', () => {
    document.getElementById('newDoctorName').value = '';
    document.getElementById('newDoctorImage').value = '';
    openModal('modalAddDoctor');
  });

  on('confirmAddDoctor', 'click', async () => {
    const name = document.getElementById('newDoctorName').value.trim();
    if (!name) { showToast('اكتب اسم الدكتور'); return; }
    const fd = new FormData();
    fd.append('name', name);
    const img = document.getElementById('newDoctorImage').files[0];
    if (img) fd.append('image', img);
    try {
      await apiPost('api/doctors_api.php?action=add', fd);
      closeModal('modalAddDoctor');
      loadDoctors();
    } catch (e) { showToast(e.message); }
  });

  on('btnDeleteDoctor', 'click', async () => {
    if (!currentDoctorId) return;
    if (!confirm('متأكد إنك عايز تمسح الدكتور ده؟')) return;
    try {
      await apiPost('api/doctors_api.php?action=delete', { id: currentDoctorId });
      currentDoctorId = null;
      document.getElementById('doctorContent').style.display = 'none';
      document.getElementById('noDoctorSelected').style.display = 'block';
      loadDoctors();
    } catch (e) { showToast(e.message); }
  });

  on('doctorTitle', 'change', async (e) => {
    if (!currentDoctorId) return;
    try {
      await apiPost('api/doctors_api.php?action=update_title', { id: currentDoctorId, title: e.target.value });
      showToast('تم الحفظ');
    } catch (e2) { showToast(e2.message); }
  });

  on('btnToggleBlacklist', 'click', () => {
    if (!currentDoctorData) return;
    if (currentDoctorData.is_blacklisted == 1) {
      // remove from blacklist directly, no confirmation needed for removing
      removeFromBlacklist();
    } else {
      document.getElementById('blacklistReasonInput').value = '';
      openModal('modalBlacklist');
    }
  });

  on('confirmBlacklist', 'click', async () => {
    const reason = document.getElementById('blacklistReasonInput').value.trim();
    try {
      await apiPost('api/doctors_api.php?action=toggle_blacklist', {
        id: currentDoctorId, blacklisted: 1, reason
      });
      closeModal('modalBlacklist');
      loadDoctorDetail(currentDoctorId);
      loadDoctors();
    } catch (e) { showToast(e.message); }
  });

  on('blacklistReason', 'change', async (e) => {
    if (!currentDoctorId || currentDoctorData.is_blacklisted != 1) return;
    try {
      await apiPost('api/doctors_api.php?action=toggle_blacklist', {
        id: currentDoctorId, blacklisted: 1, reason: e.target.value
      });
      showToast('تم الحفظ');
    } catch (e2) { showToast(e2.message); }
  });

  on('btnAddVisit', 'click', () => {
    document.getElementById('visitDate').value = '';
    openModal('modalAddVisit');
  });

  on('confirmAddVisit', 'click', async () => {
    const date = document.getElementById('visitDate').value;
    if (!date) { showToast('اختار التاريخ'); return; }
    try {
      await apiPost('api/visits_api.php?action=add', { doctor_id: currentDoctorId, visit_date: date });
      closeModal('modalAddVisit');
      loadDoctorDetail(currentDoctorId);
    } catch (e) { showToast(e.message); }
  });

  on('confirmVisitNote', 'click', async () => {
    const id = document.getElementById('visitNoteId').value;
    const note = document.getElementById('visitNoteText').value;
    try {
      await apiPost('api/visits_api.php?action=update_note', { id, note });
      closeModal('modalVisitNote');
      loadDoctorDetail(currentDoctorId);
    } catch (e) { showToast(e.message); }
  });

  on('btnSaveNote', 'click', async () => {
    if (!currentDoctorId) return;
    const note = document.getElementById('generalNote').value;
    try {
      await apiPost('api/doctors_api.php?action=update_note', { id: currentDoctorId, note });
      showToast('تم الحفظ');
    } catch (e) { showToast(e.message); }
  });
});

async function removeFromBlacklist() {
  try {
    await apiPost('api/doctors_api.php?action=toggle_blacklist', { id: currentDoctorId, blacklisted: 0 });
    loadDoctorDetail(currentDoctorId);
    loadDoctors();
  } catch (e) { showToast(e.message); }
}

async function loadDoctors() {
  try {
    const data = await apiGet('api/doctors_api.php?action=list');
    allDoctors = data.doctors;
    renderDoctors();
  } catch (e) { showToast(e.message); }
}

function renderDoctors() {
    const q = (document.getElementById('doctorSearch')?.value || '').trim();
    const list = document.getElementById('doctorList');
    list.innerHTML = '';
    const rows = allDoctors.filter(d => !q || arNorm(d.name).includes(arNorm(q)));
    if (!rows.length) list.innerHTML = '<div class="muted" style="padding:10px">مفيش دكاترة</div>';
    rows.forEach(d => {
      const div = document.createElement('div');
      div.className = 'sidebar-item' + (d.is_blacklisted == 1 ? ' blacklisted' : '') + (d.id === currentDoctorId ? ' active' : '');
      div.innerHTML = `<span>${escapeHtml(d.name)}</span><span class="status-dot"></span>`;
      div.addEventListener('click', () => { currentDoctorId = d.id; loadDoctorDetail(d.id); loadDoctors(); });
      list.appendChild(div);
    });
}

async function loadDoctorDetail(id) {
  try {
    const data = await apiGet('api/doctors_api.php?action=get&id=' + encodeURIComponent(id));
    currentDoctorData = data.doctor;
    currentDoctorId = data.doctor.id;

    document.getElementById('noDoctorSelected').style.display = 'none';
    document.getElementById('doctorContent').style.display = 'flex';
    document.getElementById('md').classList.add('show-detail');

    document.getElementById('doctorNameDisplay').textContent = data.doctor.name;
    document.getElementById('doctorTitle').value = data.doctor.title || '';

    const avatarWrap = document.getElementById('doctorAvatarWrap');
    avatarWrap.innerHTML = data.doctor.image_path
      ? `<img class="doctor-avatar" src="${escapeHtml(data.doctor.image_path)}" alt="">`
      : `<div class="doctor-avatar-placeholder">د</div>`;

    const isBl = data.doctor.is_blacklisted == 1;
    document.getElementById('blacklistBadge').className = 'status-badge' + (isBl ? ' on' : '');
    const toggleBtn = document.getElementById('btnToggleBlacklist');
    if (toggleBtn) toggleBtn.textContent = isBl ? 'إزالة من القائمة السوداء' : 'إضافة للقائمة السوداء';
    const reasonBox = document.getElementById('blacklistReason');
    reasonBox.style.display = isBl ? 'block' : 'none';
    reasonBox.value = data.doctor.blacklist_reason || '';

    document.getElementById('generalNote').value = data.doctor.general_note || '';

    const visitsList = document.getElementById('visitsList');
    visitsList.innerHTML = '';
    if (data.doctor.visits.length === 0) {
      visitsList.innerHTML = '<div class="muted">مفيش زيارات لسه</div>';
    }
    data.doctor.visits.forEach(v => {
      const row = document.createElement('div');
      row.className = 'visit-row';
      const noteBtn = IS_ADMIN
        ? `<button class="btn btn-sm" data-id="${v.id}">ملاحظة</button>`
        : '';
      row.innerHTML = `
        <div class="visit-date">${escapeHtml(v.visit_date)}</div>
        <div class="visit-note">${v.note ? escapeHtml(v.note) : 'مفيش ملاحظة'}</div>
        ${noteBtn}
      `;
      if (IS_ADMIN) {
        row.querySelector('button').addEventListener('click', () => {
          document.getElementById('visitNoteId').value = v.id;
          document.getElementById('visitNoteText').value = v.note || '';
          openModal('modalVisitNote');
        });
      }
      visitsList.appendChild(row);
    });
  } catch (e) { showToast(e.message); }
}
