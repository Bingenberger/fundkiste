<?php
// Verwaltungsseite: Anmeldung, Aktionen und Zustand.
declare(strict_types=1);

const SICHERUNG_ERINNERN_TAGE = 30;

function verwaltung(): never
{
    sitzung_starten();
    $post = $_SERVER['REQUEST_METHOD'] === 'POST';
    if (!angemeldet()) {
        verwaltung_anmelden($post);
    }
    $meldung = $_SESSION['meldung'] ?? null;
    unset($_SESSION['meldung']);
    if ($post) {
        try {
            if (upload_verworfen()) {
                throw new UploadZuGross();
            }
            csrf_pruefen();
            $_SESSION['meldung'] = ['art' => 'gut', 'text' => verwaltung_aktion(text($_POST, 'aktion', 30))];
        } catch (EingabeFehler | BildFehler | SicherungFehler | SpeicherFehler $e) {
            $_SESSION['meldung'] = ['art' => 'fehler', 'text' => $e->getMessage()];
        } catch (UploadZuGross) {
            $_SESSION['meldung'] = ['art' => 'fehler', 'text' => upload_zu_gross_text() . ' ' . grosse_sicherung_text()];
        }
        verwaltung_neu_laden();
    }
    seite('verwaltung', ['meldung' => $meldung, 'config' => config(), 'probleme' => zustand()]);
}

function verwaltung_neu_laden(): never
{
    header('Location: ./?verwaltung', true, 303);
    exit;
}

function verwaltung_anmelden(bool $post): never
{
    $meldung = vergessenes_passwort_uebernehmen() ?? $_SESSION['meldung'] ?? null;
    unset($_SESSION['meldung']);
    if ($post && ($_POST['aktion'] ?? '') === 'anmelden') {
        try {
            if (anmelden(is_string($_POST['passwort'] ?? null) ? $_POST['passwort'] : '')) {
                verwaltung_neu_laden();
            }
            $meldung = ['art' => 'fehler', 'text' => 'Falsches Passwort.'];
        } catch (EingabeFehler $e) {
            $meldung = ['art' => 'fehler', 'text' => $e->getMessage()];
        }
    }
    seite('anmeldung', ['meldung' => $meldung]);
}

/** Fuehrt eine Aktion aus und liefert die Erfolgsmeldung. */
function verwaltung_aktion(string $aktion): string
{
    switch ($aktion) {
        case 'einstellungen':
            $neu = ['schule' => schulname_eingabe(), 'aufbewahrung' => frist_eingabe(), 'abholung' => text($_POST, 'abholung', 200),
                'impressum' => link_eingabe('impressum', 'Impressum'), 'datenschutz' => link_eingabe('datenschutz', 'Datenschutzerklärung')];
            $logo = upload('logo');
            if ($logo !== null) {
                $neu += logo_speichern(logo_als_png($logo));
            } elseif (isset($_POST['logo_entfernen'])) {
                $neu['logo'] = null;
            }
            config_speichern($neu + ['loeschen_angehalten' => false] + config());
            return 'Gespeichert.';
        case 'neuer_link':
            team_key_neu();
            return 'Der neue Team-Link gilt ab sofort. Bitte den QR-Code neu drucken und den alten abhängen.';
        case 'passwort':
            if (!password_verify(trim(text($_POST, 'bisher', 1000)), (string) (config()['passwort_hash'] ?? ''))) {
                throw new EingabeFehler('Das bisherige Passwort ist falsch.');
            }
            passwort_setzen(passwort_eingabe());
            als_angemeldet_merken();
            return 'Das Passwort wurde geändert.';
        case 'sicherung':
            $zip = sicherung_erstellen();
            config_speichern(['letzte_sicherung' => time()] + config());
            zip_senden($zip, 'fundkiste-sicherung-' . date('Y-m-d') . '.zip', true);
        case 'vorherige_sicherung':
            $staende = array_column(array_map(static fn (string $p): array => [basename($p), $p], fruehere_staende()), 1, 0);
            $name = text($_POST, 'datei', 100) ?: (string) array_key_first($staende);
            if (!isset($staende[$name])) {
                throw new EingabeFehler('Es gibt keinen früheren Stand mit diesem Namen.');
            }
            zip_senden($staende[$name], "fundkiste-$name", false);
        case 'einspielen':
            $datei = upload('sicherung') ?? throw new EingabeFehler('Bitte zuerst eine Sicherungsdatei auswählen.');
            return implode(' ', ['Die Sicherung wurde eingespielt.', ...sicherung_einspielen($datei)]);
        case 'einspielen_ftp':
            $datei = ftp_datei('wiederherstellen.zip') ?? throw new EingabeFehler('wiederherstellen.zip wurde nicht gefunden.');
            $hinweise = sicherung_einspielen($datei);
            if (!@unlink($datei)) {
                $hinweise[] = 'Bitte die Datei wiederherstellen.zip jetzt per FTP löschen.';
            }
            return implode(' ', ['Die Sicherung wurde eingespielt.', ...$hinweise]);
        case 'abmelden':
            $_SESSION = [];
            session_regenerate_id(true);
            return 'Abgemeldet.';
    }
    throw new EingabeFehler('Unbekannter Schritt. Bitte noch einmal versuchen.');
}

function zip_senden(string $pfad, string $name, bool $danach_loeschen): never
{
    session_write_close();
    wenn_erlaubt('ignore_user_abort', true);
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/zip');
    header('Content-Length: ' . filesize($pfad));
    header('Content-Disposition: attachment; filename="' . $name . '"');
    readfile($pfad);
    if ($danach_loeschen) {
        unlink($pfad);
    }
    exit;
}

function grosse_sicherung_text(): string
{
    return 'Eine größere Sicherung bitte in wiederherstellen.zip umbenennen, mit dem FTP-Programm ' . ftp_ordner_text()
        . ' laden und diese Seite neu laden.';
}

/** Sind Eintraege und Team-Zugang lesbar? */
function daten_pruefen(): array
{
    $db = $team = null;
    try {
        $gut = db()->query('PRAGMA quick_check')->fetchColumn() === 'ok';
        schema_pruefen(db());
    } catch (Throwable $e) {
        $gut = false;
        $db = $e instanceof SpeicherFehler ? $e->getMessage() . ' ' : null;
    }
    try {
        team_key();
    } catch (SpeicherFehler $e) {
        $team = $e;
    }
    return [
        pruefpunkt($gut, true, 'Die Einträge sind nicht lesbar', $db . 'Bitte unten die letzte Sicherung einspielen. Damit läuft die Fundkiste wieder.'),
        pruefpunkt($team === null, true, 'Der Team-Zugang fehlt', 'Bitte unten einen neuen Team-Link erzeugen oder die letzte Sicherung einspielen.'),
    ];
}

/** Nur was Aufmerksamkeit braucht. @return array<array{ok: bool, pflicht: bool, titel: string, hilfe: string}> */
function zustand(): array
{
    $config = config();
    $zuletzt = $config['letzte_sicherung'];
    $alter = intdiv(time() - (int) ($zuletzt ?? $config['eingerichtet']), 86400);
    $punkte = [
        ...daten_pruefen(),
        pruefpunkt(empty($config['loeschen_angehalten']), false, 'Automatisches Löschen ist angehalten',
            'Die eingespielte Sicherung enthielt ältere Einträge. Bitte unter „Einstellungen“ die gewünschte Zeit wählen und speichern.'),
        pruefpunkt(ist_https(), false, 'Verbindung nicht verschlüsselt', HILFE_HTTPS),
        pruefpunkt(ordner_beschreibbar((string) daten_ordner()), true, 'Speichern nicht möglich',
            'Der Ordner ' . basename((string) daten_ordner()) . ' braucht Schreibrechte, oder der Speicherplatz beim Hoster ist voll.'),
        pruefpunkt($alter <= SICHERUNG_ERINNERN_TAGE, false, $zuletzt ? 'Die letzte Sicherung ist schon älter' : 'Noch keine Sicherung vorhanden',
            'Bitte unten auf „Sicherung herunterladen“ klicken und die Datei auf dem Schulrechner ablegen.'),
        pruefpunkt(class_exists('ZipArchive'), false, 'Sicherungen sind nicht möglich',
            'Dafür beim Hoster die PHP-Erweiterung „zip“ einschalten, meist im Kundenmenü unter „PHP-Einstellungen“.'),
    ];
    return array_values(array_filter($punkte, static fn (array $p): bool => !$p['ok']));
}

function vor_tagen(?int $zeit): string
{
    if ($zeit === null) {
        return 'noch keine';
    }
    $tage = intdiv(time() - $zeit, 86400);
    return match (true) { $tage < 1 => 'heute', $tage === 1 => 'gestern', default => "vor $tage Tagen" };
}
