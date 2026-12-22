<?php
defined('WURZEL') || exit;
$team = '?team=' . rawurlencode(team_key());
kopf('QR-Code · Team-Zugang', ['verwaltung.css']);
?>
<div class="qr-page">
  <div class="v-mitte"><?= marke(config(), 'Team') ?></div>
  <div class="qr-card">
    <div class="v-qr" data-qr="<?= h($team) ?>"></div>
    <p style="font-family:var(--ff-display);font-size:1.05rem;margin-top:16px">Team-Zugang</p>
    <div class="qr-url" data-adresse="<?= h($team) ?>"></div>
  </div>
  <div class="note-box qr-print-hide">
    <strong>Diesen QR-Code geheim halten.</strong> Wer ihn scannt, kann Fundstücke
    anlegen und löschen. Am besten ausdrucken und nur im Lehrerzimmer, Sekretariat
    oder beim Hausmeister aufhängen – nicht für Eltern sichtbar.
  </div>
  <div class="v-knoepfe v-mitte qr-print-hide">
    <button class="btn btn-primary" type="button" data-drucken>Ausdrucken</button>
    <a class="btn btn-ghost" href="<?= h($team) ?>">Zur Teamseite</a>
  </div>
</div>
<?php fuss(['qrcode.js', 'verwaltung.js']);
