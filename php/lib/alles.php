<?php
// Laedt alle Bausteine. Alle Dateien in lib/ enthalten nur Funktionen und tun beim direkten Aufruf nichts.
declare(strict_types=1);

define('WURZEL', dirname(__DIR__));

/** Ruft eine PHP-Funktion nur auf, wenn der Hoster sie nicht gesperrt hat (gesperrte Funktionen gibt es seit PHP 8 nicht mehr). */
function wenn_erlaubt(string $funktion, mixed ...$werte): void
{
    if (function_exists($funktion)) {
        @$funktion(...$werte);
    }
}

foreach (['speicher', 'fotos', 'ansicht', 'api', 'pruefung', 'einrichtung', 'anmeldung', 'sicherung', 'verwaltung', 'start'] as $baustein) {
    require_once __DIR__ . "/$baustein.php";
}
