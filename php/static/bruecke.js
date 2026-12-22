/* Verbindet den gemeinsamen Browserteil (eltern.js, team.js) mit der PHP-Version:
   /api/... wird zu index.php?r=/api/..., passend auch im Unterordner. */
(function () {
  const original = window.fetch.bind(window);
  const teamKey = document.body.dataset.teamKey;

  window.fetch = async function (adresse, optionen) {
    if (typeof adresse !== 'string' || !adresse.startsWith('/api/')) return original(adresse, optionen);
    const o = Object.assign({}, optionen);
    o.headers = Object.assign({}, o.headers);
    if (teamKey) o.headers['X-Team-Key'] = teamKey;
    if (o.method === 'DELETE') {           // manche Hoster sperren DELETE
      o.method = 'POST';
      o.headers['X-Methode'] = 'DELETE';
    }
    const antwort = await original('index.php?r=' + adresse, o);
    if (!antwort.ok && antwort.status !== 409) {
      // Genaue Ursache nach der allgemeinen Meldung des Browserteils zeigen
      antwort.clone().json().then(d => setTimeout(() => toast(d.error), 60)).catch(() => {});
    }
    return antwort;
  };
})();
