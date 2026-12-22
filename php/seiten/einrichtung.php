<?php
defined('WURZEL') || exit;
$bereit = !array_filter($punkte, static fn (array $p): bool => $p['pflicht'] && !$p['ok']);
$frist = text($_POST, 'aufbewahrung', 5);
kopf('Fundkiste einrichten', ['verwaltung.css']);
?>
<main class="v-seite">
  <?= marke([], 'Einrichtung') ?>
  <?php if ($fehler !== null): ?><div class="v-meldung v-fehler" role="alert"><?= h($fehler) ?></div><?php endif ?>

  <section class="v-kasten">
    <h2><?= $bereit ? 'Dieser Webspace ist geeignet' : 'Hier fehlt noch etwas' ?></h2>
    <ul class="v-punkte">
      <?php foreach ($punkte as $p): ?>
      <li class="<?= $p['ok'] ? 'ok' : ($p['pflicht'] ? 'nein' : 'hinweis') ?>">
        <strong><?= h($p['titel']) ?></strong>
        <?php if (!$p['ok']): ?><p><?= h($p['hilfe']) ?></p><?php endif ?>
      </li>
      <?php endforeach ?>
    </ul>
    <?php if (!$bereit): ?><a class="btn btn-primary btn-block" href="./">Noch einmal prüfen</a><?php endif ?>
  </section>

  <?php if ($bereit): ?>
  <form class="v-kasten" method="post" action="./" enctype="multipart/form-data">
    <h2>Angaben zur Schule</h2>
    <input type="hidden" name="aktion" value="einrichten">
    <div class="field">
      <label for="schule">Name der Schule</label>
      <input class="input" type="text" id="schule" name="schule" maxlength="100" required value="<?= h(text($_POST, 'schule', 100)) ?>">
    </div>
    <div class="field">
      <label for="logo">Logo <span class="opt">(optional, JPG oder PNG)</span></label>
      <input class="input" type="file" id="logo" name="logo" accept="image/*">
    </div>
    <div class="field">
      <label for="aufbewahrung">Einträge automatisch löschen nach</label>
      <select class="input" id="aufbewahrung" name="aufbewahrung"><?= fristen_auswahl($frist === '' ? 60 : (int) $frist) ?></select>
    </div>
    <h2>Passwort für die Verwaltung</h2>
    <p class="v-text">Damit lassen sich später Einstellungen ändern und Sicherungen herunterladen. Lehrkräfte brauchen es nicht. Bitte aufschreiben und sicher ablegen.</p>
    <div class="field">
      <label for="passwort">Passwort <span class="opt">(mindestens 10 Zeichen)</span></label>
      <input class="input" type="password" id="passwort" name="passwort" minlength="10" required autocomplete="new-password">
    </div>
    <div class="field">
      <label for="passwort2">Passwort wiederholen</label>
      <input class="input" type="password" id="passwort2" name="passwort2" minlength="10" required autocomplete="new-password">
    </div>
    <label class="v-haken"><input type="checkbox" data-zeige-passwort> Passwort anzeigen</label>
    <details class="v-details">
      <summary>Ich habe schon eine Sicherung und ziehe um</summary>
      <p class="v-text">Die Sicherungsdatei (ZIP) der bisherigen Fundkiste auswählen. Einträge, Fotos und Team-Zugang werden übernommen.</p>
      <input class="input" type="file" name="sicherung" accept=".zip" aria-label="Sicherungsdatei">
    </details>
    <button class="btn btn-primary btn-block" data-warten="Wird eingerichtet …">Fundkiste einrichten</button>
  </form>
  <?php endif ?>
</main>
<?php fuss(['verwaltung.js']);
