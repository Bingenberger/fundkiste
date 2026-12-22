<?php
// Laedt alle Bausteine. Alle Dateien in lib/ enthalten nur Funktionen und tun beim direkten Aufruf nichts.
declare(strict_types=1);

define('WURZEL', dirname(__DIR__));

foreach (['speicher'] as $baustein) {
    require_once __DIR__ . "/$baustein.php";
}
