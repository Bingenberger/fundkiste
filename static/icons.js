/* Gemeinsame Bausteine fuer Eltern- und Team-Seite */

/* Handgezeichnete Kategorie-Icons (stroke=currentColor, 24x24-Raster) */
const ICONS = {
  jacke: '<path d="M7 4 4 6.5l1.8 2.7L7 8.2V20h10V8.2l1.2 1L20 6.5 17 4l-3 1.6c-.6.3-1.4.3-2 0L7 4Z" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><path d="M12 5.4V20" stroke="currentColor" stroke-width="1.4"/>',
  pulli: '<path d="M8 4 4 7l1.7 2.6L8 8v12h8V8l2.3 1.6L20 7l-4-3-1.2 1.1c-1.6 1.3-4 1.3-5.6 0L8 4Z" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/>',
  hose: '<path d="M7 3h10l.6 9.5L18 21h-3.4l-1.3-9h-.6l-1.3 9H8l.4-8.5L7 3Z" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><path d="M7 3h10" stroke="currentColor" stroke-width="1.7"/>',
  shirt: '<path d="M9 4 4 6.5 6 11l2-1.2V20h8V9.8L18 11l2-4.5L15 4c-.5 1.1-1.6 1.9-3 1.9S9.5 5.1 9 4Z" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/>',
  turnzeug: '<path d="M8 4h8v3a4 4 0 0 1-8 0V4Z" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><path d="M8 6H5.5A1.5 1.5 0 0 0 4 7.5V9m12-3h2.5A1.5 1.5 0 0 1 20 7.5V9" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/><path d="M9 11.5v6.5a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2v-6.5" fill="none" stroke="currentColor" stroke-width="1.7"/>',
  trinkflasche: '<path d="M9.5 3h5v2.5l1 1.5V20a1 1 0 0 1-1 1h-5a1 1 0 0 1-1-1V7l1-1.5V3Z" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><path d="M8.5 11h7" stroke="currentColor" stroke-width="1.5"/><path d="M10 3h4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/>',
  schuhe: '<path d="M3 16v-4l3-1 2-4 3 1 .5 3 7 2.5c1 .4 1.5 1 1.5 2v1.5H3.5L3 16Z" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><path d="M11 11.5c1 1 2.5 1.5 4 1.5" stroke="currentColor" stroke-width="1.4"/>',
  sonstiges: '<circle cx="12" cy="12" r="8.2" fill="none" stroke="currentColor" stroke-width="1.7"/><path d="M9.6 9.6a2.4 2.4 0 0 1 4.6.9c0 1.6-2.2 1.9-2.2 3.3" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/><circle cx="12" cy="17" r="1" fill="currentColor"/>',
};

function svgIcon(key, cls) {
  const path = ICONS[key] || ICONS.sonstiges;
  return `<svg class="${cls || ''}" viewBox="0 0 24 24" aria-hidden="true">${path}</svg>`;
}

/* CATEGORIES wird per data-Attribut von der Seite gesetzt */
const CAT_MAP = {};
function initCategories(list) {
  list.forEach(c => { CAT_MAP[c.key] = c; });
}
function catLabel(key) { return (CAT_MAP[key] || {}).label || 'Sonstiges'; }
function catColor(key) { return (CAT_MAP[key] || {}).color || '#64748B'; }

/* relative Datumsangabe, kindgerecht knapp */
function relDate(iso) {
  const d = new Date(iso);
  const now = new Date();
  const diff = Math.floor((now - d) / 1000);
  if (diff < 90) return 'gerade eben';
  if (diff < 3600) return `vor ${Math.floor(diff / 60)} Min.`;
  const h = Math.floor(diff / 3600);
  if (h < 24 && now.getDate() === d.getDate()) return `heute, ${timeStr(d)}`;
  const yest = new Date(now); yest.setDate(now.getDate() - 1);
  if (d.getDate() === yest.getDate() && d.getMonth() === yest.getMonth()) return `gestern, ${timeStr(d)}`;
  return d.toLocaleDateString('de-DE', { day: '2-digit', month: 'long' });
}
function timeStr(d) { return d.toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' }); }

function esc(s) {
  return String(s == null ? '' : s)
    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}

/* Toast */
let toastTimer;
function toast(msg, kind) {
  let el = document.getElementById('toast');
  if (!el) {
    el = document.createElement('div');
    el.id = 'toast'; el.className = 'toast';
    document.body.appendChild(el);
  }
  const check = '<svg viewBox="0 0 24 24" fill="none"><path d="M5 13l4 4L19 7" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
  el.innerHTML = (kind === 'ok' ? check : '') + `<span>${esc(msg)}</span>`;
  el.classList.add('show');
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => el.classList.remove('show'), 2600);
}

/* Sheet oeffnen/schliessen mit Scrim */
function openSheet(sheet, scrim) {
  scrim.hidden = false; sheet.hidden = false;
  requestAnimationFrame(() => { scrim.classList.add('open'); sheet.classList.add('open'); });
  document.body.style.overflow = 'hidden';
}
function closeSheet(sheet, scrim) {
  scrim.classList.remove('open'); sheet.classList.remove('open');
  document.body.style.overflow = '';
  setTimeout(() => { scrim.hidden = true; sheet.hidden = true; }, 320);
}
