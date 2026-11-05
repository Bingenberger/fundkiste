# Fundkiste: Containervertrag

Python 3.12.12/amd64, Flask 3.1.3, Pillow 13.0.0, qrcode 8.2 und Gunicorn 26.2.0
aus Hash-Lockfiles (`requirements.lock`). Basisimage mit Versionsnummer und Digest.
Läuft schreibgeschützt als UID/GID 10001, ohne Capabilities; beschreibbar sind nur
`/data` und ein kleines `/tmp`.

## Eigenständiger Start

```sh
docker compose build
docker compose run --rm app python fk_migrate.py     # Schema + Team-Schlüssel
docker compose up -d --no-build
docker compose run --rm app python fk_setup.py       # zeigt Team-Seite und QR-Code-Adresse
```

## Schema und Migration

Beim Import der App und während einer Anfrage wird **kein** Schema angelegt.
`fk_migrate.py` ist der explizite Schritt: Dateisperre, `BEGIN IMMEDIATE`,
`PRAGMA user_version = 1`. Bestehende Datenbanken der Fassung vor der Plattform
(user_version 0, Tabellen `items` und `requests`) werden übernommen; fehlt die
Spalte `claimed_by` (ältere Fassung), wird sie ergänzt. Unbekannte Tabellen oder
Spalten und neuere Stände werden ohne Änderung abgewiesen. Der Schritt ist
wiederholbar und löscht nichts: Die Aufbewahrungsfrist (`FUNDKISTE_RETENTION`,
Standard 60 Tage) setzt die laufende App höchstens stündlich durch.

- `/health/live`: Prozess antwortet.
- `/health/ready`: Schema-Stand 1 mit genau den erwarteten Spalten und ein Team-Schlüssel; sonst 503.

## Team-Zugang

Quelle genau einer von `FUNDKISTE_TEAM_KEY`, `FUNDKISTE_TEAM_KEY_FILE` oder
`/data/team_key.txt`. Fehlt jeder, legt `fk_migrate.py` einen 32-stelligen
Schlüssel an (Datei 0600). Bestehende Schlüssel ab 12 Zeichen bleiben gültig,
damit ausgehängte QR-Codes nach einem Umzug weiter funktionieren.
Der Schlüssel steht in der URL; Gunicorn schreibt deshalb keine Zugriffsprotokolle.

## Adressen

`FUNDKISTE_BASE_URL` ist die öffentliche Adresse; aus ihr entstehen die Team-URL
im QR-Code. `/qr.png` kodiert nur Adressen dieser Origin. Forwarded-Header werden
nicht ausgewertet.

## Daten

`/data/fundkiste.db` (WAL, 0600), `/data/photos/` und gegebenenfalls
`/data/team_key.txt`. Fotos werden beim Hochladen neu kodiert (ohne EXIF/GPS) und
auf 1400 px verkleinert. Sicherung: das Datenvolume genügt.
