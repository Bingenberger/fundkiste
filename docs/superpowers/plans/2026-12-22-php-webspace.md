# Fundkiste PHP-Version Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Die Fundkiste läuft als hochladbares ZIP auf PHP-Webspace und wird vollständig im Browser verwaltet.

**Architecture:** Ein Einstieg (`index.php`) verteilt auf Seiten, API und Verwaltung. Das Frontend kommt beim Bauen unverändert aus `static/`; `bruecke.js` übersetzt `/api/…` in `index.php?r=/api/…`.

**Tech Stack:** PHP 8.1+, SQLite (PDO), GD, ZipArchive; Tests: Python-`unittest` (nur Standardbibliothek) gegen Docker `php:8.1-apache`.

**Spec:** `docs/superpowers/specs/2026-12-22-php-webspace-design.md`

## Global Constraints
- Alle Vorgaben des Entwurfs gelten; insbesondere keine Änderung an `app.py`, `templates/`, `static/`, `Dockerfile`, `release-image.yml`.
- Kein Composer, keine externen Abrufe zur Laufzeit. Oberflächentexte deutsch, ohne Fachbegriffe.
- Arbeit auf Branch `php-version`; ein Commit je Aufgabe, kein Push.

## Review Focus
- Foto größer als das PHP-Uploadlimit (PHP leert `$_POST`): verständliche Meldung, kein „Kategorie fehlt“. → Aufgabe 2
- Betrieb im Unterordner: API, Fotos und QR-Link behalten den Unterordner. → Aufgabe 2
- Manipuliertes oder abgebrochenes Sicherungs-ZIP (`../`, defekte DB): Bestand bleibt unverändert. → Aufgabe 4
- Python-Datenbank im WAL-Modus oder ohne `claimed_by`: wird vollständig übernommen. → Aufgabe 4
- Apostroph, Umlaute, `<` im Schulnamen: überall korrekt dargestellt, `config.php` bleibt gültig. → Aufgabe 3

## Dateien
| Datei in `php/` | Aufgabe |
|---|---|
| `index.php` | Verteiler, Sicherheits-Header |
| `.htaccess` | optionale Umschreibung in `<IfModule>` |
| `lib/speicher.php` | Datenordner, Konfiguration, DB, Migration, Aufräumen |
| `lib/fotos.php` | Bilder prüfen und speichern |
| `lib/api.php` | JSON-API |
| `lib/pruefung.php` | Webspace- und Zustandsprüfung |
| `lib/anmeldung.php` | Passwort, Sitzung, CSRF, Sperre |
| `lib/sicherung.php` | ZIP erzeugen und einspielen |
| `seiten/{eltern,team,qr,einrichtung,anmeldung,verwaltung}.php` | Ansichten |
| `static/{bruecke.js,verwaltung.js,verwaltung.css,schriften.css,qrcode.js,fonts/}` | nur PHP-Version |
| `bauen.sh`, `ANLEITUNG.txt`, `tests/` | ZIP, Anleitung, Tests |

---

### Task 1: Gerüst, Speicher und Testumgebung
**Files:** Create `index.php`, `.htaccess`, `lib/speicher.php`, `bauen.sh`, `tests/Dockerfile`, `tests/test_php.py`; Modify `.gitignore` (`php/build/`).

**Interfaces – Produces:** `daten_ordner(): ?string`, `daten_anlegen(array $config, string $passwort): string`, `config(): array` (`schule`, `aufbewahrung`, `passwort_hash`, `letzte_sicherung`, `logo`), `config_speichern(array $c): void`, `db(): PDO`, `migrieren(PDO $db): void`, `team_key(): string`, `team_key_neu(): string`, `aufraeumen_wenn_faellig(): void`, `KATEGORIEN` (Werte aus `app.py`). Tests: Klasse `Fundkiste` mit frischem Container je Testklasse, `get/post/php(code)`.

- [ ] `bauen.sh`: `php/` ohne Tests und Build plus gemeinsame Dateien aus `../static` nach `build/fundkiste/`, danach `build/fundkiste-webspace.zip`. Das Test-Image enthält gd, zip und exif, `AllowOverride All` und bindet den Build unter `/` und `/schule/fundkiste/` ein.
- [ ] Tests schreiben, Fehlschlag prüfen: `test_datenordner_name` (`^daten-[0-9a-f]{32}$`), `test_db_nicht_abrufbar` (403 für `fundkiste.db`), `test_schema_wie_python` (Spalten = `EXPECTED_COLUMNS`, `user_version` 1), `test_migration_kopiert_db_vorher`, `test_neuerer_stand_wird_abgelehnt`.
- [ ] Implementieren. `config.php` per `var_export`, atomar über temporäre Datei und `rename`; Aufräumen höchstens stündlich über den Zeitstempel einer Markerdatei, Fotos inklusive.
- [ ] `bash php/bauen.sh && python3 -m unittest discover -s php/tests -v` → OK. Commit.

### Task 2: API, Fotos, Eltern- und Teamseite
**Files:** Create `lib/api.php`, `lib/fotos.php`, `seiten/eltern.php`, `seiten/team.php`, `static/bruecke.js`, `static/schriften.css`, `static/fonts/` (Nunito, Plus Jakarta Sans als woff2 mit OFL-Lizenztext).

**Interfaces – Consumes:** Task 1. **Produces:** `api(string $methode, string $pfad): never`, `foto_speichern(string $quelle): string`, `foto_loeschen(?string $name): void`, `ist_team(string $key): bool` (`hash_equals`). Adressen: `?team=KEY`, `?foto=NAME`, `?r=/api/…`; DELETE als POST mit `X-Methode: DELETE`, weil manche Hoster DELETE sperren.

- [ ] Tests schreiben, Fehlschlag prüfen: alle API-Wege aus `app.py` mit denselben Statuscodes (201, 400, 403, 404, 409); `test_claimed_by_nur_team`; `test_contact_nur_team`; `test_foto_1400_ohne_exif`; `test_foto_gedreht`; `test_kein_bild_400`; `test_ueber_40_megapixel_400`; `test_upload_zu_gross` (413, „Das Foto ist zu groß“); `test_unterordner` (Foto-URL im Unterordner abrufbar); `test_alte_team_adresse` (`/team/KEY` → Teamseite); `test_frist_loescht_eintrag_und_foto`; `test_keine_google_adresse`.
- [ ] Implementieren. `bruecke.js` umhüllt `fetch` nur für `/api/` und sendet auf der Teamseite immer `X-Team-Key`. Elternformular: „Name / Klasse (optional, sieht nur das Team)“.
- [ ] Tests → OK. Commit.

### Task 3: Einrichtung und QR-Code
**Files:** Create `lib/pruefung.php`, `seiten/einrichtung.php`, `seiten/qr.php`, `static/verwaltung.css`, `static/verwaltung.js`, `static/qrcode.js` (qrcode-generator, MIT, mit Lizenztext).

**Interfaces – Produces:** `webspace_pruefen(): array` und `zustand(): array`, je Liste aus `['ok'=>bool,'pflicht'=>bool,'titel'=>string,'hilfe'=>string]`.

- [ ] Tests schreiben, Fehlschlag prüfen: `test_ohne_einrichtung_kommt_assistent`; `test_kurzes_oder_ungleiches_passwort` (Eingaben bleiben stehen); `test_einrichtung_danach_gesperrt`; `test_schulname_sonderzeichen` (`O'Brien & Söhne <b>`); `test_nicht_beschreibbar_zeigt_hilfe`; `test_logo_wird_neu_kodiert`; `test_qr_seite_nur_mit_schluessel` (404).
- [ ] Implementieren. Der QR-Code entsteht als SVG im Browser aus `new URL('?team='+key, location)`; so stimmen Domain und Unterordner immer.
- [ ] Tests → OK. Commit.

### Task 4: Verwaltung und Sicherung
**Files:** Create `lib/anmeldung.php`, `lib/sicherung.php`, `seiten/anmeldung.php`, `seiten/verwaltung.php`; Modify `seiten/einrichtung.php` (Sicherung einspielen).

**Interfaces – Produces:** `anmelden(string $pw): bool`, `angemeldet(): bool`, `csrf_token(): string`, `csrf_pruefen(): void`, `sicherung_erstellen(): string`, `sicherung_einspielen(string $zip): void` (wirft `SicherungFehler` mit anzeigbarem Text).

- [ ] Tests schreiben, Fehlschlag prüfen: `test_verwaltung_ohne_anmeldung`; `test_csrf_403`; `test_sperre_nach_5`; `test_einstellungen`; `test_neuer_team_link` (alter 404, neuer 200); `test_passwort_vergessen_datei` (übernommen, Datei weg; unter 10 Zeichen abgelehnt mit Hinweis); `test_sicherung_rundreise` (Einträge, Fotos, Schlüssel gleich); `test_python_daten` (WAL, ohne `claimed_by`); `test_boeses_zip` und `test_defekte_db` (Bestand unverändert); `test_sicherung_ohne_passwort_hash` (`config.php` nicht im ZIP).
- [ ] Implementieren. Nur `fundkiste.db`, `fundkiste.db-wal`, `team_key.txt` und `photos/[A-Za-z0-9_.-]+\.jpg` annehmen, auch unter einem Oberordner; in einen Nebenordner entpacken, `integrity_check`, migrieren, erst dann tauschen. Fotos beim Einspielen als JPEG prüfen.
- [ ] Der Zustand prüft per `fetch` im Browser, ob eine Probedatei im Datenordner lesbar ist.
- [ ] Tests → OK. Commit.

### Task 5: Anleitung, ZIP-Veröffentlichung, Praxistest
**Files:** Create `ANLEITUNG.txt`, `.github/workflows/php-zip.yml`; Modify `README.md` (Abschnitt „Auf normalem Webspace“).

- [ ] Anleitung, höchstens eine Seite je Thema: hochladen, einrichten, sichern, aktualisieren, Passwort vergessen, Umzug von Python.
- [ ] Workflow: bei Tags `v*.*.*` ZIP bauen und mit `gh release` anhängen; das bestehende Image-Release bleibt unberührt.
- [ ] Mit Chromium in Handybreite durchspielen: Einrichtung, Fundstück mit Foto, Suchanzeige, Abholmeldung, QR, Verwaltung; Screenshots ansehen. Zusätzlich die Testreihe mit PHP 8.4.
- [ ] Gegenprobe: `git diff main -- app.py templates static Dockerfile .github/workflows/release-image.yml` ist leer. Commit.
