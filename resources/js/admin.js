// FobsDev admin: shell (drawer, logout), toasts, and the few interactive forms.
// Pages opt in through data attributes, so no Blade is printed inside scripts.
// data-bs-dismiss="alert" buttons work once the plugin is loaded
import 'bootstrap/js/dist/alert';
// data-bs-toggle="modal" buttons open the forms that live in a window (x-admin.modal)
import Modal from 'bootstrap/js/dist/modal';
import { charts } from './charts';

const $ = (sel, root = document) => root.querySelector(sel);
const $$ = (sel, root = document) => [...root.querySelectorAll(sel)];
const csrf = () => $('meta[name="csrf-token"]')?.content ?? '';
// fetch helper for the JSON endpoints, which all answer { success, message }
const send = (url, method, body) => fetch(url, {
  method,
  headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
  body: body ? JSON.stringify(body) : undefined,
}).then((r) => r.json());

export function toast(message, type = 'success', ms = 3500) {
  let stack = $('.toast-stack');
  if (!stack) {
    stack = Object.assign(document.createElement('div'), { className: 'toast-stack' });
    stack.setAttribute('role', 'status');
    document.body.append(stack);
  }
  const el = Object.assign(document.createElement('div'), { className: `toast-msg${type === 'error' ? ' is-error' : ''}`, textContent: message });
  el.addEventListener('click', () => el.remove());
  stack.append(el);
  setTimeout(() => el.remove(), ms);
}
window.adminToast = toast;

/* ---------- Shell ---------- */
function shell() {
  const root = document.documentElement;
  const burger = $('[data-drawer-toggle]');
  const setOpen = (open) => {
    root.classList.toggle('admin-open', open);
    burger?.setAttribute('aria-expanded', String(open));
  };
  burger?.addEventListener('click', () => setOpen(!root.classList.contains('admin-open')));
  $('.admin-scrim')?.addEventListener('click', () => setOpen(false));
  $$('.admin-nav a').forEach((a) => a.addEventListener('click', () => setOpen(false)));
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') setOpen(false); });
  matchMedia('(min-width: 992px)').addEventListener('change', () => setOpen(false));

  // Logging out also forgets "keep me logged in" on this device
  $$('[data-logout]').forEach((form) => form.addEventListener('submit', () => {
    try { localStorage.removeItem('fobsdev_remember_login'); } catch {}
  }));

  // Delete buttons and other risky submits ask first
  document.addEventListener('submit', (e) => {
    const msg = e.target.dataset?.confirm;
    if (msg && !confirm(msg)) e.preventDefault();
  });

}

/* ---------- Login: remember the choice on this device ---------- */
function login() {
  const form = $('[data-login]');
  if (!form) return;
  const box = $('#remember', form);
  try { if (localStorage.getItem('fobsdev_remember_login') === 'true') box.checked = true; } catch {}
  form.addEventListener('submit', () => {
    try {
      if (box.checked) localStorage.setItem('fobsdev_remember_login', 'true');
      else localStorage.removeItem('fobsdev_remember_login');
    } catch {}
  });
}

/* ---------- Copy a field (the AI access address) ---------- */
function copyButtons() {
  $$('[data-copy]').forEach((btn) => btn.addEventListener('click', () => {
    const field = $(btn.dataset.copy);
    field.select();
    navigator.clipboard?.writeText(field.value)
      .then(() => toast('Adresse copiée.', 'success'))
      .catch(() => toast('Copie impossible : sélectionnez l’adresse et copiez-la.', 'error'));
  }));
}

/* ---------- Filters: apply a select or date as soon as it changes ---------- */
function autosubmit() {
  $$('form[data-autosubmit]').forEach((form) => {
    form.addEventListener('change', (e) => {
      if (e.target.matches('select, input[type=date], input[type=checkbox]')) form.requestSubmit();
    });
  });
}

/* ---------- Lists with checkboxes: "Tout cocher" and the count under the list ---------- */
function checkLists() {
  $$('[data-check-all]').forEach((all) => {
    const boxes = () => $$(`input[type=checkbox][name="${all.dataset.checkAll}"]`); // rows can leave the list (whatsappLive)
    const counts = $$(`[data-check-count="${all.dataset.checkAll}"]`);
    const sync = () => {
      const n = boxes().filter((b) => b.checked).length;
      all.checked = n > 0 && n === boxes().length;
      all.indeterminate = n > 0 && n < boxes().length;
      counts.forEach((c) => { c.textContent = n === 0 ? c.dataset.none : (n === 1 ? c.dataset.one : c.dataset.many.replace('{n}', n)); });
    };
    all.addEventListener('change', () => { boxes().forEach((b) => { b.checked = all.checked; }); sync(); });
    document.addEventListener('change', (e) => { if (e.target.name === all.dataset.checkAll) sync(); });
    sync();
  });
}

/* ---------- Linking WhatsApp: reload once the phone is linked; a QR code is renewed every 30 s ---------- */
function whatsappWait() {
  const el = $('[data-wa-wait]');
  if (!el) return;
  const started = Date.now();
  const tick = async () => {
    try {
      const { state } = await (await fetch(el.dataset.waWait, { headers: { Accept: 'application/json' } })).json();
      if (state === 'open') { window.location.href = window.location.pathname; return; }
    } catch { /* try again on the next tick */ }
    if (el.dataset.refresh && Date.now() - started > el.dataset.refresh * 1000) { window.location.reload(); return; }
    setTimeout(tick, 4000);
  };
  setTimeout(tick, 4000);
}

/*
 * WhatsApp sends as they happen: each message that leaves, fails or gets a reply shows as a notice
 * (failures stay until clicked), the queue count follows, and on the WhatsApp page the lists update.
 */
/** A conversation opens on its latest message: its own scroll on a wide screen; on a phone, once, the page's down to the reply box. */
function chatToEnd(page = false) {
  $$('[data-chat]').forEach((c) => {
    if (c.scrollHeight > c.clientHeight) c.scrollTop = c.scrollHeight;
    else if (page && new URLSearchParams(window.location.search).has('lead')) c.closest('.card')?.scrollIntoView({ block: 'end' });
  });
}

function whatsappLive() {
  const el = $('[data-wa-live]');
  if (!el) return;
  let last = Number(el.dataset.last) || 0;
  const always = 'always' in el.dataset;
  const say = {
    sent: (e) => [`Envoyé à ${e.lead}.`, 'success', 5000],
    failed: (e) => [`Non envoyé à ${e.lead} : ${e.text}`, 'error', 30000],
    received: (e) => [`Réponse de ${e.lead} : ${e.text.length > 140 ? `${e.text.slice(0, 140)}…` : e.text}`, 'success', 10000],
  };
  const refresh = async (ids) => {
    const url = new URL(window.location.href);
    url.searchParams.delete('lier'); url.searchParams.delete('numero'); // never start linking again from here
    const doc = new DOMParser().parseFromString(await (await fetch(url)).text(), 'text/html');
    ids.forEach((id) => { const fresh = doc.getElementById(id); if (fresh) document.getElementById(id)?.replaceWith(fresh); });
    chatToEnd();
  };
  const tick = async () => {
    if (document.hidden) { setTimeout(tick, 5000); return; }
    let data;
    try {
      data = await (await fetch(`${el.dataset.waLive}?apres=${last}`, { headers: { Accept: 'application/json' } })).json();
    } catch { setTimeout(tick, 10000); return; }
    data.events.forEach((e) => toast(...say[e.kind](e)));
    last = data.last;
    $$('[data-wa-pending]').forEach((p) => {
      if (!data.pending.count) { p.textContent = 'Aucun envoi en attente.'; return; }
      const n = Object.assign(document.createElement('b'), { textContent: data.pending.count });
      p.replaceChildren(n, data.pending.count > 1 ? ` messages attendent leur tour ; le dernier part vers ${data.pending.until}.` : ` message attend son tour ; il part vers ${data.pending.until}.`);
    });
    if (always) {
      data.events.filter((e) => e.kind === 'sent').forEach((e) => {
        const box = $(`input[name="lead_ids[]"][value="${e.lead_id}"]`);
        if (!box) return;
        box.checked = false;
        box.closest('tr').remove();
        box.dispatchEvent(new Event('change', { bubbles: true }));
        const count = $('[data-to-contact-count]');
        if (count) count.textContent = $$('input[name="lead_ids[]"]').length;
      });
      if (data.state !== el.dataset.state && !$('[data-wa-wait]')) { window.location.reload(); return; }
      if (data.events.length) refresh(['echanges', 'conversations-list', 'conversation-thread']).catch(() => {});
    } else if (!data.pending.count && !data.events.length) {
      return; // elsewhere, stop once everything has left
    }
    setTimeout(tick, 5000);
  };
  setTimeout(tick, 5000);
}

/* ---------- Portfolio form: features, technologies, slug ---------- */
function portfolioForm() {
  const form = $('[data-portfolio-form]');
  if (!form) return;
  const features = $('#features-container', form);
  const techs = $('#technologies-container', form);

  const input = (placeholder, value, key) => {
    const el = Object.assign(document.createElement('input'), { type: 'text', className: 'form-control', placeholder, value: value ?? '' });
    el.dataset.key = key;
    el.setAttribute('aria-label', placeholder);
    return el;
  };
  const removeBtn = (label) => {
    const b = Object.assign(document.createElement('button'), { type: 'button', className: 'btn btn-outline-danger', innerHTML: '<i class="bi bi-trash" aria-hidden="true"></i>' });
    b.setAttribute('aria-label', label);
    b.addEventListener('click', () => b.parentElement.remove());
    return b;
  };
  const addFeature = (f = {}) => {
    const row = Object.assign(document.createElement('div'), { className: 'builder-row' });
    row.append(input('Icône (ex. bi-check-circle-fill)', f.icon, 'icon'), input('Titre', f.title, 'title'), input('Description', f.description, 'description'), removeBtn('Retirer cette fonctionnalité'));
    features.append(row);
    return row;
  };
  const addTech = (name = '') => {
    const row = Object.assign(document.createElement('div'), { className: 'builder-row builder-row--tech' });
    row.append(input('Technologie (ex. Laravel, React)', name, 'name'), removeBtn('Retirer cette technologie'));
    techs.append(row);
    return row;
  };

  // after a failed save these hold what was typed, otherwise what is stored
  (JSON.parse(form.dataset.features || 'null') || []).forEach(addFeature);
  (JSON.parse(form.dataset.technologies || 'null') || []).forEach(addTech);
  $('[data-add-feature]', form).addEventListener('click', () => $('input', addFeature()).focus());
  $('[data-add-tech]', form).addEventListener('click', () => $('input', addTech()).focus());

  form.addEventListener('submit', () => {
    const val = (row, key) => $(`[data-key="${key}"]`, row).value.trim();
    $('#features-json', form).value = JSON.stringify($$('.builder-row', features)
      .map((r) => ({ icon: val(r, 'icon'), title: val(r, 'title'), description: val(r, 'description') }))
      .filter((f) => f.title));
    $('#technologies-json', form).value = JSON.stringify($$('.builder-row', techs).map((r) => val(r, 'name')).filter(Boolean));
  });

  const title = $('#title', form), slug = $('#slug', form);
  title.addEventListener('blur', () => {
    if (!slug.value) slug.value = title.value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/(^-|-$)/g, '');
  });
}

/* ---------- Portfolio gallery: drag to reorder, delete ---------- */
function gallery() {
  const box = $('[data-gallery]');
  if (!box) return;
  const items = () => $$('.gallery-item', box);
  const renumber = () => items().forEach((el, i) => { $('.order', el).textContent = `#${i + 1}`; });
  let dragged = null;

  box.addEventListener('dragstart', (e) => {
    dragged = e.target.closest('.gallery-item');
    if (!dragged) return;
    dragged.classList.add('dragging');
    e.dataTransfer.effectAllowed = 'move';
  });
  box.addEventListener('dragover', (e) => {
    const over = e.target.closest('.gallery-item');
    if (!over || !dragged) return;
    e.preventDefault();
    items().forEach((el) => el.classList.toggle('drag-over', el === over && el !== dragged));
  });
  box.addEventListener('drop', (e) => {
    const target = e.target.closest('.gallery-item');
    if (!target || !dragged || target === dragged) return;
    e.preventDefault();
    const list = items();
    target[list.indexOf(dragged) < list.indexOf(target) ? 'after' : 'before'](dragged);
  });
  box.addEventListener('dragend', () => {
    if (!dragged) return;
    dragged.classList.remove('dragging');
    items().forEach((el) => el.classList.remove('drag-over'));
    dragged = null;
    // The server expects each image's stored position, in the new order
    const order = items().map((el) => Number(el.dataset.index));
    if (order.every((v, i) => v === i)) return;
    send(box.dataset.reorderUrl, 'POST', { order })
      .then((data) => {
        if (!data.success) throw new Error();
        items().forEach((el, i) => { el.dataset.index = i; });
        renumber();
        toast('Ordre de la galerie enregistré');
      })
      .catch(() => toast('L’ordre n’a pas été enregistré. Rechargez la page.', 'error'));
  });

  box.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-delete-image]');
    if (!btn || !confirm('Supprimer cette image de la galerie ?')) return;
    const item = btn.closest('.gallery-item');
    btn.disabled = true;
    send(box.dataset.deleteUrl.replace('__INDEX__', item.dataset.index), 'DELETE')
      .then((data) => {
        if (!data.success) throw new Error();
        item.remove();
        // later images move up one place on the server too
        items().forEach((el, i) => { el.dataset.index = i; });
        renumber();
        toast('Image supprimée');
      })
      .catch(() => { toast('L’image n’a pas été supprimée.', 'error'); btn.disabled = false; });
  });
}

// A form sent back with errors opens its window again, and so does a link to it (…/leads/3#noter-echange)
const linked = location.hash.length > 1 ? document.getElementById(decodeURIComponent(location.hash.slice(1))) : null;
document.querySelectorAll('.modal[data-open]').forEach((m) => Modal.getOrCreateInstance(m).show());
if (linked?.classList.contains('modal')) Modal.getOrCreateInstance(linked).show();

shell();
login();
charts();
checkLists();
whatsappWait();
whatsappLive();
chatToEnd(true);
autosubmit();
copyButtons();
portfolioForm();
gallery();
