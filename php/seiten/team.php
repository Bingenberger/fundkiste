<?php
defined('WURZEL') || exit;
$config = config();
kopf('Team · Fundkiste · ' . $config['schule'], [], kategorien_attribut() . ' data-team-key="' . h(team_key()) . '"');
?>
  <header class="topbar">
    <div class="topbar-inner" style="padding-bottom:14px">
      <?= marke($config, 'Team') ?>
    </div>
  </header>

  <main>
    <div class="team-hero">
      <h2>Etwas gefunden?</h2>
      <p>Foto machen, Kategorie wählen, fertig. Eltern sehen es sofort.</p>
      <button class="btn btn-accent" id="open-add">
        <svg viewBox="0 0 24 24" fill="none"><path d="M12 5v14M5 12h14" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg>
        Neues Fundstück
      </button>
    </div>

    <div class="section-head">
      <h2>In der Kiste</h2>
      <a class="team-link" href="?team=<?= h(rawurlencode(team_key())) ?>&amp;qr">
        <svg viewBox="0 0 24 24" fill="none"><rect x="3" y="3" width="7" height="7" rx="1.5" stroke="currentColor" stroke-width="1.7"/><rect x="14" y="3" width="7" height="7" rx="1.5" stroke="currentColor" stroke-width="1.7"/><rect x="3" y="14" width="7" height="7" rx="1.5" stroke="currentColor" stroke-width="1.7"/><path d="M14 14h3v3m4 0v4m-7 0h3" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
        QR-Code
      </a>
    </div>
    <div id="team-items"><div class="loading">Wird geladen …</div></div>

    <div class="section-head">
      <h2>Suchanzeigen</h2>
      <span class="hint">von Eltern</span>
    </div>
    <div id="team-requests"><div class="loading">Wird geladen …</div></div>

    <div class="section-head" style="margin-top:38px">
      <h2>Gefahrenzone</h2>
    </div>
    <div class="card" style="padding:16px 16px 18px">
      <p style="margin:0 0 12px;font-size:.88rem;color:var(--ink-soft)">
        Löscht <strong>alle</strong> Fundstücke (inkl. Fotos) und Suchanzeigen unwiderruflich.
        Für den Schuljahresstart o. ä.
      </p>
      <button class="btn btn-danger btn-block" id="reset-all">Fundkiste komplett zurücksetzen</button>
    </div>
  </main>

  <!-- Sheet: Fundstück aufnehmen -->
  <div class="scrim" id="scrim" hidden></div>
  <div class="sheet" id="sheet-add" hidden role="dialog" aria-modal="true" aria-labelledby="add-title">
    <div class="sheet-handle"></div>
    <h2 id="add-title">Neues Fundstück</h2>
    <p class="sub">Ein Foto hilft Eltern beim Wiedererkennen.</p>

    <div class="field">
      <label>Foto</label>
      <label class="photo-pick" id="photo-pick" for="photo-input">
        <input type="file" id="photo-input" accept="image/*" capture="environment" hidden>
        <span id="photo-content">
          <svg viewBox="0 0 24 24" fill="none"><path d="M4 8h3l1.5-2h7L17 8h3a1 1 0 0 1 1 1v9a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V9a1 1 0 0 1 1-1Z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><circle cx="12" cy="13" r="3.2" stroke="currentColor" stroke-width="1.7"/></svg>
          <div class="ptxt">Foto aufnehmen</div>
          <div class="phint">Kamera öffnen oder Bild wählen</div>
        </span>
      </label>
    </div>

    <div class="field">
      <label>Was ist es?</label>
      <div class="cat-grid" id="add-cats"></div>
    </div>

    <div class="field">
      <label for="add-note">Notiz <span class="opt">(optional)</span></label>
      <input class="input" id="add-note" maxlength="500"
        placeholder="z. B. Fundort Turnhalle, Größe 140, Name „Jonas"">
    </div>

    <button class="btn btn-primary btn-block" id="add-submit">In die Fundkiste legen</button>
  </div>
<?php fuss(['icons.js', 'bruecke.js', 'team.js']);
