// Shared helpers used by storages.js and doctors.js

const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]').content;
const IS_ADMIN = document.querySelector('meta[name="is-admin"]')?.content === '1';

async function apiPost(url, formDataOrObject) {
  let body;
  if (formDataOrObject instanceof FormData) {
    formDataOrObject.append('csrf_token', CSRF_TOKEN);
    body = formDataOrObject;
  } else {
    const obj = Object.assign({}, formDataOrObject, { csrf_token: CSRF_TOKEN });
    body = new URLSearchParams(obj);
  }
  const res = await fetch(url, { method: 'POST', body, credentials: 'same-origin' });
  let data;
  try {
    data = await res.json();
  } catch (e) {
    throw new Error('استجابة غير متوقعة من السيرفر');
  }
  if (!data.ok) {
    throw new Error(data.error || 'حصل خطأ');
  }
  return data;
}

async function apiGet(url) {
  const res = await fetch(url, { credentials: 'same-origin' });
  const data = await res.json();
  if (!data.ok) {
    throw new Error(data.error || 'حصل خطأ');
  }
  return data;
}

function showToast(msg) {
  let t = document.querySelector('.toast');
  if (!t) {
    t = document.createElement('div');
    t.className = 'toast';
    document.body.appendChild(t);
  }
  t.textContent = msg;
  t.style.display = 'block';
  clearTimeout(t._timer);
  t._timer = setTimeout(() => { t.style.display = 'none'; }, 2500);
}

function escapeHtml(str) {
  const div = document.createElement('div');
  div.textContent = str ?? '';
  return div.innerHTML;
}

/** Attach a listener only if the element exists (buttons hidden for non-admins aren't in the DOM). */
function on(id, event, fn) {
  const el = document.getElementById(id);
  if (el) el.addEventListener(event, fn);
}

function openModal(id) {
  document.getElementById(id).classList.add('open');
}
function closeModal(id) {
  document.getElementById(id).classList.remove('open');
}

// Any "cancel"/close button uses class="js-modal-cancel" data-modal="modalId"
// instead of inline onclick="", because the site's CSP blocks inline JS.
document.addEventListener('click', (e) => {
  const btn = e.target.closest('.js-modal-cancel');
  if (btn) {
    closeModal(btn.dataset.modal);
  }
});

// ---------- Arabic helpers ----------
// Same spelling normalization as the server: أ/إ/آ→ا، ة→ه، ى→ي، Arabic-Indic digits→0-9
function arNorm(s) {
  return String(s ?? '')
    .replace(/[\u064B-\u0652\u0640]/g, '')
    .replace(/[أإآٱ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي').replace(/ؤ/g, 'و').replace(/ئ/g, 'ي')
    .replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/[۰-۹]/g, d => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d));
}

// Phones with an Arabic keyboard type ٠١٢٣ — convert them to 0123 in number, tel and decimal fields.
document.addEventListener('input', (e) => {
  const el = e.target;
  if (!(el instanceof HTMLInputElement)) return;
  const numeric = el.type === 'number' || el.type === 'tel' || el.inputMode === 'decimal' || el.inputMode === 'numeric' || el.inputMode === 'tel';
  if (!numeric || !/[٠-٩۰-۹٫،]/.test(el.value)) return;
  el.value = el.value.replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/[۰-۹]/g, d => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d)).replace(/[٫،]/g, '.');
}, true);

// Sidebar sections: click a heading to open/close its pages.
document.querySelectorAll('.side-sec').forEach(function (h) {
  function toggle() {
    var g = h.parentElement, open = !g.classList.contains('open');
    g.classList.toggle('open', open);
    h.setAttribute('aria-expanded', open ? 'true' : 'false');
  }
  h.addEventListener('click', toggle);
  h.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); toggle(); } });
});
