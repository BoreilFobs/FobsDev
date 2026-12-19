// Interface sounds (Envato SFX licensed for FobsDev), on by default, effects only. Browsers allow audio only
// after the visitor's first click, tap or key press, so the sounds start from that gesture; Son turns them off.
const files = { tick: '/media/sounds/tick.mp3', click: '/media/sounds/click.mp3', pop: '/media/sounds/pop.mp3', whoosh: '/media/sounds/whoosh.mp3' };

let ctx = null;
let master = null;
const buffers = new Map();
let on = true;
try { on = localStorage.getItem('fobs-sound') !== '0'; } catch (e) {}
let lastTick = 0;

async function boot() {
  if (ctx) return ctx.resume();
  ctx = new AudioContext();
  master = ctx.createGain();
  master.gain.value = 0.45;
  master.connect(ctx.destination);
  await Promise.all(Object.entries(files).map(async ([k, url]) => {
    try {
      const res = await fetch(url);
      buffers.set(k, await ctx.decodeAudioData(await res.arrayBuffer()));
    } catch (e) { /* a missing sound must never break the page */ }
  }));
}

export function play(name, volume = 1) {
  if (!on || !ctx || !master || ctx.state !== 'running') return;
  if (name === 'tick') {
    const now = performance.now();
    if (now - lastTick < 70) return;
    lastTick = now;
  }
  const buffer = buffers.get(name);
  if (!buffer) return;
  const src = ctx.createBufferSource();
  const gain = ctx.createGain();
  src.buffer = buffer;
  gain.gain.value = volume;
  src.connect(gain).connect(master);
  src.start();
}

function show(button) {
  button.setAttribute('aria-pressed', String(on));
  button.setAttribute('aria-label', (on ? button.dataset.on : button.dataset.off) ?? '');
}

export function initSound() {
  const button = document.querySelector('[data-sound]');
  if (!button) return;
  show(button);
  button.addEventListener('click', async () => {
    on = !on;
    try { localStorage.setItem('fobs-sound', on ? '1' : '0'); } catch (e) {}
    show(button);
    if (on) { await boot(); play('pop', 0.7); }
  });
  const unlock = () => { if (on) boot(); };
  for (const type of ['pointerdown', 'keydown', 'touchend']) addEventListener(type, unlock, { once: true, passive: true });
  document.addEventListener('pointerover', (e) => {
    const el = e.target.closest?.('a, button, .tech, .service-card, .degree');
    if (el && !el.contains(e.relatedTarget)) play('tick', 0.35);
  });
  document.addEventListener('click', (e) => {
    if (e.target.closest?.('a, button:not([data-sound])')) play('click', 0.6);
  });
}
