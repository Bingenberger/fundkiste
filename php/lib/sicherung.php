<?php
// Sicherung als ZIP (gleicher Aufbau wie der Ordner data/ der Python-Version) erstellen und einspielen.
declare(strict_types=1);

const KEINE_SICHERUNG = 'Diese Datei ist keine Sicherung der Fundkiste. Es wurde nichts verändert.';
const BESCHAEDIGT = 'Die Sicherung ist beschädigt. Es wurde nichts verändert.';

/** Einspielen nicht moeglich, der Bestand ist unveraendert; der Text ist fuer Menschen gedacht. */
class SicherungFehler extends RuntimeException
{
}

/** Erstellt das ZIP im Datenordner und liefert den Pfad; der Aufrufer raeumt es weg. */
function sicherung_erstellen(): string
{
    zip_verlangen();
    @set_time_limit(0);
    $ordner = daten_ordner();
    foreach (glob_sicher($ordner, '/^tmp-/') as $rest) {      // von abgebrochenen Laeufen
        if (filemtime($rest) < time() - 3600) {
            unlink($rest);
        }
    }
    $basis = "$ordner/tmp-" . bin2hex(random_bytes(8));
    try {
        db_kopieren(db(), "$basis.db");
        $zip = new ZipArchive();
        $gut = $zip->open("$basis.zip", ZipArchive::CREATE | ZipArchive::EXCL) === true
            && $zip->addFile("$basis.db", 'fundkiste.db')
            && $zip->addFromString('team_key.txt', team_key());
        foreach (glob_sicher("$ordner/photos", '/^[A-Za-z0-9_.-]+\.jpg$/') as $foto) {
            $name = 'photos/' . basename($foto);
            $gut = $gut && $zip->addFile($foto, $name) && $zip->setCompressionName($name, ZipArchive::CM_STORE);
        }
        if (!$gut || !@$zip->close()) {
            @unlink("$basis.zip");
            throw new SpeicherFehler('Die Sicherung konnte nicht erstellt werden. Vielleicht ist der Speicherplatz beim Hoster voll.');
        }
    } finally {
        @unlink("$basis.db");
    }
    return "$basis.zip";
}

function zip_verlangen(): void
{
    if (!class_exists('ZipArchive')) {
        throw new SpeicherFehler('Für Sicherungen muss beim Hoster die PHP-Erweiterung „zip“ eingeschaltet werden.');
    }
}

/** @return string[] Pfade, deren Dateiname passt */
function glob_sicher(string $ordner, string $muster): array
{
    return array_map(static fn (string $n): string => "$ordner/$n",
        array_values(array_filter(scandir($ordner) ?: [], static fn (string $n): bool => preg_match($muster, $n) === 1)));
}

/** Ersetzt Datenbank, Fotos und Team-Schluessel. Erst wenn alles geprueft ist, wird getauscht. */
function sicherung_einspielen(string $zip): void
{
    zip_verlangen();
    @set_time_limit(0);
    ignore_user_abort(true);
    $ordner = (string) daten_ordner();
    $marke = bin2hex(random_bytes(8));
    $neu = "$ordner/neu-$marke";
    $alt = "$ordner/alt-$marke";
    mkdir($neu, 0700);
    mkdir("$neu/photos", 0700);
    try {
        sicherung_auspacken($zip, $neu);
        sicherung_db_pruefen("$neu/fundkiste.db");
        if (!is_file("$neu/team_key.txt")) {
            copy("$ordner/team_key.txt", "$neu/team_key.txt");
        }
        // jetzigen Stand aufheben, falls die falsche Datei gewaehlt wurde
        rename(sicherung_erstellen(), "$ordner/vor-dem-einspielen.zip");
        db_schliessen();
        mkdir($alt, 0700);
        sicherung_tauschen($ordner, $neu, $alt);
    } finally {
        ordner_loeschen($neu);
        ordner_loeschen($alt);
    }
}

function sicherung_tauschen(string $ordner, string $neu, string $alt): void
{
    $erledigt = [];
    foreach (['fundkiste.db', 'photos', 'team_key.txt'] as $teil) {
        $weg = !file_exists("$ordner/$teil") || rename("$ordner/$teil", "$alt/$teil");
        if ($weg) {
            $erledigt[] = $teil;
        }
        if (!$weg || !rename("$neu/$teil", "$ordner/$teil")) {
            foreach ($erledigt as $zurueck) {
                if (file_exists("$alt/$zurueck")) {
                    is_dir("$ordner/$zurueck") ? ordner_loeschen("$ordner/$zurueck") : @unlink("$ordner/$zurueck");
                    rename("$alt/$zurueck", "$ordner/$zurueck");
                }
            }
            throw new SicherungFehler('Das Einspielen ist fehlgeschlagen. Der bisherige Stand wurde wiederhergestellt.');
        }
    }
}

function sicherung_auspacken(string $datei, string $ziel): void
{
    $zip = new ZipArchive();
    if ($zip->open($datei, ZipArchive::RDONLY) !== true) {
        throw new SicherungFehler(KEINE_SICHERUNG);
    }
    $namen = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $namen[$i] = str_replace('\\', '/', (string) $zip->getNameIndex($i));
        if (in_array('..', explode('/', $namen[$i]), true)) {
            throw new SicherungFehler(KEINE_SICHERUNG);
        }
    }
    // Die Datenbank darf in einem Oberordner liegen (z. B. data/); nur was daneben liegt, zaehlt.
    $oben = null;
    foreach ($namen as $name) {
        if (basename($name) === 'fundkiste.db' && !str_starts_with($name, '__MACOSX/')) {
            $oben = substr($name, 0, -strlen('fundkiste.db'));
            break;
        }
    }
    if ($oben === null) {
        throw new SicherungFehler(KEINE_SICHERUNG);
    }
    foreach ($namen as $i => $name) {
        $teil = str_starts_with($name, $oben) ? substr($name, strlen($oben)) : '';
        if (!preg_match('~^(fundkiste\.db|fundkiste\.db-wal|team_key\.txt|photos/[A-Za-z0-9_-][A-Za-z0-9_.-]*\.jpg)\z~', $teil)) {
            continue;
        }
        $von = $zip->getStream((string) $zip->getNameIndex($i));
        $nach = fopen("$ziel/$teil", 'w');
        if (!$von || !$nach || @stream_copy_to_stream($von, $nach) !== $zip->statIndex($i)['size'] || !fclose($nach)) {
            throw new SicherungFehler(BESCHAEDIGT);
        }
        if (str_starts_with($teil, 'photos/') && (@getimagesize("$ziel/$teil")[2] ?? 0) !== IMAGETYPE_JPEG) {
            throw new SicherungFehler(BESCHAEDIGT);
        }
    }
    if (is_file("$ziel/team_key.txt") && strlen(trim((string) file_get_contents("$ziel/team_key.txt"))) < MIN_TEAM_KEY) {
        throw new SicherungFehler(BESCHAEDIGT);
    }
}

/** Oeffnet die Datenbank der Sicherung (uebernimmt dabei -wal), prueft und aktualisiert sie. */
function sicherung_db_pruefen(string $pfad): void
{
    try {
        $db = db_oeffnen($pfad);
        if ($db->query('PRAGMA integrity_check')->fetchColumn() !== 'ok') {
            throw new SicherungFehler(BESCHAEDIGT);
        }
        schema_pruefen($db);
    } catch (PDOException) {
        throw new SicherungFehler(BESCHAEDIGT);
    } catch (SpeicherFehler $e) {
        throw new SicherungFehler($e->getMessage() . ' Es wurde nichts verändert.');
    }
}
