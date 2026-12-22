<?php
defined('WURZEL') || exit;
kopf('Verwaltung · Fundkiste', ['verwaltung.css']);
?>
<main class="v-seite">
  <?= marke(config(), 'Verwaltung') ?>
  <?php if ($meldung): ?><div class="v-meldung v-<?= h($meldung['art']) ?>" role="alert"><?= h($meldung['text']) ?></div><?php endif ?>
  <form class="v-kasten" method="post" action="?verwaltung">
    <h2>Anmelden</h2>
    <input type="hidden" name="aktion" value="anmelden">
    <div class="field">
      <label for="passwort">Passwort</label>
      <input class="input" type="password" id="passwort" name="passwort" required autofocus autocomplete="current-password">
    </div>
    <label class="v-haken"><input type="checkbox" data-zeige-passwort> Passwort anzeigen</label>
    <button class="btn btn-primary btn-block">Anmelden</button>
  </form>
  <details class="v-kasten">
    <summary>Passwort vergessen?</summary>
    <ol class="v-schritte">
      <li>Auf dem Computer eine Textdatei mit dem Namen <strong>passwort-vergessen.txt</strong> anlegen. Hinein kommt nur das neue Passwort (mindestens 10 Zeichen).</li>
      <li>Die Datei mit dem FTP-Programm in den Ordner der Fundkiste laden, und zwar in den Unterordner, dessen Name mit <strong>daten-</strong> beginnt.</li>
      <li>Diese Seite neu laden und mit dem neuen Passwort anmelden. Die Datei löscht sich dabei von selbst.</li>
    </ol>
  </details>
</main>
<?php fuss(['verwaltung.js']);
