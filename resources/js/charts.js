// Charts of the admin, drawn in SVG from the JSON in data-chart (see components/admin/chart.blade.php):
// columns for one or more series, or lines. Colours are CSS classes (s1, s2, s3), so the theme switches them.
// Every value is also in the "Voir les chiffres" table under the chart.
const NS = 'http://www.w3.org/2000/svg';
const svgEl = (tag, attrs, parent) => {
  const node = document.createElementNS(NS, tag);
  for (const [k, v] of Object.entries(attrs)) node.setAttribute(k, v);
  parent?.append(node);
  return node;
};
const htmlEl = (tag, className, text) => Object.assign(document.createElement(tag), { className, textContent: text ?? '' });

// Axis top: 4 clean steps (1, 2, 2.5, 5 × 10ⁿ); counts never get a step under 1
export function niceMax(max, count) {
  const raw = max / 4;
  if (raw <= 0) return 4;
  const mag = 10 ** Math.floor(Math.log10(raw));
  const steps = (count ? [1, 2, 5, 10] : [1, 2, 2.5, 5, 10]).map((m) => m * mag);
  return Math.max(count ? 1 : 0, steps.find((s) => s >= raw)) * 4;
}

function formats(data) {
  const full = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 0 });
  const compact = new Intl.NumberFormat('fr-FR', { notation: 'compact', maximumFractionDigits: 1 });
  return {
    value: (v) => (data.unit === 'money' ? `${full.format(v)} ${data.currency}` : full.format(v)),
    tick: (v, top) => (top >= 10000 ? compact.format(v) : full.format(v)),
  };
}

function draw(box) {
  const data = box.chartData;
  const plot = box.querySelector('.chart-plot');
  const tip = box.querySelector('.chart-tip');
  const W = plot.clientWidth;
  if (!W) return;
  const H = 220; const top = 12; const bottom = 28; // the x-axis band is inside H
  const n = data.labels.length;
  const max = niceMax(Math.max(0, ...data.series.flatMap((s) => s.values)), data.unit === 'count');
  const f = formats(data);
  const ticks = [0, 1, 2, 3, 4].map((i) => max * i / 4);
  const left = Math.max(...ticks.map((t) => f.tick(t, max).length)) * 7 + 12;
  const right = data.type === 'lines' ? 12 : 4;
  const pw = W - left - right; const ph = H - top - bottom; const band = pw / n;
  const x = (i) => left + band * (i + 0.5);
  const y = (v) => top + ph - (v / max) * ph;

  plot.querySelector('svg')?.remove();
  const svg = svgEl('svg', { width: W, height: H, viewBox: `0 0 ${W} ${H}`, class: 'chart-svg', role: 'group', tabindex: 0, 'aria-label': `${box.dataset.label} Flèches gauche et droite pour lire chaque période.` });
  plot.prepend(svg);

  ticks.forEach((t, i) => {
    svgEl('line', { x1: left, x2: W - right, y1: y(t), y2: y(t), class: i ? 'chart-gridline' : 'chart-axis' }, svg);
    svgEl('text', { x: left - 8, y: y(t), class: 'chart-tick', 'text-anchor': 'end', 'dominant-baseline': 'middle' }, svg).textContent = f.tick(t, max);
  });
  const every = Math.ceil(n / Math.max(1, Math.floor(pw / 46))); // keep x labels apart, always the last one
  data.labels.forEach((label, i) => {
    if ((n - 1 - i) % every) return;
    svgEl('text', { x: x(i), y: H - 9, class: 'chart-tick', 'text-anchor': 'middle' }, svg).textContent = label;
  });

  const cross = svgEl('line', { x1: 0, x2: 0, y1: top, y2: top + ph, class: 'chart-cross', visibility: 'hidden' }, svg);
  if (data.type === 'lines') {
    data.series.forEach((s) => {
      svgEl('path', { d: s.values.map((v, i) => `${i ? 'L' : 'M'}${x(i)},${y(v)}`).join(''), class: `chart-line s${s.color}` }, svg);
      svgEl('circle', { cx: x(n - 1), cy: y(s.values[n - 1]), r: 4, class: `chart-dot s${s.color}` }, svg);
    });
  } else {
    const k = data.series.length;
    const bw = Math.max(2, Math.min(24, (band * 0.72 - 2 * (k - 1)) / k));
    data.series.forEach((s, si) => s.values.forEach((v, i) => {
      if (!v) return;
      const bx = x(i) - (k * bw + 2 * (k - 1)) / 2 + si * (bw + 2);
      const by = y(v); const base = top + ph; const r = Math.min(4, bw / 2, base - by);
      // rounded at the data end, square on the baseline
      svgEl('path', { d: `M${bx},${base}V${by + r}A${r},${r} 0 0 1 ${bx + r},${by}H${bx + bw - r}A${r},${r} 0 0 1 ${bx + bw},${by + r}V${base}Z`, class: `chart-bar s${s.color}`, 'data-i': i }, svg);
    }));
  }

  const show = (i) => {
    box.chartIndex = i;
    svg.querySelectorAll('.chart-bar').forEach((b) => b.classList.toggle('is-dim', Number(b.dataset.i) !== i));
    if (data.type === 'lines') {
      cross.setAttribute('x1', x(i)); cross.setAttribute('x2', x(i)); cross.setAttribute('visibility', 'visible');
    }
    tip.replaceChildren(htmlEl('div', 'chart-tip-head', data.full?.[i] ?? data.labels[i]));
    data.series.forEach((s) => {
      const row = htmlEl('div', 'chart-tip-row');
      row.append(htmlEl('i', `chart-key s${s.color}${data.type === 'lines' ? ' is-line' : ''}`), htmlEl('b', '', f.value(s.values[i])), htmlEl('span', '', s.name));
      tip.append(row);
    });
    tip.hidden = false;
    const tw = tip.offsetWidth;
    // beside the period, on the side with room, so the hovered marks stay visible
    tip.style.left = `${x(i) > W / 2 ? Math.max(0, x(i) - band / 2 - tw - 6) : Math.min(W - tw, x(i) + band / 2 + 6)}px`;
    tip.style.top = `${top}px`;
  };
  const hide = () => {
    tip.hidden = true;
    cross.setAttribute('visibility', 'hidden');
    svg.querySelectorAll('.is-dim').forEach((b) => b.classList.remove('is-dim'));
  };
  for (let i = 0; i < n; i++) {
    svgEl('rect', { x: left + band * i, y: top, width: band, height: ph + bottom, class: 'chart-hit' }, svg)
      .addEventListener('pointerenter', () => show(i));
  }
  svg.addEventListener('pointerleave', (e) => { if (e.pointerType === 'mouse') hide(); }); // a tap keeps its tooltip
  svg.addEventListener('focus', () => show(box.chartIndex ?? n - 1));
  svg.addEventListener('blur', hide);
  svg.addEventListener('keydown', (e) => {
    const step = { ArrowLeft: -1, ArrowRight: 1 }[e.key];
    if (step) { e.preventDefault(); show(Math.min(n - 1, Math.max(0, (box.chartIndex ?? n - 1) + step))); }
    if (e.key === 'Escape') hide();
  });
}

export function charts() {
  document.querySelectorAll('[data-chart]').forEach((box) => {
    box.chartData = JSON.parse(box.dataset.chart);
    let frame;
    new ResizeObserver(() => { cancelAnimationFrame(frame); frame = requestAnimationFrame(() => draw(box)); })
      .observe(box.querySelector('.chart-plot'));
  });
}
