<?php
defined('WURZEL') || exit;
$csrf = '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
$ordner = basename((string) daten_ordner());
try {
    $team = '?team=' . rawurlencode(team_key());
} catch (SpeicherFehler $e) {
    $team = null;
}
kopf('Verwaltung · Fundkiste', ['verwaltung.css']);
?>
<main class="v-seite">
  <div class="v-kopf">
    <?= marke($config, 'Verwaltung') ?>
    <form method="post" action="?verwaltung"><?= $csrf ?><button class="btn btn-ghost btn-sm" name="aktion" value="abmelden">Abmelden</button></form>
  </div>
  <?php if ($meldung): ?><div class="v-meldung v-<?= h($meldung['art']) ?>" role="alert"><?= h($meldung['text']) ?></div><?php endif ?>

  <section class="v-kasten" data-probe="<?= h("$ordner/probe.txt") ?>">
    <h2><?= $probleme ? 'Bitte ansehen' : 'Alles in Ordnung' ?></h2>
    <ul class="v-punkte">
      <?php foreach ($probleme as $p): ?>
      <li class="<?= $p['pflicht'] ? 'nein' : 'hinweis' ?>"><strong><?= h($p['titel']) ?></strong><p><?= h($p['hilfe']) ?></p></li>
      <?php endforeach ?>
      <li class="hinweis" data-probe-meldung hidden><strong>Der Datenordner ist von außen lesbar</strong>
        <p>Die Daten sind weiterhin durch den zufälligen Ordnernamen geschützt. Bitte dem Kundendienst des Hosters schreiben:
        „Der Ordner <?= h($ordner) ?> soll aus dem Internet nicht abrufbar sein.“</p></li>
    </ul>
    <p class="v-text">Letzte Sicherung: <?= h(vor_tagen($config['letzte_sicherung'])) ?></p>
  </section>

  <section class="v-kasten">
    <h2>Team-Zugang</h2>
    <p class="v-text">Über diesen QR-Code legen Lehrkräfte Fundstücke an. Ist er in falsche Hände geraten, einfach einen neuen Team-Link erzeugen.</p>
    <div class="v-knoepfe">
      <?php if ($team): ?>
      <a class="btn btn-accent" href="<?= h($team) ?>&amp;qr">QR-Code drucken</a>
      <a class="btn btn-ghost" href="<?= h($team) ?>">Teamseite öffnen</a>
      <?php endif ?>
      <form method="post" action="?verwaltung" data-frage="Der alte QR-Code funktioniert dann nicht mehr und muss neu gedruckt werden. Neuen Team-Link erzeugen?">
        <?= $csrf ?><input type="hidden" name="aktion" value="neuer_link"><button class="btn btn-ghost">Neuen Team-Link erzeugen</button>
      </form>
    </div>
  </section>

  <form class="v-kasten" method="post" action="?verwaltung" enctype="multipart/form-data">
    <h2>Einstellungen</h2>
    <?= $csrf ?><input type="hidden" name="aktion" value="einstellungen">
    <div class="field">
      <label for="schule">Name der Schule</label>
      <input class="input" type="text" id="schule" name="schule" maxlength="100" required value="<?= h($config['schule']) ?>">
    </div>
    <div class="field">
      <label for="logo">Logo <span class="opt">(JPG oder PNG)</span></label>
      <?php if ($config['logo']): ?>
      <img class="v-logo" src="index.php?logo=<?= (int) $config['logo'] ?>" alt="Jetziges Logo">
      <label class="v-haken"><input type="checkbox" name="logo_entfernen" value="1"> Logo entfernen</label>
      <?php endif ?>
      <input class="input" type="file" id="logo" name="logo" accept="image/*">
    </div>
    <div class="field">
      <label for="aufbewahrung">Einträge automatisch löschen nach</label>
      <select class="input" id="aufbewahrung" name="aufbewahrung"><?= fristen_auswahl((int) $config['aufbewahrung']) ?></select>
    </div>
    <div class="field">
      <label for="abholung">Wo und wann abholen? <span class="opt">(sehen alle Eltern)</span></label>
      <input class="input" type="text" id="abholung" name="abholung" maxlength="200" placeholder="z. B. Sekretariat, 8 bis 12 Uhr" value="<?= h($config['abholung'] ?? '') ?>">
    </div>
    <?php foreach (['impressum' => 'Link zum Impressum', 'datenschutz' => 'Link zur Datenschutzerklärung'] as $feld => $name): ?>
    <div class="field">
      <label for="<?= $feld ?>"><?= $name ?> <span class="opt">(meist auf der Schulhomepage)</span></label>
      <input class="input" type="text" inputmode="url" id="<?= $feld ?>" name="<?= $feld ?>" maxlength="500" placeholder="https://www.eure-schule.de/<?= $feld ?>" value="<?= h($config[$feld] ?? '') ?>">
    </div>
    <?php endforeach ?>
    <button class="btn btn-primary">Speichern</button>
  </form>

  <section class="v-kasten">
    <h2>Sicherung</h2>
    <p class="v-text">Eine Sicherung enthält alle Fundstücke, Fotos, Suchanzeigen und den Team-Zugang. Am besten einmal im Monat herunterladen und auf dem Schulrechner ablegen.</p>
    <form method="post" action="?verwaltung"><?= $csrf ?><button class="btn btn-primary" name="aktion" value="sicherung">Sicherung herunterladen</button></form>

    <h3>Sicherung einspielen</h3>
    <p class="v-text">Ersetzt alles, was jetzt in der Fundkiste steht. Der jetzige Stand wird vorher automatisch aufgehoben.</p>
    <?php if (ftp_datei('wiederherstellen.zip')): ?>
    <form method="post" action="?verwaltung" data-frage="Alle jetzigen Einträge werden durch die Sicherung ersetzt. Fortfahren?">
      <?= $csrf ?><input type="hidden" name="aktion" value="einspielen_ftp">
      <p class="v-text">Per FTP hochgeladene Datei wiederherstellen.zip gefunden.</p>
      <button class="btn btn-ghost" data-warten="Wird eingespielt …">Diese Datei einspielen</button>
    </form>
    <?php endif ?>
    <form method="post" action="?verwaltung" enctype="multipart/form-data" data-frage="Alle jetzigen Einträge werden durch die Sicherung ersetzt. Fortfahren?">
      <?= $csrf ?><input type="hidden" name="aktion" value="einspielen">
      <div class="field"><label for="sicherung">Sicherungsdatei (ZIP)</label>
        <input class="input" type="file" id="sicherung" name="sicherung" accept=".zip" required></div>
      <button class="btn btn-ghost" data-warten="Wird eingespielt …">Einspielen</button>
    </form>
    <p class="v-text">Über <?= upload_grenze_mb() ?> MB: <?= h(grosse_sicherung_text()) ?></p>
    <?php if ($staende = fruehere_staende()): ?>
    <h3>Doch die falsche Datei eingespielt?</h3>
    <p class="v-text">Den Stand davor herunterladen und dann oben wieder einspielen. Frühere Stände werden nach 30 Tagen gelöscht.</p>
    <?php foreach ($staende as $stand): ?>
    <form class="v-stand" method="post" action="?verwaltung"><?= $csrf ?><input type="hidden" name="datei" value="<?= h(basename($stand)) ?>">
      <button class="btn btn-ghost btn-sm" name="aktion" value="vorherige_sicherung">Stand vom <?= date('d.m.Y, H:i', (int) filemtime($stand)) ?> Uhr herunterladen</button></form>
    <?php endforeach ?>
    <?php endif ?>
  </section>

  <form class="v-kasten" method="post" action="?verwaltung">
    <h2>Passwort ändern</h2>
    <?= $csrf ?><input type="hidden" name="aktion" value="passwort">
    <div class="field"><label for="bisher">Bisheriges Passwort</label>
      <input class="input" type="password" id="bisher" name="bisher" required autocomplete="current-password"></div>
    <div class="field"><label for="passwort">Neues Passwort <span class="opt">(mindestens 10 Zeichen)</span></label>
      <input class="input" type="password" id="passwort" name="passwort" minlength="10" required autocomplete="new-password"></div>
    <div class="field"><label for="passwort2">Neues Passwort wiederholen</label>
      <input class="input" type="password" id="passwort2" name="passwort2" minlength="10" required autocomplete="new-password"></div>
    <label class="v-haken"><input type="checkbox" data-zeige-passwort> Passwort anzeigen</label>
    <button class="btn btn-ghost">Passwort ändern</button>
  </form>
</main>
<?php fuss(['verwaltung.js']);
