<?php
// Datenordner, Einstellungen, Datenbank, Migration und Aufbewahrungsfrist.
declare(strict_types=1);

const SCHEMA_VERSION = 1;
const AUFRAEUM_ABSTAND = 3600;
const MIN_TEAM_KEY = 12;
const KOPIEN_TAGE = 30;
const KOPIEN = '/^(vor-dem-einspielen-.*\.zip|fundkiste-vor-update\.db|beschaedigt-.*)$/';
const CONFIG_KOPF = "<?php http_response_code(403); exit; ?>\n";

// Gleiche Liste wie CATEGORIES in app.py (ein Test vergleicht beide).
const KATEGORIEN = [
    ['key' => 'jacke',        'label' => 'Jacke',        'color' => '#3B6FE0'],
    ['key' => 'pulli',        'label' => 'Pulli',        'color' => '#8B5CF6'],
    ['key' => 'hose',         'label' => 'Hose',         'color' => '#119C8E'],
    ['key' => 'shirt',        'label' => 'Shirt',        'color' => '#EC4899'],
    ['key' => 'turnzeug',     'label' => 'Turnzeug',     'color' => '#6FA52A'],
    ['key' => 'trinkflasche', 'label' => 'Trinkflasche', 'color' => '#0EA5E9'],
    ['key' => 'schuhe',       'label' => 'Schuhe',       'color' => '#B4690E'],
    ['key' => 'sonstiges',    'label' => 'Sonstiges',    'color' => '#64748B'],
];

const TABELLEN = [
    'items' => "CREATE TABLE items (
            id         TEXT PRIMARY KEY,
            category   TEXT NOT NULL,
            note       TEXT NOT NULL DEFAULT '',
            photo      TEXT,
            created_at TEXT NOT NULL,
            status     TEXT NOT NULL DEFAULT 'offen',
            claimed_by TEXT NOT NULL DEFAULT ''
        )",
    'requests' => "CREATE TABLE requests (
            id         TEXT PRIMARY KEY,
            text       TEXT NOT NULL,
            category   TEXT,
            contact    TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL,
            status     TEXT NOT NULL DEFAULT 'offen'
        )",
];
const SPALTEN = [
    'items' => ['id', 'category', 'note', 'photo', 'created_at', 'status', 'claimed_by'],
    'requests' => ['id', 'text', 'category', 'contact', 'created_at', 'status'],
];

/** Problem mit den gespeicherten Daten; der Text ist fuer Menschen gedacht. */
class SpeicherFehler extends RuntimeException
{
}

// ---- Datenordner und Einstellungen ----------------------------------------

/** Eingerichteter Datenordner oder null. Der zufaellige Name schuetzt auch dort, wo .htaccess nicht wirkt. */
function daten_ordner(): ?string
{
    foreach (scandir(WURZEL) ?: [] as $name) {
        if (preg_match('/^daten-[0-9a-f]{32}$/', $name) && is_file(WURZEL . "/$name/config.php")) {
            return WURZEL . "/$name";
        }
    }
    return null;
}

/** Legt Ordner, Datenbank, Team-Schluessel und zuletzt die Einstellungen an; erst damit gilt die Fundkiste als eingerichtet. */
function daten_anlegen(array $config, string $passwort): string
{
    $sperre = fopen(__FILE__, 'r');
    flock($sperre, LOCK_EX);
    if (daten_ordner() !== null) {
        throw new SpeicherFehler('Die Fundkiste ist bereits eingerichtet.');
    }
    $ordner = WURZEL . '/daten-' . bin2hex(random_bytes(16));
    if (!@mkdir($ordner, 0700) || !mkdir("$ordner/photos", 0700)) {
        throw new SpeicherFehler('Im Ordner der Fundkiste darf nichts gespeichert werden.');
    }
    datei_schreiben("$ordner/.htaccess", "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n"
        . "<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
    datei_schreiben("$ordner/index.html", '');
    datei_schreiben("$ordner/probe.txt", 'lesbar');
    db_oeffnen("$ordner/fundkiste.db");
    datei_schreiben("$ordner/team_key.txt", neuer_schluessel());
    config_schreiben($ordner, $config + [
        'aufbewahrung' => 60,
        'passwort_hash' => password_hash($passwort, PASSWORD_DEFAULT),
        'eingerichtet' => time(),
        'letzte_sicherung' => null,
        'logo' => null,
    ]);
    return $ordner;
}

/** Schreibt vollstaendig oder gar nicht: erst daneben, dann umbenennen. */
function datei_schreiben(string $pfad, string $inhalt): void
{
    $neu = $pfad . '.' . bin2hex(random_bytes(4)) . '.neu';
    if (@file_put_contents($neu, $inhalt) !== strlen($inhalt)) {
        @unlink($neu);
        throw new SpeicherFehler('Speichern nicht möglich. Vielleicht ist der Speicherplatz beim Hoster voll.');
    }
    chmod($neu, 0600);
    rename($neu, $pfad);
}

// JSON hinter einer PHP-Sperrzeile: nicht abrufbar und unabhaengig vom Zwischenspeicher fuer PHP-Dateien.
function config(): array
{
    $roh = (string) file_get_contents(daten_ordner() . '/config.php');
    $config = json_decode(substr($roh, strlen(CONFIG_KOPF)), true);
    if (!is_array($config)) {
        throw new SpeicherFehler('Die Datei mit den Einstellungen (config.php) ist beschädigt.');
    }
    return $config;
}

function config_speichern(array $config): void
{
    config_schreiben((string) daten_ordner(), $config);
}

function config_schreiben(string $ordner, array $config): void
{
    datei_schreiben("$ordner/config.php", CONFIG_KOPF
        . json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));
}

// ---- Team-Schluessel -------------------------------------------------------

function neuer_schluessel(): string
{
    return rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
}

function team_key(): string
{
    $key = trim((string) @file_get_contents(daten_ordner() . '/team_key.txt'));
    if (strlen($key) < MIN_TEAM_KEY) {
        throw new SpeicherFehler('Der Team-Schlüssel fehlt oder ist zu kurz. In der Verwaltung lässt sich ein neuer Team-Link erzeugen.');
    }
    return $key;
}

function team_key_neu(): string
{
    $key = neuer_schluessel();
    datei_schreiben(daten_ordner() . '/team_key.txt', $key);
    return $key;
}

// ---- Datenbank -------------------------------------------------------------

function db(): PDO
{
    return $GLOBALS['fk_db'] ??= db_oeffnen(daten_ordner() . '/fundkiste.db');
}

function db_schliessen(): void
{
    unset($GLOBALS['fk_db']);
}

function db_oeffnen(string $pfad): PDO
{
    $db = new PDO("sqlite:$pfad", null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 10,
    ]);
    if ($db->query('PRAGMA journal_mode')->fetchColumn() !== 'delete') {
        $db->query('PRAGMA journal_mode=DELETE')->fetchAll();   // WAL ist auf Netzlaufwerken unzuverlaessig
    }
    migrieren($db);
    @chmod($pfad, 0600);
    return $db;
}

function db_version(PDO $db): int
{
    return (int) $db->query('PRAGMA user_version')->fetchColumn();
}

/** @return array<string, string[]> Tabellenname => Spaltennamen */
function db_spalten(PDO $db): array
{
    $tabellen = [];
    $namen = $db->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($namen as $name) {
        $tabellen[$name] = $db->query('PRAGMA table_info("' . str_replace('"', '""', $name) . '")')->fetchAll(PDO::FETCH_COLUMN, 1);
    }
    return $tabellen;
}

/** Bringt die Datenbank auf Stand 1 (wie fk_migrate.py); vorhandene Daten werden vorher kopiert. */
function migrieren(PDO $db): void
{
    if (db_version($db) === SCHEMA_VERSION) {
        return;
    }
    $pfad = (string) $db->query('PRAGMA database_list')->fetchAll()[0]['file'];
    if (db_version($db) < SCHEMA_VERSION && db_spalten($db)) {
        db_kopieren($db, dirname($pfad) . '/fundkiste-vor-update.db');
    }
    $db->exec('BEGIN IMMEDIATE');
    try {
        $version = db_version($db);     // ein gleichzeitiger Aufruf kann schneller gewesen sein
        if ($version > SCHEMA_VERSION) {
            throw new SpeicherFehler('Die Daten stammen aus einer neueren Fassung der Fundkiste. Bitte die neueste Fassung hochladen.');
        }
        if ($version < SCHEMA_VERSION) {
            $da = db_spalten($db);
            foreach (TABELLEN as $tabelle => $anlegen) {
                if (!isset($da[$tabelle])) {
                    $db->exec($anlegen);
                }
            }
            if (isset($da['items']) && !in_array('claimed_by', $da['items'], true)) {
                $db->exec("ALTER TABLE items ADD COLUMN claimed_by TEXT NOT NULL DEFAULT ''");
            }
            schema_pruefen($db);
            $db->exec('PRAGMA user_version = ' . SCHEMA_VERSION);
        }
        $db->exec('COMMIT');
    } catch (Throwable $e) {
        $db->exec('ROLLBACK');
        throw $e;
    }
}

/**
 * Kopiert alle Tabellen in eine neue Datei. Absichtlich ueber SQLite statt copy(): Schliesst PHP die
 * Datenbankdatei selbst, verliert die offene Verbindung ihre Sperren.
 */
function db_kopieren(PDO $db, string $ziel): void
{
    $neu = $ziel . '.' . bin2hex(random_bytes(4)) . '.neu';
    $db->exec('ATTACH ' . $db->quote($neu) . ' AS kopie');
    try {
        $db->exec('BEGIN');
        $version = db_version($db);
        $tabellen = $db->query("SELECT name, sql FROM main.sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")->fetchAll();
        foreach ($tabellen as $t) {
            $name = '"' . str_replace('"', '""', $t['name']) . '"';
            $db->exec(preg_replace('/^CREATE TABLE\s+/i', 'CREATE TABLE kopie.', $t['sql']));
            $db->exec("INSERT INTO kopie.$name SELECT * FROM main.$name");
        }
        $db->exec("PRAGMA kopie.user_version = $version");
        $db->exec('COMMIT');
        $db->exec('DETACH kopie');
        rename($neu, $ziel);
    } catch (Throwable $e) {
        try {
            $db->exec('ROLLBACK');
        } catch (PDOException) {
            // keine offene Transaktion
        }
        $db->exec('DETACH kopie');
        @unlink($neu);
        throw $e;
    }
}

function schema_pruefen(PDO $db): void
{
    $sortiert = static function (array $tabellen): array {
        ksort($tabellen);
        return array_map(static function (array $s): array { sort($s); return $s; }, $tabellen);
    };
    if ($sortiert(db_spalten($db)) !== $sortiert(SPALTEN)) {
        throw new SpeicherFehler('Der Aufbau der Datenbank passt nicht zu dieser Fundkiste.');
    }
}

// ---- Zeit und Aufbewahrung -------------------------------------------------

/** Gleiches Format wie datetime.isoformat() in der Python-Version. */
function zeit_iso(int $tage_zurueck = 0): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify("-$tage_zurueck days")->format('Y-m-d\TH:i:s.uP');
}

function aufraeumen_wenn_faellig(): void
{
    $marke = daten_ordner() . '/aufgeraeumt';
    if (time() - (int) @filemtime($marke) < AUFRAEUM_ABSTAND) {
        return;
    }
    touch($marke);
    clearstatcache();
    kopien_loeschen(KOPIEN_TAGE);
    $tage = (int) config()['aufbewahrung'];
    if ($tage <= 0) {
        return;
    }
    $grenze = zeit_iso($tage);
    $alt = db()->prepare('SELECT photo FROM items WHERE created_at < ?');
    $alt->execute([$grenze]);
    foreach ($alt->fetchAll(PDO::FETCH_COLUMN) as $foto) {
        foto_loeschen($foto);
    }
    db()->prepare('DELETE FROM items WHERE created_at < ?')->execute([$grenze]);
    db()->prepare('DELETE FROM requests WHERE created_at < ?')->execute([$grenze]);
}

/** Entfernt aufgehobene fruehere Staende; sie enthalten Namen und Fotos und duerfen nicht ewig bleiben. */
function kopien_loeschen(int $aelter_als_tage): void
{
    foreach (dateien((string) daten_ordner(), KOPIEN) as $pfad) {
        if ((int) filemtime($pfad) <= time() - $aelter_als_tage * 86400) {
            is_dir($pfad) ? ordner_loeschen($pfad) : @unlink($pfad);
        }
    }
}

/** @return string[] Pfade, deren Name passt, alphabetisch */
function dateien(string $ordner, string $muster): array
{
    return array_map(static fn (string $n): string => "$ordner/$n",
        array_values(array_filter(scandir($ordner) ?: [], static fn (string $n): bool => preg_match($muster, $n) === 1)));
}

/** Loescht einen Ordner samt Inhalt; nur innerhalb des Fundkisten-Ordners. */
function ordner_loeschen(string $ordner): void
{
    if (!str_starts_with($ordner, WURZEL . '/daten-') || !is_dir($ordner)) {
        return;
    }
    foreach (array_diff(scandir($ordner) ?: [], ['.', '..']) as $name) {
        $pfad = "$ordner/$name";
        is_dir($pfad) && !is_link($pfad) ? ordner_loeschen($pfad) : unlink($pfad);
    }
    rmdir($ordner);
}
