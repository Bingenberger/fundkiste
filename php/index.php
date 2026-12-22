<?php
// Einstieg. Diese Datei bleibt absichtlich in einfachem PHP, damit auch veraltete
// PHP-Versionen eine verstaendliche Meldung statt einer weissen Seite zeigen.
if (PHP_VERSION_ID < 80100) {
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="de"><meta charset="utf-8"><title>Fundkiste</title>'
        . '<body style="font-family:sans-serif;max-width:34em;margin:3em auto;padding:0 1em;line-height:1.5">'
        . '<h1>PHP ist zu alt</h1><p>Auf diesem Webspace l&auml;uft PHP ' . PHP_VERSION
        . '. Die Fundkiste braucht mindestens PHP 8.1.</p>'
        . '<p><strong>So geht es weiter:</strong> Im Kundenmen&uuml; des Hosters gibt es meist einen Punkt '
        . '&bdquo;PHP-Version&ldquo;. Dort 8.1 oder h&ouml;her ausw&auml;hlen und diese Seite neu laden. '
        . 'Findet sich der Punkt nicht, hilft der Kundendienst des Hosters.</p>';
    exit;
}
require __DIR__ . '/lib/alles.php';
starten();
