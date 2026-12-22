<?php
// Erste Einrichtung und gemeinsame Eingabepruefung fuer die Verwaltung.
declare(strict_types=1);

const MIN_PASSWORT = 10;
const FRISTEN = [30 => '30 Tage', 60 => '60 Tage (empfohlen)', 90 => '90 Tage', 180 => 'ein halbes Jahr', 365 => 'ein Jahr', 0 => 'nie löschen'];

/** Eingabe passt nicht; der Text ist fuer Menschen gedacht. */
class EingabeFehler extends RuntimeException
{
}

function einrichtung(): never
{
    $fehler = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            $hinweise = einrichten();
            als_angemeldet_merken();
            seite('fertig', ['hinweise' => $hinweise]);
        } catch (EingabeFehler | BildFehler | SicherungFehler | SpeicherFehler $e) {
            $fehler = $e->getMessage();
        } catch (UploadZuGross) {
            $fehler = upload_zu_gross_text() . ' Falls es an der Sicherung liegt: bitte erst ohne Sicherung einrichten. '
                . 'In der Verwaltung steht dann unter „Sicherung einspielen“, wie es mit großen Dateien geht.';
        }
    }
    seite('einrichtung', ['fehler' => $fehler, 'punkte' => webspace_pruefen()]);
}

/** @return string[] Hinweise zur eingespielten Sicherung */
function einrichten(): array
{
    if (upload_verworfen()) {
        throw new UploadZuGross();
    }
    $config = ['schule' => schulname_eingabe(), 'aufbewahrung' => frist_eingabe()];
    $passwort = passwort_eingabe();
    $logo = upload('logo');
    $logo = $logo === null ? null : logo_als_png($logo);
    $sicherung = upload('sicherung');
    $hinweise = [];
    $ordner = daten_anlegen($config, $passwort);
    if ($sicherung !== null) {
        try {
            $hinweise = sicherung_einspielen($sicherung);
            kopien_loeschen(0);      // war nur die leere neue Fundkiste
        } catch (Throwable $e) {
            db_schliessen();
            ordner_loeschen($ordner);
            throw $e;
        }
    }
    if ($logo !== null) {
        config_speichern(logo_speichern($logo) + config());
    }
    return $hinweise;
}

function upload_zu_gross_text(): string
{
    return 'Die Datei ist zu groß. Dieser Webspace nimmt höchstens ' . upload_grenze_mb() . ' MB an.';
}

function upload_grenze_mb(): int
{
    $grenzen = array_filter([ini_bytes((string) ini_get('upload_max_filesize')), ini_bytes((string) ini_get('post_max_size'))]);
    return max(1, intdiv($grenzen ? min($grenzen) : 0, 1 << 20));
}

function schulname_eingabe(): string
{
    $name = text($_POST, 'schule', 100);
    if ($name === '') {
        throw new EingabeFehler('Bitte den Namen der Schule eintragen.');
    }
    return $name;
}

function frist_eingabe(): int
{
    $frist = text($_POST, 'aufbewahrung', 5);
    if (!ctype_digit($frist) || !isset(FRISTEN[(int) $frist])) {
        throw new EingabeFehler('Bitte auswählen, wie lange Einträge aufbewahrt werden.');
    }
    return (int) $frist;
}

/** Adresse fuer die Fusszeile; leer = kein Link. "www.…" wird ergaenzt, anderes als http(s) abgelehnt. */
function link_eingabe(string $feld, string $name): string
{
    $adresse = text($_POST, $feld, 500);
    if (preg_match('~^[\pL\d-]+(\.[\pL\d-]+)+(/|$)~u', $adresse)) {
        $adresse = "https://$adresse";
    }
    if ($adresse !== '' && !preg_match('~^https?://[^\s/"<>]+\.[^\s"<>]+$~iu', $adresse)) {
        throw new EingabeFehler("$name: Bitte die vollständige Adresse der Seite eintragen, zum Beispiel https://www.eure-schule.de/seite.");
    }
    return $adresse;
}

function passwort_eingabe(): string
{
    $passwort = is_string($_POST['passwort'] ?? null) ? trim($_POST['passwort']) : '';
    if (!passwort_lang_genug($passwort)) {
        throw new EingabeFehler('Das Passwort braucht mindestens ' . MIN_PASSWORT . ' Zeichen.');
    }
    if (!is_string($_POST['passwort2'] ?? null) || $passwort !== trim($_POST['passwort2'])) {
        throw new EingabeFehler('Die beiden Passwörter stimmen nicht überein.');
    }
    return $passwort;
}

function passwort_lang_genug(string $passwort): bool
{
    return preg_match('/^.{' . MIN_PASSWORT . ',}$/us', $passwort) === 1;
}

function logo_als_png(string $quelle): string
{
    $bild = bild_laden($quelle, 600);
    ob_start();
    imagepng($bild);
    return (string) ob_get_clean();
}

/** @return array{logo: int} neuer Wert fuer die Einstellungen */
function logo_speichern(string $png): array
{
    datei_schreiben(daten_ordner() . '/logo.png', $png);
    return ['logo' => time()];
}

function logo_ausliefern(): never
{
    $pfad = daten_ordner() . '/logo.png';
    if (empty(config()['logo']) || !is_file($pfad)) {
        nicht_gefunden();
    }
    datei_ausliefern($pfad, 'image/png');
}

function fristen_auswahl(int $gewaehlt): string
{
    $html = '';
    foreach (FRISTEN as $tage => $text) {
        $html .= '<option value="' . $tage . '"' . ($tage === $gewaehlt ? ' selected' : '') . '>' . h($text) . '</option>';
    }
    return $html;
}
