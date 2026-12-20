/* Team-/Verwaltungsansicht der Fundkiste */
(function () {
  const CATEGORIES = JSON.parse(document.body.dataset.categories);
  const TEAM_KEY = document.body.dataset.teamKey;
  initCategories(CATEGORIES);

  const scrim = document.getElementById('scrim');
  const sheet = document.getElementById('sheet-add');
  let chosenCat = null;
  let photoBlob = null;

  /* ---- Kategorie-Auswahl im Aufnahme-Sheet ---- */
  const addCats = document.getElementById('add-cats');
  addCats.innerHTML = CATEGORIES.map(c =>
    `<button class="cat-opt" data-cat="${c.key}">${svgIcon(c.key, 'ico')}${esc(c.label)}</button>`
  ).join('');
  addCats.querySelectorAll('.cat-opt').forEach(opt => {
    opt.addEventListener('click', () => {
      chosenCat = opt.dataset.cat;
      addCats.querySelectorAll('.cat-opt').forEach(o => {
        const on = o === opt;
        o.setAttribute('aria-pressed', on ? 'true' : 'false');
        const col = catColor(o.dataset.cat);
        o.style.borderColor = on ? col : '';
        o.style.background = on ? `color-mix(in srgb, ${col} 12%, #fff)` : '';
        o.style.color = on ? col : '';
      });
    });
  });

  /* ---- Foto aufnehmen + clientseitig verkleinern ---- */
  const photoInput = document.getElementById('photo-input');
  const photoContent = document.getElementById('photo-content');

  const EMPTY_PHOTO =
    `<svg viewBox="0 0 24 24" fill="none"><path d="M4 8h3l1.5-2h7L17 8h3a1 1 0 0 1 1 1v9a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V9a1 1 0 0 1 1-1Z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><circle cx="12" cy="13" r="3.2" stroke="currentColor" stroke-width="1.7"/></svg>
     <div class="ptxt">Foto aufnehmen</div>
     <div class="phint">Kamera öffnen oder Bild wählen</div>`;

  photoInput.addEventListener('change', async () => {
    const file = photoInput.files[0];
    if (!file) return;
    try {
      photoBlob = await compress(file);
      const url = URL.createObjectURL(photoBlob);
      photoContent.innerHTML =
        `<img src="${url}" alt="Vorschau">
         <span class="photo-redo">
           <svg viewBox="0 0 24 24" fill="none"><path d="M4 8h3l1.5-2h7L17 8h3a1 1 0 0 1 1 1v9a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V9a1 1 0 0 1 1-1Z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><circle cx="12" cy="13" r="3" stroke="currentColor" stroke-width="1.7"/></svg>
           Neu</span>`;
    } catch (e) {
      toast('Das Bild konnte nicht geladen werden.');
    }
  });

  function compress(file) {
    return new Promise((resolve, reject) => {
      const img = new Image();
      const reader = new FileReader();
      reader.onload = () => { img.src = reader.result; };
      reader.onerror = reject;
      img.onload = () => {
        const max = 1400;
        let { width: w, height: h } = img;
        if (w > max || h > max) {
          const s = max / Math.max(w, h);
          w = Math.round(w * s); h = Math.round(h * s);
        }
        const canvas = document.createElement('canvas');
        canvas.width = w; canvas.height = h;
        canvas.getContext('2d').drawImage(img, 0, 0, w, h);
        canvas.toBlob(b => b ? resolve(b) : reject(new Error()), 'image/jpeg', 0.82);
      };
      img.onerror = reject;
      reader.readAsDataURL(file);
    });
  }

  /* ---- Sheet öffnen/schließen ---- */
  document.getElementById('open-add').addEventListener('click', () => openSheet(sheet, scrim));
  scrim.addEventListener('click', () => closeSheet(sheet, scrim));

  function resetSheet() {
    chosenCat = null; photoBlob = null;
    photoInput.value = '';
    photoContent.innerHTML = EMPTY_PHOTO;
    document.getElementById('add-note').value = '';
    addCats.querySelectorAll('.cat-opt').forEach(o => {
      o.setAttribute('aria-pressed', 'false');
      o.style.borderColor = ''; o.style.background = ''; o.style.color = '';
    });
  }

  /* ---- Fundstück absenden ---- */
  document.getElementById('add-submit').addEventListener('click', async (e) => {
    const btn = e.currentTarget;
    if (!chosenCat) { toast('Bitte eine Kategorie wählen.'); return; }
    btn.disabled = true; btn.textContent = 'Wird gespeichert …';
    try {
      const fd = new FormData();
      fd.append('category', chosenCat);
      fd.append('note', document.getElementById('add-note').value.trim());
      if (photoBlob) fd.append('photo', photoBlob, 'fund.jpg');
      const res = await fetch('/api/items', {
        method: 'POST', headers: { 'X-Team-Key': TEAM_KEY }, body: fd,
      });
      if (!res.ok) throw new Error();
      closeSheet(sheet, scrim);
      setTimeout(resetSheet, 320);
      await loadItems();
      toast('In die Fundkiste gelegt', 'ok');
    } catch (err) {
      toast('Speichern fehlgeschlagen. Bitte erneut versuchen.');
    } finally {
      btn.disabled = false; btn.textContent = 'In die Fundkiste legen';
    }
  });

  /* ---- Verwaltungslisten ---- */
  const itemsEl = document.getElementById('team-items');
  const reqEl = document.getElementById('team-requests');

  async function loadItems() {
    try {
      const items = await (await fetch('/api/items', { headers: { 'X-Team-Key': TEAM_KEY } })).json();
      if (!items.length) {
        itemsEl.innerHTML = simpleEmpty('Noch nichts in der Kiste.');
        return;
      }
      itemsEl.innerHTML = items.map(it => {
        const col = catColor(it.category);
        const thumb = it.photo
          ? `<img class="row-thumb" src="${it.photo}" alt="">`
          : `<div class="row-thumb noimg">${svgIcon(it.category)}</div>`;
        const note = it.note ? `<div class="row-note">${esc(it.note)}</div>` : '';
        const isGemeldet = it.status === 'gemeldet';
        const claimedInfo = isGemeldet
          ? `<div class="claimed-info">
               <svg viewBox="0 0 24 24" fill="none"><path d="M5 13l4 4L19 7" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
               ${it.claimed_by ? esc(it.claimed_by) + ' meldet Abholung' : 'Abholmeldung eingegangen'}</div>`
          : '';
        const actions = isGemeldet
          ? `<button class="icon-btn ok" data-act="abgeholt" title="Abholung bestätigen">
               <svg viewBox="0 0 24 24" fill="none"><path d="M5 13l4 4L19 7" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
             </button>
             <button class="icon-btn undo" data-act="zurueck" title="Meldung zurücksetzen">
               <svg viewBox="0 0 24 24" fill="none"><path d="M9 14 4 9l5-5M4 9h11a5 5 0 0 1 0 10h-1" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
             </button>`
          : `<button class="icon-btn ok" data-act="abgeholt" title="Als abgeholt markieren">
               <svg viewBox="0 0 24 24" fill="none"><path d="M5 13l4 4L19 7" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
             </button>
             <button class="icon-btn del" data-act="loeschen" title="Löschen">
               <svg viewBox="0 0 24 24" fill="none"><path d="M5 7h14M9 7V5h6v2m-1 0v12m-4-12v12M6 7l1 13h10l1-13" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
             </button>`;
        return `<div class="row${isGemeldet ? ' gemeldet' : ''}" data-id="${it.id}">
          ${thumb}
          <div class="row-main">
            <span class="tag" style="background:color-mix(in srgb,${col} 14%,#fff);color:${col}">
              ${svgIcon(it.category, 'ico')}${esc(catLabel(it.category))}</span>
            ${note}
            ${claimedInfo}
            <div class="row-date">${relDate(it.created_at)}</div>
          </div>
          <div class="row-actions">${actions}</div>
        </div>`;
      }).join('');
    } catch (e) {
      itemsEl.innerHTML = simpleEmpty('Verbindung unterbrochen.');
    }
  }

  async function loadRequests() {
    try {
      const reqs = await (await fetch('/api/requests')).json();
      if (!reqs.length) {
        reqEl.innerHTML = simpleEmpty('Keine offenen Suchanzeigen.');
        return;
      }
      reqEl.innerHTML = reqs.map(r => {
        const col = r.category ? catColor(r.category) : '#64748B';
        const meta = [];
        if (r.category) meta.push(esc(catLabel(r.category)));
        if (r.contact) meta.push(esc(r.contact));
        meta.push(relDate(r.created_at));
        return `<div class="row" data-id="${r.id}" data-kind="request">
          <div class="row-thumb noimg" style="color:${col};background:color-mix(in srgb,${col} 12%,#fff)">
            ${svgIcon(r.category || 'sonstiges')}</div>
          <div class="row-main">
            <div class="row-note" style="white-space:normal;color:var(--ink)">${esc(r.text)}</div>
            <div class="row-date">${meta.join(' · ')}</div>
          </div>
          <div class="row-actions">
            <button class="icon-btn ok" data-act="erledigt" title="Erledigt – gefunden">
              <svg viewBox="0 0 24 24" fill="none"><path d="M5 13l4 4L19 7" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </button>
            <button class="icon-btn del" data-act="loeschen-req" title="Löschen">
              <svg viewBox="0 0 24 24" fill="none"><path d="M5 7h14M9 7V5h6v2m-1 0v12m-4-12v12M6 7l1 13h10l1-13" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </button>
          </div>
        </div>`;
      }).join('');
    } catch (e) {
      reqEl.innerHTML = simpleEmpty('Verbindung unterbrochen.');
    }
  }

  function simpleEmpty(text) {
    return `<div class="empty" style="padding:34px 20px"><p>${text}</p></div>`;
  }

  /* ---- Aktionen (Event-Delegation) ---- */
  document.addEventListener('click', async (e) => {
    const btn = e.target.closest('[data-act]');
    if (!btn) return;
    const row = btn.closest('.row');
    const id = row.dataset.id;
    const act = btn.dataset.act;
    const headers = { 'X-Team-Key': TEAM_KEY };

    try {
      if (act === 'abgeholt') {
        await fetch(`/api/items/${id}/abgeholt`, { method: 'POST', headers });
        row.style.opacity = '0';
        setTimeout(loadItems, 200);
        toast('Als abgeholt markiert', 'ok');
      } else if (act === 'loeschen') {
        if (!confirm('Dieses Fundstück endgültig löschen?')) return;
        await fetch(`/api/items/${id}`, { method: 'DELETE', headers });
        row.style.opacity = '0';
        setTimeout(loadItems, 200);
        toast('Gelöscht', 'ok');
      } else if (act === 'zurueck') {
        await fetch(`/api/items/${id}/zurueck`, { method: 'POST', headers });
        row.style.opacity = '0';
        setTimeout(loadItems, 200);
        toast('Abholmeldung zurückgesetzt', 'ok');
      } else if (act === 'erledigt') {
        await fetch(`/api/requests/${id}/erledigt`, { method: 'POST', headers });
        row.style.opacity = '0';
        setTimeout(loadRequests, 200);
        toast('Suchanzeige erledigt', 'ok');
      } else if (act === 'loeschen-req') {
        if (!confirm('Diese Suchanzeige löschen?')) return;
        await fetch(`/api/requests/${id}`, { method: 'DELETE', headers });
        row.style.opacity = '0';
        setTimeout(loadRequests, 200);
        toast('Gelöscht', 'ok');
      }
    } catch (err) {
      toast('Aktion fehlgeschlagen.');
    }
  });

  /* ---- Fundkiste komplett zuruecksetzen ---- */
  document.getElementById('reset-all').addEventListener('click', async (e) => {
    const word = prompt(
      'Das löscht ALLE Fundstücke, Fotos und Suchanzeigen unwiderruflich.\n' +
      'Zum Bestätigen "LEEREN" eingeben:'
    );
    if (word === null) return;
    if (word.trim().toUpperCase() !== 'LEEREN') {
      toast('Abgebrochen – nicht bestätigt.');
      return;
    }
    const btn = e.currentTarget;
    btn.disabled = true; btn.textContent = 'Wird zurückgesetzt …';
    try {
      const res = await fetch('/api/reset', { method: 'POST', headers: { 'X-Team-Key': TEAM_KEY } });
      if (!res.ok) throw new Error();
      await Promise.all([loadItems(), loadRequests()]);
      toast('Fundkiste wurde zurückgesetzt', 'ok');
    } catch (err) {
      toast('Zurücksetzen fehlgeschlagen.');
    } finally {
      btn.disabled = false; btn.textContent = 'Fundkiste komplett zurücksetzen';
    }
  });

  /* ---- Start ---- */
  loadItems();
  loadRequests();
})();
