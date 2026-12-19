document.addEventListener('DOMContentLoaded', async () => {
  try {
    const d = await apiGet('api/profile_api.php?action=get');
    pUsername.value = d.profile.username;
    pName.value = d.profile.full_name || '';
    pPhone.value = d.profile.phone || '';
  } catch (e) { showToast(e.message); }

  btnSaveProfile.addEventListener('click', async () => {
    try {
      await apiPost('api/profile_api.php?action=update', { full_name: pName.value.trim(), phone: pPhone.value.trim() });
      showToast('اتحفظ');
    } catch (e) { showToast(e.message); }
  });

  btnPassword.addEventListener('click', async () => {
    if (pNew.value !== pNew2.value) { showToast('كلمتين السر الجداد مش زي بعض'); return; }
    try {
      await apiPost('api/profile_api.php?action=password', { current: pCurrent.value, new: pNew.value });
      pCurrent.value = pNew.value = pNew2.value = '';
      showToast('اتغيرت كلمة السر');
    } catch (e) { showToast(e.message); }
  });
});
