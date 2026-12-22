<?php
defined('WURZEL') || exit;
$config = config();
$abholung = ($config['abholung'] ?? '') === '' ? ''
    : '<p class="abholhinweis"><strong>Abholung:</strong> ' . h($config['abholung']) . '</p>';
$links = array_filter(['Impressum' => $config['impressum'] ?? '', 'Datenschutz' => $config['datenschutz'] ?? '']);
kopf('Fundkiste · ' . $config['schule'], [], kategorien_attribut(), true);
?>
  <header class="topbar">
    <div class="topbar-inner">
      <?= marke($config) ?>
      <div class="tabs" role="tablist">
        <button class="tab" role="tab" aria-selected="true" data-view="funde">
          Fundstücke <span class="count" id="count-funde">0</span>
        </button>
        <button class="tab" role="tab" aria-selected="false" data-view="suche">
          Suchanzeigen <span class="count" id="count-suche">0</span>
        </button>
      </div>
    </div>
    <div class="filters" id="filters" aria-label="Nach Kategorie filtern"></div>
  </header>

  <main>
    <?= $abholung ?>
    <section class="view" id="view-funde">
      <div id="funde-list"><div class="loading">Wird geladen …</div></div>
    </section>
    <section class="view" id="view-suche" hidden>
      <div id="suche-list"><div class="loading">Wird geladen …</div></div>
    </section>
    <?php if ($links): ?>
    <footer class="fusszeile">
      <?php foreach ($links as $name => $adresse): ?><a href="<?= h($adresse) ?>"><?= $name ?></a> <?php endforeach ?>
    </footer>
    <?php endif ?>
  </main>

  <button class="btn btn-accent fab" id="fab-suche" hidden>
    <svg viewBox="0 0 24 24" fill="none"><path d="M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM21 21l-4.3-4.3" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
    Suche aufgeben
  </button>

  <!-- Sheet: Suchanzeige aufgeben -->
  <div class="scrim" id="scrim" hidden></div>
  <div class="sheet" id="sheet-suche" hidden role="dialog" aria-modal="true" aria-labelledby="suche-title">
    <div class="sheet-handle"></div>
    <h2 id="suche-title">Suche aufgeben</h2>
    <p class="sub">Beschreibe, was deinem Kind fehlt. Das Team sieht deine Anzeige.</p>

    <div class="field">
      <label>Was wird gesucht? <span class="opt">– Kategorie (optional)</span></label>
      <div class="cat-pills" id="suche-cats"></div>
    </div>
    <div class="field">
      <label for="suche-text">Beschreibung</label>
      <textarea class="input" id="suche-text" maxlength="500"
        placeholder="z. B. blaue Regenjacke Gr. 128, Name „Mara" im Kragen, zuletzt am Sportplatz"></textarea>
    </div>
    <div class="field">
      <label for="suche-contact">Name / Klasse <span class="opt">(optional, sieht nur das Team)</span></label>
      <input class="input" id="suche-contact" maxlength="120" placeholder="z. B. Familie Köhler, Klasse 2b">
    </div>
    <button class="btn btn-primary btn-block" id="suche-submit">Suche veröffentlichen</button>
  </div>

  <!-- Sheet: Abholmeldung aufgeben -->
  <div class="sheet" id="sheet-claim" hidden role="dialog" aria-modal="true" aria-labelledby="claim-title">
    <div class="sheet-handle"></div>
    <h2 id="claim-title">Abholung melden</h2>
    <p class="sub">Das Team sieht deine Meldung und entfernt den Eintrag nach kurzer Prüfung.</p>
    <?= $abholung ?>
    <div class="field">
      <label for="claim-contact">Name / Klasse <span class="opt">(optional, sieht nur das Team)</span></label>
      <input class="input" id="claim-contact" maxlength="120" placeholder="z. B. Familie Müller, Klasse 3a">
    </div>
    <button class="btn btn-primary btn-block" id="claim-submit">Abholung melden</button>
  </div>
<?php fuss(['icons.js', 'bruecke.js', 'eltern.js']);
