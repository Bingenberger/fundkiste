/* Kleine Helfer fuer Einrichtung, Verwaltung und QR-Seite */
(function () {
  // Vollstaendige Adressen entstehen im Browser: So stimmen Domain, https und Unterordner immer.
  const adresse = teil => new URL(teil, new URL('./', location.href)).href;
  const alle = (auswahl, tun) => document.querySelectorAll(auswahl).forEach(tun);

  alle('[data-adresse]', el => { el.textContent = adresse(el.dataset.adresse); });

  alle('[data-qr]', el => {
    const qr = qrcode(0, 'M');
    qr.addData(adresse(el.dataset.qr));
    qr.make();
    el.innerHTML = qr.createSvgTag({ cellSize: 8, margin: 16, scalable: true, alt: 'QR-Code' });
  });

  alle('[data-drucken]', el => el.addEventListener('click', () => window.print()));

  alle('[data-kopieren]', el => el.addEventListener('click', async () => {
    const text = adresse(el.dataset.kopieren);
    try {
      await navigator.clipboard.writeText(text);
      el.textContent = 'Kopiert ✓';
    } catch (e) {
      prompt('Adresse zum Kopieren:', text);
    }
  }));

  alle('[data-zeige-passwort]', el => el.addEventListener('change', () => {
    el.closest('form').querySelectorAll('input[name^="passwort"]').forEach(p => { p.type = el.checked ? 'text' : 'password'; });
  }));

  // Prueft wie ein Fremder von aussen, ob der Datenordner geschuetzt ist
  alle('[data-probe]', async el => {
    try {
      const r = await fetch(el.dataset.probe, { credentials: 'omit', cache: 'no-store' });
      if (r.ok && (await r.text()).trim() === 'lesbar') {
        el.querySelector('[data-probe-meldung]').hidden = false;
        el.querySelector('h2').textContent = 'Bitte ansehen';
      }
    } catch (e) { /* nicht erreichbar ist genau richtig */ }
  });

  alle('form', form => form.addEventListener('submit', e => {
    if (form.dataset.frage && !confirm(form.dataset.frage)) { e.preventDefault(); return; }
    const knopf = form.querySelector('[data-warten]');
    if (knopf) { knopf.disabled = true; knopf.textContent = knopf.dataset.warten; }
  }));
})();
