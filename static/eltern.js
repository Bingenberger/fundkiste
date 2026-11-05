/* Elternansicht der Fundkiste */
(function () {
  const CATEGORIES = JSON.parse(document.body.dataset.categories);
  initCategories(CATEGORIES);

  let activeFilter = null;
  let items = [];
  let requests = [];
  let claimItemId = null;

  const fundeList = document.getElementById('funde-list');
  const sucheList = document.getElementById('suche-list');
  const filtersEl = document.getElementById('filters');
  const fab = document.getElementById('fab-suche');
  const scrim = document.getElementById('scrim');
  const sheetSuche = document.getElementById('sheet-suche');
  const sheetClaim = document.getElementById('sheet-claim');

  /* ---- Filterleiste aufbauen ---- */
  function buildFilters() {
    let html = `<button class="chip" data-cat="" aria-pressed="true"
        style="--c:var(--ink)"><span class="dot" style="background:var(--ink)"></span>Alle</button>`;
    CATEGORIES.forEach(c => {
      html += `<button class="chip" data-cat="${c.key}" aria-pressed="false">
        ${svgIcon(c.key, 'ico')}${esc(c.label)}</button>`;
    });
    filtersEl.innerHTML = html;
    filtersEl.querySelectorAll('.chip').forEach(chip => {
      chip.addEventListener('click', () => setFilter(chip.dataset.cat || null, chip));
    });
  }

  function setFilter(cat, chip) {
    activeFilter = cat;
    filtersEl.querySelectorAll('.chip').forEach(c => {
      const on = c === chip;
      c.setAttribute('aria-pressed', on ? 'true' : 'false');
      if (on) {
        const col = cat ? catColor(cat) : 'var(--ink)';
        c.style.background = col;
        c.style.color = '#fff';
      } else {
        c.style.background = ''; c.style.color = '';
      }
    });
    renderFunde();
  }

  /* ---- Fundstücke rendern ---- */
  function renderFunde() {
    const list = activeFilter ? items.filter(i => i.category === activeFilter) : items;
    document.getElementById('count-funde').textContent = items.length;

    if (!items.length) {
      fundeList.innerHTML = emptyState('box',
        'Die Fundkiste ist leer', 'Sobald etwas gefunden wird, erscheint es hier.');
      return;
    }
    if (!list.length) {
      fundeList.innerHTML = emptyState('filter',
        'Nichts in dieser Kategorie', 'Wähle oben eine andere Kategorie oder „Alle".');
      return;
    }

    fundeList.innerHTML = '<div class="grid">' + list.map((it, idx) => {
      const col = catColor(it.category);
      const photo = it.photo
        ? `<img src="${it.photo}" alt="Foto: ${esc(catLabel(it.category))}" loading="lazy">`
        : `<div class="noimg">${svgIcon(it.category)}</div>`;
      const note = it.note ? `<p class="card-note">${esc(it.note)}</p>` : '';
      const isGemeldet = it.status === 'gemeldet';
      const badge = isGemeldet
        ? `<div class="claimed-badge">
             <svg viewBox="0 0 24 24" fill="none"><path d="M5 13l4 4L19 7" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
             Abholmeldung eingegangen</div>`
        : '';
      const claimBtn = isGemeldet ? ''
        : `<button class="card-claim-btn" data-act="claim" data-id="${it.id}">Das gehört uns – abgeholt</button>`;
      return `<article class="card${isGemeldet ? ' card-claimed' : ''}" style="animation-delay:${Math.min(idx * 30, 300)}ms">
        <div class="card-photo">${photo}${badge}</div>
        <div class="card-body">
          <span class="tag" style="background:${tint(col)};color:${col}">
            ${svgIcon(it.category, 'ico')}${esc(catLabel(it.category))}</span>
          ${note}
          <div class="card-date">Gefunden ${relDate(it.created_at)}</div>
          ${claimBtn}
        </div>
      </article>`;
    }).join('') + '</div>';
  }

  /* ---- Suchanzeigen rendern ---- */
  function renderRequests() {
    document.getElementById('count-suche').textContent = requests.length;
    if (!requests.length) {
      sucheList.innerHTML = emptyState('search',
        'Keine offenen Suchanzeigen', 'Vermisst dein Kind etwas? Gib unten eine Suche auf.');
      return;
    }
    sucheList.innerHTML = '<div class="req-list">' + requests.map((r, idx) => {
      const col = r.category ? catColor(r.category) : 'var(--ink-soft)';
      const meta = [];
      if (r.category) meta.push(esc(catLabel(r.category)));
      meta.push(relDate(r.created_at));
      const contact = r.contact ? `<span class="req-contact">· ${esc(r.contact)}</span>` : '';
      return `<article class="req" style="animation-delay:${Math.min(idx * 30, 300)}ms">
        <div class="req-side"><div class="ico-wrap" style="background:${tint(col)};color:${col}">
          ${svgIcon(r.category || 'sonstiges', 'ico')}</div></div>
        <div class="req-main">
          <p class="req-text">${esc(r.text)}</p>
          <div class="req-meta">${meta.join(' · ')}${contact}</div>
        </div>
      </article>`;
    }).join('') + '</div>';
  }

  function tint(color) {
    return `color-mix(in srgb, ${color} 14%, #fff)`;
  }

  function emptyState(kind, title, text) {
    const marks = {
      box: '<path d="M4 9h16l-1.2 9.5a2 2 0 0 1-2 1.5H7.2a2 2 0 0 1-2-1.5L4 9Z M3 9l1.6-3.2A2 2 0 0 1 6.4 4.6h11.2a2 2 0 0 1 1.8 1.2L21 9" stroke="currentColor" stroke-width="1.7" fill="none" stroke-linejoin="round"/>',
      filter: '<path d="M4 5h16l-6 7v6l-4-2v-4L4 5Z" stroke="currentColor" stroke-width="1.7" fill="none" stroke-linejoin="round"/>',
      search: '<circle cx="11" cy="11" r="7" stroke="currentColor" stroke-width="1.7" fill="none"/><path d="M20 20l-3.5-3.5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/>',
    };
    return `<div class="empty"><div class="empty-mark">
      <svg viewBox="0 0 24 24" fill="none">${marks[kind]}</svg></div>
      <h3>${title}</h3><p>${text}</p></div>`;
  }

  /* ---- Daten laden ---- */
  async function loadItems() {
    try {
      const res = await fetch('/api/items');
      items = await res.json();
      renderFunde();
    } catch (e) {
      fundeList.innerHTML = emptyState('box', 'Verbindung unterbrochen',
        'Bitte lade die Seite neu.');
    }
  }
  async function loadRequests() {
    try {
      const res = await fetch('/api/requests');
      requests = await res.json();
      renderRequests();
    } catch (e) {
      sucheList.innerHTML = emptyState('search', 'Verbindung unterbrochen',
        'Bitte lade die Seite neu.');
    }
  }

  /* ---- Tab-Umschaltung ---- */
  document.querySelectorAll('.tab').forEach(tab => {
    tab.addEventListener('click', () => {
      document.querySelectorAll('.tab').forEach(t =>
        t.setAttribute('aria-selected', t === tab ? 'true' : 'false'));
      const v = tab.dataset.view;
      document.getElementById('view-funde').hidden = v !== 'funde';
      document.getElementById('view-suche').hidden = v !== 'suche';
      filtersEl.style.display = v === 'funde' ? '' : 'none';
      fab.hidden = v !== 'suche';
    });
  });

  /* ---- Scrim schließt das gerade offene Sheet ---- */
  scrim.addEventListener('click', () => {
    if (!sheetSuche.hidden) closeSheet(sheetSuche, scrim);
    else if (!sheetClaim.hidden) closeSheet(sheetClaim, scrim);
  });

  /* ---- Suchanzeige-Sheet ---- */
  const sucheCats = document.getElementById('suche-cats');
  let chosenCat = null;

  sucheCats.innerHTML = CATEGORIES.map(c =>
    `<button class="cat-pill" data-cat="${c.key}">${svgIcon(c.key, 'ico')}${esc(c.label)}</button>`
  ).join('');
  sucheCats.querySelectorAll('.cat-pill').forEach(pill => {
    pill.addEventListener('click', () => {
      const k = pill.dataset.cat;
      chosenCat = (chosenCat === k) ? null : k;
      sucheCats.querySelectorAll('.cat-pill').forEach(p => {
        const on = p.dataset.cat === chosenCat;
        const col = catColor(p.dataset.cat);
        p.style.borderColor = on ? col : '';
        p.style.color = on ? col : '';
        p.style.background = on ? tint(col) : '';
      });
    });
  });

  fab.addEventListener('click', () => openSheet(sheetSuche, scrim));

  document.getElementById('suche-submit').addEventListener('click', async (e) => {
    const btn = e.currentTarget;
    const text = document.getElementById('suche-text').value.trim();
    if (!text) { toast('Bitte beschreibe den gesuchten Gegenstand.'); return; }
    btn.disabled = true;
    try {
      const res = await fetch('/api/requests', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          text,
          category: chosenCat,
          contact: document.getElementById('suche-contact').value.trim(),
        }),
      });
      if (!res.ok) throw new Error();
      document.getElementById('suche-text').value = '';
      document.getElementById('suche-contact').value = '';
      chosenCat = null;
      sucheCats.querySelectorAll('.cat-pill').forEach(p => {
        p.style.borderColor = ''; p.style.color = ''; p.style.background = '';
      });
      closeSheet(sheetSuche, scrim);
      await loadRequests();
      toast('Suche veröffentlicht', 'ok');
    } catch (err) {
      toast('Das hat nicht geklappt. Bitte erneut versuchen.');
    } finally {
      btn.disabled = false;
    }
  });

  /* ---- Abholmeldung-Sheet ---- */
  fundeList.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-act="claim"]');
    if (!btn) return;
    claimItemId = btn.dataset.id;
    openSheet(sheetClaim, scrim);
  });

  document.getElementById('claim-submit').addEventListener('click', async (e) => {
    if (!claimItemId) return;
    const btn = e.currentTarget;
    btn.disabled = true;
    try {
      const res = await fetch(`/api/items/${claimItemId}/abholmeldung`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          claimed_by: document.getElementById('claim-contact').value.trim(),
        }),
      });
      if (res.status === 409) {
        toast('Für dieses Fundstück liegt bereits eine Abholmeldung vor.');
        closeSheet(sheetClaim, scrim);
        await loadItems();
        return;
      }
      if (!res.ok) throw new Error();
      document.getElementById('claim-contact').value = '';
      closeSheet(sheetClaim, scrim);
      await loadItems();
      toast('Abholung gemeldet – das Team bestätigt in Kürze.', 'ok');
    } catch {
      toast('Das hat nicht geklappt. Bitte erneut versuchen.');
    } finally {
      btn.disabled = false;
      claimItemId = null;
    }
  });

  /* ---- Start ---- */
  buildFilters();
  loadItems();
  loadRequests();
  setInterval(loadItems, 60000);
})();
