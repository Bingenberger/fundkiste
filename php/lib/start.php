<?php
// Verteilt jede Anfrage: Einrichtung, API, Fotos, Team, Verwaltung oder Elternseite.
declare(strict_types=1);

function starten(): void
{
    wenn_erlaubt('ini_set', 'display_errors', '0');
    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');     // der Team-Schluessel steht in der Adresse
    header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; "
        . "object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
    header('Cache-Control: no-store');
    $api = isset($_GET['r']);
    try {
        verteilen($api);
    } catch (Throwable $e) {
        if (!$e instanceof SpeicherFehler) {
            error_log('Fundkiste: ' . $e);
        }
        $text = $e instanceof SpeicherFehler ? $e->getMessage()
            : 'Unerwarteter Fehler. Bitte die Seite neu laden. Bleibt der Fehler, steht Genaueres im Fehlerprotokoll beim Hoster.';
        $api ? json_antwort(['error' => $text], 500) : meldung_seite(500, 'Das hat nicht geklappt', $text);
    }
}

function verteilen(bool $api): void
{
    if (daten_ordner() === null) {
        $api ? json_antwort(['error' => 'Die Fundkiste ist noch nicht eingerichtet.'], 503)
            : einrichtung();
    }
    if (isset($_GET['verwaltung'])) {
        verwaltung();       // auch dann erreichbar, wenn mit den Daten etwas nicht stimmt
    }
    aufraeumen_wenn_faellig();
    if ($api) {
        $methode = (string) $_SERVER['REQUEST_METHOD'];
        // Manche Hoster sperren DELETE; der Browserteil schickt es deshalb als POST mit Kopfzeile.
        if ($methode === 'POST' && ($_SERVER['HTTP_X_METHODE'] ?? '') === 'DELETE') {
            $methode = 'DELETE';
        }
        api($methode, abfrage('r'));
    }
    if (isset($_GET['foto'])) {
        foto_ausliefern(abfrage('foto'));
    }
    if (isset($_GET['logo'])) {
        logo_ausliefern();
    }
    if (isset($_GET['alt'])) {
        // /team/SCHLUESSEL der Python-Version (siehe .htaccess)
        header('Location: ' . rtrim(dirname((string) $_SERVER['SCRIPT_NAME']), '/') . '/?team=' . rawurlencode(abfrage('alt')), true, 302);
        exit;
    }
    if (isset($_GET['team'])) {
        if (!ist_team(abfrage('team'))) {
            nicht_gefunden();
        }
        seite(isset($_GET['qr']) ? 'qr' : 'team');
    }
    seite('eltern');
}

/** Wert aus der Adresse; Listen (?x[]=) zaehlen als leer. */
function abfrage(string $name): string
{
    return is_string($_GET[$name] ?? null) ? $_GET[$name] : '';
}
