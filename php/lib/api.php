<?php
// JSON-Schnittstelle; gleiche Wege und Regeln wie in app.py.
declare(strict_types=1);

function api(string $methode, string $pfad): never
{
    $teile = explode('/', trim($pfad, '/'));
    [$bereich, $id, $aktion] = [$teile[1] ?? '', $teile[2] ?? '', $teile[3] ?? ''];
    $weg = $teile[0] === 'api' && count($teile) <= 4
        ? "$methode $bereich" . ($id === '' ? '' : '/ID') . ($aktion === '' ? '' : "/$aktion") : '';
    match ($weg) {
        'GET config' => json_antwort(['schule' => config()['schule'], 'categories' => KATEGORIEN]),
        'GET items' => funde_liste(),
        'POST items' => fund_anlegen(),
        'POST items/ID/abholmeldung' => fund_melden($id),
        'POST items/ID/abgeholt' => team_sql("UPDATE items SET status = 'abgeholt' WHERE id = ?", $id),
        'POST items/ID/zurueck' => team_sql("UPDATE items SET status = 'offen', claimed_by = '' WHERE id = ?", $id),
        'DELETE items/ID' => fund_loeschen($id),
        'GET requests' => suchen_liste(),
        'POST requests' => suche_anlegen(),
        'POST requests/ID/erledigt' => team_sql("UPDATE requests SET status = 'erledigt' WHERE id = ?", $id),
        'DELETE requests/ID' => team_sql('DELETE FROM requests WHERE id = ?', $id),
        'POST reset' => alles_leeren(),
        default => json_antwort(['error' => 'Nicht gefunden.'], 404),
    };
}

function json_antwort(array $daten, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($daten, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    exit;
}

function ist_team(string $key): bool
{
    return $key !== '' && hash_equals(team_key(), $key);
}

function anfrage_vom_team(): bool
{
    return ist_team((string) ($_SERVER['HTTP_X_TEAM_KEY'] ?? ''));
}

function team_verlangen(): void
{
    if (!anfrage_vom_team()) {
        json_antwort(['error' => 'Nur für das Team.'], 403);
    }
}

function team_sql(string $sql, string $id): never
{
    team_verlangen();
    db()->prepare($sql)->execute([$id]);
    json_antwort(['ok' => true]);
}

/** Textfelder aus JSON oder Formular. */
function eingabe(): array
{
    $json = json_decode((string) file_get_contents('php://input'), true);
    return is_array($json) ? $json : $_POST;
}

/** Getrimmter Text, hoechstens $laenge Zeichen; alles andere als gueltiger Text wird leer. */
function text(array $daten, string $name, int $laenge): string
{
    $wert = $daten[$name] ?? '';
    return is_string($wert) && preg_match('/^.{0,' . $laenge . '}/us', trim($wert), $treffer) ? $treffer[0] : '';
}

function kategorie_gueltig(string $key): bool
{
    return in_array($key, array_column(KATEGORIEN, 'key'), true);
}

function neue_id(): string
{
    return bin2hex(random_bytes(16));
}

/** PHP verwirft bei zu grossen Uploads alle Formularfelder; das muss vor jeder anderen Pruefung auffallen. */
function upload_verworfen(): bool
{
    return $_SERVER['REQUEST_METHOD'] === 'POST' && !$_POST && !$_FILES
        && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0
        && str_starts_with((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data');
}

/** Pfad der hochgeladenen Datei oder null, wenn keine gewaehlt wurde. */
function upload(string $feld): ?string
{
    $datei = $_FILES[$feld] ?? null;
    $fehler = $datei['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($fehler === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($fehler === UPLOAD_ERR_INI_SIZE || $fehler === UPLOAD_ERR_FORM_SIZE) {
        throw new UploadZuGross();
    }
    if ($fehler !== UPLOAD_ERR_OK || !is_uploaded_file($datei['tmp_name'])) {
        throw new BildFehler('Die Datei ist nicht vollständig angekommen. Bitte noch einmal versuchen.');
    }
    return $datei['tmp_name'];
}

class UploadZuGross extends RuntimeException
{
}

// ---- Fundstuecke -----------------------------------------------------------

/** Der Name aus der Abholmeldung ist nur fuer das Team bestimmt. */
function fund_ausgabe(array $zeile, bool $team): array
{
    $fund = [
        'id' => $zeile['id'],
        'category' => $zeile['category'],
        'note' => $zeile['note'],
        'photo' => $zeile['photo'] ? 'index.php?foto=' . rawurlencode($zeile['photo']) : null,
        'created_at' => $zeile['created_at'],
        'status' => $zeile['status'],
    ];
    return $team ? $fund + ['claimed_by' => $zeile['claimed_by']] : $fund;
}

function funde_liste(): never
{
    $kategorie = abfrage('cat');
    $filtern = kategorie_gueltig($kategorie);
    $abfrage = db()->prepare("SELECT * FROM items WHERE status IN ('offen', 'gemeldet')"
        . ($filtern ? ' AND category = ?' : '') . ' ORDER BY created_at DESC');
    $abfrage->execute($filtern ? [$kategorie] : []);
    $team = anfrage_vom_team();
    json_antwort(array_map(static fn (array $z): array => fund_ausgabe($z, $team), $abfrage->fetchAll()));
}

function fund_anlegen(): never
{
    team_verlangen();
    $zu_gross = 'Das Foto ist zu groß für diesen Webspace. Bitte ein kleineres Foto verwenden.';
    if (upload_verworfen()) {
        json_antwort(['error' => $zu_gross], 413);
    }
    $kategorie = text($_POST, 'category', 50);
    if (!kategorie_gueltig($kategorie)) {
        json_antwort(['error' => 'Bitte eine Kategorie wählen.'], 400);
    }
    try {
        $quelle = upload('photo');
        $foto = $quelle === null ? null : foto_speichern($quelle);
    } catch (UploadZuGross) {
        json_antwort(['error' => $zu_gross], 413);
    } catch (BildFehler $e) {
        json_antwort(['error' => $e->getMessage()], 400);
    }
    $zeile = ['id' => neue_id(), 'category' => $kategorie, 'note' => text($_POST, 'note', 500),
        'photo' => $foto, 'created_at' => zeit_iso(), 'status' => 'offen'];
    db()->prepare('INSERT INTO items (id, category, note, photo, created_at, status) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute(array_values($zeile));
    json_antwort(fund_ausgabe($zeile, false), 201);
}

function fund_melden(string $id): never
{
    $melden = db()->prepare("UPDATE items SET status = 'gemeldet', claimed_by = ? WHERE id = ? AND status = 'offen'");
    $melden->execute([text(eingabe(), 'claimed_by', 120), $id]);
    if ($melden->rowCount() === 1) {
        json_antwort(['ok' => true]);
    }
    $da = db()->prepare('SELECT 1 FROM items WHERE id = ?');
    $da->execute([$id]);
    $da->fetchColumn() ? json_antwort(['error' => 'Für dieses Fundstück liegt bereits eine Abholmeldung vor.'], 409)
        : json_antwort(['error' => 'Nicht gefunden.'], 404);
}

function fund_loeschen(string $id): never
{
    team_verlangen();
    $foto = db()->prepare('SELECT photo FROM items WHERE id = ?');
    $foto->execute([$id]);
    foto_loeschen($foto->fetchColumn() ?: null);
    team_sql('DELETE FROM items WHERE id = ?', $id);
}

// ---- Suchanzeigen ----------------------------------------------------------

/** Name / Klasse sieht nur das Team. */
function suche_ausgabe(array $zeile, bool $team): array
{
    $suche = array_intersect_key($zeile, array_flip(['id', 'text', 'category', 'created_at']));
    return $team ? $suche + ['contact' => $zeile['contact']] : $suche;
}

function suchen_liste(): never
{
    $team = anfrage_vom_team();
    $zeilen = db()->query("SELECT * FROM requests WHERE status = 'offen' ORDER BY created_at DESC")->fetchAll();
    json_antwort(array_map(static fn (array $z): array => suche_ausgabe($z, $team), $zeilen));
}

function suche_anlegen(): never
{
    $daten = eingabe();
    $text = text($daten, 'text', 500);
    if ($text === '') {
        json_antwort(['error' => 'Bitte beschreibe den gesuchten Gegenstand.'], 400);
    }
    $kategorie = text($daten, 'category', 50);
    $zeile = ['id' => neue_id(), 'text' => $text, 'category' => kategorie_gueltig($kategorie) ? $kategorie : null,
        'contact' => text($daten, 'contact', 120), 'created_at' => zeit_iso()];
    db()->prepare("INSERT INTO requests (id, text, category, contact, created_at, status) VALUES (?, ?, ?, ?, ?, 'offen')")
        ->execute(array_values($zeile));
    json_antwort(suche_ausgabe($zeile, false), 201);
}

function alles_leeren(): never
{
    team_verlangen();
    foreach (db()->query('SELECT photo FROM items')->fetchAll(PDO::FETCH_COLUMN) as $foto) {
        foto_loeschen($foto);
    }
    db()->exec('DELETE FROM items');
    db()->exec('DELETE FROM requests');
    kopien_loeschen(0);
    json_antwort(['ok' => true]);
}
