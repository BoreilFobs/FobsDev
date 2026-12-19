// fobs.dev, on the Reeves template: its full-screen deck (wheel, keys, swipe, side dots), cursor, orbs and
// modal, rewritten without jQuery, plus the interactive layer (boot, typed stack, tilt, magnetic buttons,
// grid spotlight, counters, sounds). Phones and reduced motion get a normal scrolling page.
import gsap from 'gsap';
import { initSound, play } from './sound.js';

const root = document.documentElement;
const $ = (s, c = document) => c.querySelector(s);
const $$ = (s, c = document) => [...c.querySelectorAll(s)];
const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
const fine = root.classList.contains('fine');
const slides = $$('[data-slide]');
const total = slides.length;
const isDeck = () => root.classList.contains('deck');
let current = 0;
let animating = false;
let modalOpen = false;

initSound();
typer();
modal();
contact();
links();
deckInput();
if (fine && !reduce) { cursor(); spotlight(); orbs(); magnetic(); tilt(); }
if (!reduce) scrollReveals();

// Moving between the deck and the scrolling page when the window crosses the breakpoint.
matchMedia('(min-width: 992px) and (min-height: 620px)').addEventListener('change', (e) => {
  if (reduce) return;
  root.classList.toggle('deck', e.matches);
  slides.forEach((s, i) => { s.classList.toggle('active', i === current); gsap.set($('.section-content', s), { clearProps: 'all' }); });
  updateNav();
});

boot().then(() => {
  const start = slides.findIndex((s) => '#' + s.id === location.hash);
  if (start > 0 && isDeck()) jump(start);
  if (reduce) return;
  gsap.fromTo('#accueil .section-content', { y: 50, opacity: 0 }, { y: 0, opacity: 1, duration: 1.1, ease: 'power3.out', delay: 0.1 });
  gsap.fromTo('#topbar', { y: -30, opacity: 0 }, { y: 0, opacity: 1, duration: 0.8, ease: 'power3.out', delay: 0.3 });
  if (isDeck()) gsap.fromTo('#main-nav, .deck-meta', { x: 30, opacity: 0 }, { x: 0, opacity: 1, duration: 0.8, ease: 'power3.out', delay: 0.5 });
});

/* ---------- Boot: first visit of the session, about a second and a half ---------- */
function boot() {
  const el = $('[data-boot]');
  if (!el || !root.classList.contains('boot-on')) return Promise.resolve();
  try { sessionStorage.setItem('fobs-boot', '1'); } catch (e) {}
  el.style.animation = 'none';
  return new Promise((resolve) => {
    gsap.timeline({ onComplete: () => { root.classList.remove('boot-on'); resolve(); } })
      .to($$('.boot-lines p', el), { opacity: 1, duration: 0.01, stagger: 0.22 })
      .to('[data-boot-bar]', { scaleX: 1, duration: 1.1, ease: 'power2.inOut' }, 0)
      .to(el, { yPercent: -100, duration: 0.6, ease: 'power4.inOut' }, '+=0.15');
  });
}

/* ---------- The deck: one screen at a time ---------- */
function goTo(idx) {
  if (idx < 0 || idx >= total) return;
  if (!isDeck()) { slides[idx].scrollIntoView({ behavior: reduce ? 'auto' : 'smooth' }); return; }
  if (animating || idx === current) return;
  animating = true;
  const dir = idx > current ? 1 : -1;
  const cur = slides[current];
  const next = slides[idx];
  const curC = $('.section-content', cur);
  const nextC = $('.section-content', next);
  play('whoosh', 0.3);
  gsap.to(curC, { y: dir * -50, opacity: 0, duration: 0.4, ease: 'power2.in', onComplete: () => { cur.classList.remove('active'); gsap.set(curC, { clearProps: 'all' }); } });
  next.classList.add('active');
  next.scrollTop = 0;
  gsap.fromTo(nextC, { y: dir * 60, opacity: 0 }, { y: 0, opacity: 1, duration: 0.6, ease: 'power3.out', delay: 0.25, onComplete: () => { animating = false; } });
  enter(next, 0.35);
  current = idx;
  updateNav();
  history.replaceState(null, '', '#' + next.id);
}

function jump(idx) {
  slides[current].classList.remove('active');
  slides[idx].classList.add('active');
  current = idx;
  updateNav();
  enter(slides[idx], 0.2);
}

function updateNav() {
  $$('.nav-dot').forEach((d, i) => { d.classList.toggle('active', i === current); d.toggleAttribute('aria-current', i === current); });
  const count = $('[data-count]');
  if (count) count.textContent = String(current + 1).padStart(2, '0');
  $('[data-bar]')?.style.setProperty('--p', current + 1);
}

// What each screen does when it arrives: cards rise one after the other, numbers count, bars fill.
function enter(slide, delay = 0) {
  if (reduce) return;
  $$('[data-stagger]', slide).forEach((group) => {
    gsap.fromTo(group.children, { y: 30, opacity: 0 }, { y: 0, opacity: 1, duration: 0.6, stagger: 0.07, ease: 'power3.out', delay, overwrite: true });
  });
  $$('[data-count-to]', slide).forEach((el) => {
    const n = { v: 0 };
    gsap.to(n, { v: +el.dataset.countTo, duration: 1.4, ease: 'power2.out', delay, onUpdate: () => { el.textContent = Math.round(n.v); } });
  });
  $$('[data-bar]', slide).forEach((el, i) => {
    gsap.fromTo(el, { scaleX: 0 }, { scaleX: getComputedStyle(el).getPropertyValue('--w') || 1, duration: 1.3, ease: 'power3.out', delay: delay + 0.1 + i * 0.08 });
  });
  const line = $('[data-degrees]', slide);
  if (line) gsap.fromTo(line, { '--line': 0 }, { '--line': 1, duration: 1.2, ease: 'power2.inOut', delay });
}

function deckInput() {
  let lastWheel = 0;
  addEventListener('wheel', (e) => {
    if (!isDeck() || modalOpen) return;
    const sec = slides[current];
    // a screen taller than the window scrolls inside first, then the wheel moves to the next screen
    if (sec.scrollHeight > sec.clientHeight + 2) {
      const atTop = sec.scrollTop <= 0;
      const atBottom = sec.scrollTop + sec.clientHeight >= sec.scrollHeight - 2;
      if ((e.deltaY > 0 && !atBottom) || (e.deltaY < 0 && !atTop)) return;
    }
    const now = Date.now();
    if (now - lastWheel < 850 || Math.abs(e.deltaY) < 6) return;
    lastWheel = now;
    goTo(current + (e.deltaY > 0 ? 1 : -1));
  }, { passive: true });

  let startY = 0;
  addEventListener('touchstart', (e) => { startY = e.touches[0].clientY; }, { passive: true });
  addEventListener('touchend', (e) => {
    if (!isDeck() || modalOpen) return;
    const diff = startY - e.changedTouches[0].clientY;
    if (Math.abs(diff) > 50) goTo(current + (diff > 0 ? 1 : -1));
  }, { passive: true });

  addEventListener('keydown', (e) => {
    if (!isDeck() || modalOpen || e.target.closest('input, textarea, select')) return;
    const keys = { ArrowDown: 1, PageDown: 1, ArrowUp: -1, PageUp: -1 };
    if (e.key in keys) { e.preventDefault(); goTo(current + keys[e.key]); }
    if (e.key === 'Home') { e.preventDefault(); goTo(0); }
    if (e.key === 'End') { e.preventDefault(); goTo(total - 1); }
  });
}

// Every [data-go] link or dot moves the deck; without the deck it scrolls to the section.
function links() {
  document.addEventListener('click', (e) => {
    const el = e.target.closest('[data-go]');
    if (!el) return;
    e.preventDefault();
    goTo(+el.dataset.go);
  });
}

/* ---------- Scrolling page (phones, small windows): the same arrivals, on reaching each screen ---------- */
function scrollReveals() {
  const seen = new WeakSet();
  // hidden only once the script is here, so the page never ships blank
  if (!isDeck()) slides.slice(1).forEach((s) => $$('[data-stagger]', s).forEach((g) => gsap.set(g.children, { opacity: 0, y: 30 })));
  const io = new IntersectionObserver((entries) => {
    entries.forEach((en) => {
      if (!en.isIntersecting || isDeck() || seen.has(en.target)) return;
      seen.add(en.target);
      enter(en.target);
    });
  }, { threshold: 0.2 });
  slides.slice(1).forEach((s) => io.observe(s));
}

/* ---------- Typed stack in the hero ---------- */
function typer() {
  const el = $('[data-type]');
  if (!el || reduce) return;
  const words = JSON.parse(el.dataset.type);
  let w = 0;
  const type = (word) => gsap.to({ n: 0 }, { n: word.length, duration: word.length * 0.07, ease: 'none', onUpdate() { el.textContent = word.slice(0, Math.round(this.targets()[0].n)); } });
  const erase = (word) => gsap.to({ n: word.length }, { n: 0, duration: word.length * 0.035, ease: 'none', onUpdate() { el.textContent = word.slice(0, Math.round(this.targets()[0].n)); } });
  const loop = () => {
    const word = words[w];
    const next = words[(w + 1) % words.length];
    gsap.timeline({ onComplete: () => { w = (w + 1) % words.length; loop(); } })
      .add(erase(word), '+=1.8')
      .add(type(next), '+=0.15');
  };
  loop();
}

/* ---------- Template cursor, now with GSAP ---------- */
function cursor() {
  const dot = $('#cursor');
  const ring = $('#cursor-ring');
  const dx = gsap.quickTo(dot, 'x', { duration: 0.08 });
  const dy = gsap.quickTo(dot, 'y', { duration: 0.08 });
  const rx = gsap.quickTo(ring, 'x', { duration: 0.35, ease: 'power3.out' });
  const ry = gsap.quickTo(ring, 'y', { duration: 0.35, ease: 'power3.out' });
  addEventListener('pointermove', (e) => { dx(e.clientX); dy(e.clientY); rx(e.clientX); ry(e.clientY); document.body.classList.add('has-pointer'); }, { passive: true });
  document.addEventListener('pointerleave', () => document.body.classList.remove('has-pointer'));
  document.addEventListener('pointerover', (e) => {
    document.body.classList.toggle('is-hovering', !!e.target.closest('a, button, [data-card], .tech, .service-card, .degree, input, textarea'));
  });
}

// A soft light follows the pointer across the template's grid.
function spotlight() {
  let raf = 0, x = 0, y = 0;
  addEventListener('pointermove', (e) => {
    x = e.clientX; y = e.clientY;
    if (raf) return;
    raf = requestAnimationFrame(() => { root.style.setProperty('--mx', x + 'px'); root.style.setProperty('--my', y + 'px'); raf = 0; });
  }, { passive: true });
}

// Template: the orbs drift against the pointer.
function orbs() {
  const o = [[$('.orb-1'), 40], [$('.orb-2'), -30], [$('.orb-3'), 20]].map(([el, k]) => [gsap.quickTo(el, 'x', { duration: 2, ease: 'power1.out' }), gsap.quickTo(el, 'y', { duration: 2, ease: 'power1.out' }), k]);
  addEventListener('pointermove', (e) => {
    const cx = e.clientX / innerWidth - 0.5;
    const cy = e.clientY / innerHeight - 0.5;
    o.forEach(([x, y, k]) => { x(cx * k); y(cy * k); });
  }, { passive: true });
}

function magnetic() {
  $$('[data-magnetic]').forEach((el) => {
    const x = gsap.quickTo(el, 'x', { duration: 0.4, ease: 'power3.out' });
    const y = gsap.quickTo(el, 'y', { duration: 0.4, ease: 'power3.out' });
    el.addEventListener('pointermove', (e) => {
      const r = el.getBoundingClientRect();
      x((e.clientX - r.left - r.width / 2) * 0.25);
      y((e.clientY - r.top - r.height / 2) * 0.35);
    });
    el.addEventListener('pointerleave', () => { x(0); y(0); });
  });
}

// Cards lean toward the pointer.
function tilt() {
  $$('[data-tilt]').forEach((el) => {
    el.addEventListener('pointermove', (e) => {
      const r = el.getBoundingClientRect();
      const px = (e.clientX - r.left) / r.width - 0.5;
      const py = (e.clientY - r.top) / r.height - 0.5;
      gsap.to(el, { rotateY: px * 10, rotateX: -py * 10, y: -4, transformPerspective: 900, duration: 0.4, ease: 'power2.out' });
    });
    el.addEventListener('pointerleave', () => gsap.to(el, { rotateY: 0, rotateX: 0, y: 0, duration: 0.6, ease: 'power3.out' }));
  });
}

/* ---------- Template modal, now for a role's details ---------- */
function modal() {
  const box = $('[data-modal]');
  if (!box) return;
  const closeBtn = $('.modal-close-btn', box);
  let opener = null;
  const close = () => {
    if (!modalOpen) return;
    box.classList.remove('open');
    modalOpen = false;
    document.body.style.overflow = '';
    opener?.focus();
  };
  document.addEventListener('click', (e) => {
    const card = e.target.closest('[data-card]');
    if (card) {
      opener = card;
      $('[data-modal-title]', box).textContent = card.dataset.title;
      $('[data-modal-org]', box).textContent = card.dataset.org;
      $('[data-modal-desc]', box).textContent = card.dataset.desc;
      const points = $('[data-modal-points]', box);
      points.replaceChildren(...JSON.parse(card.dataset.points).map((t) => Object.assign(document.createElement('li'), { textContent: t })));
      const tags = $('[data-modal-tags]', box);
      tags.replaceChildren(...JSON.parse(card.dataset.tags).map((t) => Object.assign(document.createElement('span'), { className: 'modal-chip', textContent: t })));
      box.classList.add('open');
      modalOpen = true;
      document.body.style.overflow = 'hidden';
      play('pop', 0.6);
      closeBtn.focus();
      return;
    }
    if (e.target.closest('[data-modal-close]')) close();
  });
  addEventListener('keydown', (e) => {
    if (!modalOpen) return;
    if (e.key === 'Escape') close();
    if (e.key === 'Tab') { e.preventDefault(); closeBtn.focus(); } // one control inside: keep focus in the dialog
  });
}

/* ---------- Contact: posts to the existing /contact route (it notifies the dashboard) ---------- */
function contact() {
  const form = $('[data-contact]');
  if (!form) return;
  const msgs = JSON.parse(form.dataset.msgs || '{}');
  const status = $('[data-status]', form);
  const btn = $('button[type="submit"]', form);
  const labelOf = (el) => form.querySelector(`label[for="${el.id}"]`)?.textContent.trim() || el.name;
  const say = (state, text) => { status.dataset.state = state; status.textContent = text; };
  const check = (el) => (el ? msgs.field.replace(':field', labelOf(el)) : msgs.form);
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const bad = form.querySelector(':invalid');
    if (bad) { say('error', check(bad)); bad.focus(); return; }
    btn.disabled = true;
    say('', msgs.sending);
    try {
      const r = await fetch(form.action, { method: 'POST', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: new FormData(form) });
      if (r.ok) { form.reset(); say('ok', msgs.sent); play('pop', 0.6); return; }
      if (r.status === 422) {
        const field = Object.keys((await r.json()).errors || {})[0];
        const el = field && form.elements[field];
        say('error', check(el));
        el?.focus();
        return;
      }
      throw new Error(String(r.status));
    } catch (err) {
      say('error', msgs.failed);
    } finally {
      btn.disabled = false;
    }
  });
}
