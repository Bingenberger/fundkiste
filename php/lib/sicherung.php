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
    wenn_erlaubt('set_time_limit', 0);
    $ordner = daten_ordner();
    foreach (dateien($ordner, '/^tmp-/') as $rest) {      // von abgebrochenen Laeufen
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
        foreach (dateien("$ordner/photos", '/^[A-Za-z0-9_.-]+\.jpg$/') as $foto) {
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

/**
 * Ersetzt Datenbank, Fotos und Team-Schluessel. Erst wenn alles geprueft ist, wird getauscht.
 * @return string[] Hinweise fuer die Verwaltung
 */
function sicherung_einspielen(string $zip): array
{
    zip_verlangen();
    wenn_erlaubt('set_time_limit', 0);
    wenn_erlaubt('ignore_user_abort', true);
    $ordner = (string) daten_ordner();
    $marke = bin2hex(random_bytes(8));
    $neu = "$ordner/neu-$marke";
    $alt = "$ordner/alt-$marke";
    $config = config();
    $hinweise = [];
    mkdir($neu, 0700);
    mkdir("$neu/photos", 0700);
    mkdir($alt, 0700);
    try {
        $kaputt = sicherung_auspacken($zip, $neu);
        if ($kaputt > 0) {
            $hinweise[] = $kaputt === 1 ? 'Ein beschädigtes Foto wurde ausgelassen.' : "$kaputt beschädigte Fotos wurden ausgelassen.";
        }
        $abgelaufen = sicherung_db_pruefen("$neu/fundkiste.db", (int) $config['aufbewahrung']);
        if (!is_file("$neu/team_key.txt")) {
            @copy("$ordner/team_key.txt", "$neu/team_key.txt") || datei_schreiben("$neu/team_key.txt", neuer_schluessel());
            $hinweise[] = 'Die Sicherung enthielt keinen Team-Zugang. Falls schon QR-Codes aushängen: bitte die QR-Codes neu drucken.';
        }
        $lesbar = jetzigen_stand_aufheben($ordner);
        db_schliessen();
        if ($abgelaufen) {
            // vor dem Tausch, sonst koennte ein gleichzeitiger Seitenaufruf die Eintraege schon loeschen
            config_speichern(['aufbewahrung' => 0, 'loeschen_angehalten' => true] + $config);
            $hinweise[] = 'Einige Einträge sind älter als die eingestellte Aufbewahrungszeit. Damit sie nicht sofort verschwinden, '
                . 'steht das automatische Löschen jetzt auf „nie löschen“. Bitte unter „Einstellungen“ die gewünschte Zeit wählen.';
        }
        try {
            sicherung_tauschen($ordner, $neu, $alt);
        } catch (SicherungFehler $e) {
            config_speichern($config);
            throw $e;
        }
        if (!$lesbar) {
            rename($alt, "$ordner/beschaedigt-" . date('Ymd-His') . "-$marke");
            $hinweise[] = 'Der vorherige Stand war nicht vollständig lesbar. Seine Dateien werden 30 Tage im Datenordner aufgehoben.';
        }
    } finally {
        ordner_loeschen($neu);
        ordner_loeschen($alt);
    }
    return $hinweise;
}

const FRUEHERE_STAENDE = 3;

/** Hebt den jetzigen Stand als ZIP auf; false, wenn er sich nicht lesen laesst (dann bleiben die Rohdateien). */
function jetzigen_stand_aufheben(string $ordner): bool
{
    try {
        rename(sicherung_erstellen(), "$ordner/vor-dem-einspielen-" . (new DateTimeImmutable())->format('Ymd-His-u') . '.zip');
    } catch (Throwable $e) {
        error_log('Fundkiste: Stand vor dem Einspielen nicht lesbar: ' . $e->getMessage());
        return false;
    }
    foreach (array_slice(fruehere_staende(), FRUEHERE_STAENDE) as $zu_alt) {
        @unlink($zu_alt);
    }
    return true;
}

/** @return string[] aufgehobene Staende, neueste zuerst */
function fruehere_staende(): array
{
    return array_reverse(dateien((string) daten_ordner(), '/^vor-dem-einspielen-[0-9-]+\.zip$/'));
}

function sicherung_tauschen(string $ordner, string $neu, string $alt): void
{
    $weg = [];
    $gut = true;
    // Ein uebrig gebliebenes Journal gehoert zur alten Datenbank und wuerde die neue beschaedigen.
    foreach (['fundkiste.db-journal', 'fundkiste.db-wal', 'fundkiste.db-shm', 'fundkiste.db', 'photos', 'team_key.txt'] as $teil) {
        if (file_exists("$ordner/$teil")) {
            $gut = $gut && rename("$ordner/$teil", "$alt/$teil");
            if ($gut) {
                $weg[] = $teil;
            }
        }
        if ($gut && file_exists("$neu/$teil")) {
            $gut = rename("$neu/$teil", "$ordner/$teil");
        }
        if (!$gut) {
            break;
        }
    }
    if ($gut) {
        return;
    }
    foreach ($weg as $teil) {
        is_dir("$ordner/$teil") ? ordner_loeschen("$ordner/$teil") : @unlink("$ordner/$teil");
        rename("$alt/$teil", "$ordner/$teil");
    }
    throw new SicherungFehler('Das Einspielen ist fehlgeschlagen. Der bisherige Stand wurde wiederhergestellt.');
}

/** Packt die bekannten Dateien aus. @return int Anzahl ausgelassener, beschaedigter Fotos */
function sicherung_auspacken(string $datei, string $ziel): int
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
    $kaputt = 0;
    foreach ($namen as $i => $name) {
        $teil = str_starts_with($name, $oben) ? substr($name, strlen($oben)) : '';
        if (!preg_match('~^(fundkiste\.db|fundkiste\.db-wal|team_key\.txt|photos/[A-Za-z0-9_-][A-Za-z0-9_.-]*\.jpg)\z~', $teil)) {
            continue;
        }
        $von = $zip->getStream((string) $zip->getNameIndex($i));
        $nach = fopen("$ziel/$teil", 'w');
        $gut = $von && $nach && @stream_copy_to_stream($von, $nach) === $zip->statIndex($i)['size'] && fclose($nach);
        if (str_starts_with($teil, 'photos/')) {
            // Ein einzelnes kaputtes Foto soll nicht die ganze Sicherung unbrauchbar machen.
            if (!$gut || (@getimagesize("$ziel/$teil")[2] ?? 0) !== IMAGETYPE_JPEG) {
                @unlink("$ziel/$teil");
                $kaputt++;
            }
        } elseif (!$gut) {
            throw new SicherungFehler(BESCHAEDIGT);
        }
    }
    if (is_file("$ziel/team_key.txt") && strlen(trim((string) file_get_contents("$ziel/team_key.txt"))) < MIN_TEAM_KEY) {
        throw new SicherungFehler(BESCHAEDIGT);
    }
    return $kaputt;
}

/** Oeffnet die Datenbank der Sicherung (uebernimmt dabei -wal), prueft und aktualisiert sie. @return bool enthaelt Eintraege jenseits der Aufbewahrungszeit */
function sicherung_db_pruefen(string $pfad, int $tage): bool
{
    try {
        $db = db_oeffnen($pfad);
        if ($db->query('PRAGMA integrity_check')->fetchColumn() !== 'ok') {
            throw new SicherungFehler(BESCHAEDIGT);
        }
        schema_pruefen($db);
        if ($tage <= 0) {
            return false;
        }
        $alt = $db->prepare('SELECT EXISTS (SELECT 1 FROM items WHERE created_at < :g) OR EXISTS (SELECT 1 FROM requests WHERE created_at < :g)');
        $alt->execute(['g' => zeit_iso($tage)]);
        return (bool) $alt->fetchColumn();
    } catch (PDOException) {
        throw new SicherungFehler(BESCHAEDIGT);
    } catch (SpeicherFehler $e) {
        throw new SicherungFehler($e->getMessage() . ' Es wurde nichts verändert.');
    }
}
