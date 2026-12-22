<?php
// Anmeldung an der Verwaltung: Sitzung, Schutz vor untergeschobenen Formularen, Sperre, vergessenes Passwort.
declare(strict_types=1);

const FEHLVERSUCHE = 5;
const SPERRE_SEKUNDEN = 900;

function sitzung_starten(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    // Eigener Ordner: Der gemeinsame Sitzungsordner mancher Hoster ist fuer andere Kunden lesbar.
    $ordner = daten_ordner() . '/sitzungen';
    is_dir($ordner) || mkdir($ordner, 0700);
    session_save_path($ordner);
    session_name('fundkiste');
    session_cache_limiter('');
    wenn_erlaubt('ini_set', 'session.use_strict_mode', '1');
    wenn_erlaubt('ini_set', 'session.gc_maxlifetime', '7200');
    wenn_erlaubt('ini_set', 'session.gc_probability', '1');
    wenn_erlaubt('ini_set', 'session.gc_divisor', '50');
    session_set_cookie_params([
        'path' => rtrim(dirname((string) $_SERVER['SCRIPT_NAME']), '/') . '/',
        'secure' => ist_https(), 'httponly' => true, 'samesite' => 'Strict',
    ]);
    session_start();
}

function als_angemeldet_merken(): void
{
    sitzung_starten();
    session_regenerate_id(true);
    $_SESSION['anmeldung'] = config()['passwort_hash'];     // ein neues Passwort beendet alle anderen Sitzungen
}

function angemeldet(): bool
{
    $hash = (string) (config()['passwort_hash'] ?? '');
    return $hash !== '' && hash_equals($hash, (string) ($_SESSION['anmeldung'] ?? ''));
}

function csrf_token(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
}

function csrf_pruefen(): void
{
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals(csrf_token(), $_POST['csrf'])) {
        meldung_seite(403, 'Die Anmeldung ist abgelaufen', 'Bitte die Verwaltung neu öffnen und den Schritt wiederholen.');
    }
}

/** Prueft das Passwort; nach 5 Fehlversuchen ist die Internetadresse 15 Minuten gesperrt (EingabeFehler). */
function anmelden(string $passwort): bool
{
    $datei = fopen(daten_ordner() . '/sperre.json', 'c+');
    flock($datei, LOCK_EX);
    $jetzt = time();
    $sperren = json_decode((string) stream_get_contents($datei), true) ?: [];
    $sperren = array_filter($sperren, static fn (array $s): bool => $s['bis'] > $jetzt || $s['zuletzt'] > $jetzt - SPERRE_SEKUNDEN);
    $ip = hash('sha256', daten_ordner() . ($_SERVER['REMOTE_ADDR'] ?? ''));
    $eintrag = $sperren[$ip] ?? ['n' => 0, 'bis' => 0, 'zuletzt' => 0];
    if ($eintrag['bis'] > $jetzt) {
        throw new EingabeFehler('Zu viele Fehlversuche. Bitte in 15 Minuten noch einmal versuchen.');
    }
    $richtig = password_verify(trim($passwort), (string) (config()['passwort_hash'] ?? ''));
    if ($richtig) {
        unset($sperren[$ip]);
    } else {
        $n = $eintrag['n'] + 1;
        $sperren[$ip] = ['n' => $n % FEHLVERSUCHE, 'bis' => $n >= FEHLVERSUCHE ? $jetzt + SPERRE_SEKUNDEN : 0, 'zuletzt' => $jetzt];
    }
    ftruncate($datei, 0);
    rewind($datei);
    fwrite($datei, (string) json_encode($sperren));
    fclose($datei);
    if ($richtig) {
        als_angemeldet_merken();
    }
    return $richtig;
}

function passwort_setzen(string $passwort): void
{
    config_speichern(['passwort_hash' => password_hash($passwort, PASSWORD_DEFAULT)] + config());
}

/**
 * Ordner, in den der FTP-Benutzer Dateien legen kann. Laeuft PHP unter einem anderen Benutzer als FTP,
 * ist der Datenordner fuer FTP gesperrt; dann zaehlt der Hauptordner der Fundkiste.
 */
function ftp_ordner(): string
{
    $daten = (string) daten_ordner();
    return @fileowner(WURZEL . '/index.php') === @fileowner($daten) ? $daten : WURZEL;
}

/** Fuer Anleitungen: wohin die Datei gehoert. */
function ftp_ordner_text(): string
{
    return ftp_ordner() === WURZEL ? 'in den Ordner der Fundkiste (dort, wo index.php liegt)'
        : 'in den Ordner der Fundkiste und dort in den Unterordner, dessen Name mit „daten-“ beginnt';
}

/** Per FTP abgelegte Datei; Windows versteckt Endungen, daher gilt auch die doppelte ("x.txt.txt"). */
function ftp_datei(string $name): ?string
{
    foreach ([$name, $name . '.' . pathinfo($name, PATHINFO_EXTENSION)] as $kandidat) {
        $pfad = ftp_ordner() . "/$kandidat";
        if (is_file($pfad)) {
            return $pfad;
        }
    }
    return null;
}

/** Uebernimmt das Passwort aus passwort-vergessen.txt. @return ?array{art: string, text: string} Meldung */
function vergessenes_passwort_uebernehmen(): ?array
{
    $pfad = ftp_datei('passwort-vergessen.txt');
    if ($pfad === null) {
        return null;
    }
    $passwort = trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) @file_get_contents($pfad)));
    if (!passwort_lang_genug($passwort)) {
        return ['art' => 'fehler', 'text' => 'Das Passwort in passwort-vergessen.txt braucht mindestens ' . MIN_PASSWORT
            . ' Zeichen in einer Zeile. Am besten nur Buchstaben ohne Umlaute und Ziffern verwenden.'];
    }
    if (!@unlink($pfad)) {
        return ['art' => 'fehler', 'text' => 'passwort-vergessen.txt lässt sich nicht löschen, daher wurde das Passwort nicht übernommen. '
            . 'Bitte im FTP-Programm dem Ordner der Fundkiste die Dateirechte 775 geben und diese Seite neu laden.'];
    }
    passwort_setzen($passwort);
    @unlink(daten_ordner() . '/sperre.json');
    return ['art' => 'gut', 'text' => 'Das neue Passwort gilt ab sofort. Bitte damit anmelden.'];
}
