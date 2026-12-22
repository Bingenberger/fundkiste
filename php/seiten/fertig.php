<?php
defined('WURZEL') || exit;
$team = '?team=' . rawurlencode(team_key());
kopf('Fundkiste ist fertig', ['verwaltung.css']);
?>
<main class="v-seite">
  <?= marke(config()) ?>
  <div class="v-meldung v-gut" role="status">Fertig! Die Fundkiste ist eingerichtet.</div>

  <?php foreach ($hinweise as $hinweis): ?><div class="v-meldung v-hinweis"><?= h($hinweis) ?></div><?php endforeach ?>

  <section class="v-kasten">
    <h2>1. Für das Team</h2>
    <p class="v-text">Mit diesem QR-Code legen Lehrkräfte Fundstücke an. Bitte nur intern aufhängen, zum Beispiel im Lehrerzimmer.</p>
    <div class="v-qr" data-qr="<?= h($team) ?>"></div>
    <div class="v-knoepfe">
      <a class="btn btn-accent" href="<?= h($team) ?>&amp;qr">QR-Code drucken</a>
      <a class="btn btn-ghost" href="<?= h($team) ?>">Teamseite öffnen</a>
    </div>
  </section>

  <section class="v-kasten">
    <h2>2. Für die Eltern</h2>
    <p class="v-text">Diese Adresse weitergeben, etwa im Elternbrief oder auf der Schulhomepage:</p>
    <div class="qr-url" data-adresse="./"></div>
    <div class="v-knoepfe"><button class="btn btn-ghost" type="button" data-kopieren="./">Adresse kopieren</button></div>
  </section>

  <section class="v-kasten">
    <h2>3. Für später</h2>
    <p class="v-text">Einstellungen, Sicherung und neuer Team-Link stehen in der Verwaltung. Dort bitte auch Abholzeiten, Impressum und Datenschutzerklärung eintragen. Am besten jetzt ein Lesezeichen setzen.</p>
    <div class="qr-url" data-adresse="?verwaltung"></div>
    <div class="v-knoepfe"><a class="btn btn-primary" href="?verwaltung">Zur Verwaltung</a></div>
  </section>
</main>
<?php fuss(['qrcode.js', 'verwaltung.js']);
