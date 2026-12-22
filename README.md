# Digitale Fundkiste

Eine schlanke, selbst-hostbare Web-App für die Fundsachen einer Grundschule.

- **Eltern** öffnen die Startseite, sehen alle Fundstücke (neueste zuerst),
  filtern nach Kategorie und können eine **Suchanzeige** aufgeben.
- **Team** (Lehrkräfte, Hausmeister, Sekretariat) öffnet über einen **geheimen
  QR-Code** die Verwaltung: Foto aufnehmen → Kategorie wählen → fertig.

Technik: Python + Flask + SQLite + Pillow. Keine externe Datenbank, keine
Cloud, keine Konten. Läuft auf demselben Ubuntu wie deine Schulbefragung.

---

## Auf normalem Webspace (PHP, ohne eigenen Server)

Für Schulen mit gewöhnlichem Webspace gibt es eine PHP-Version mit denselben Funktionen: ZIP entpacken, per FTP
hochladen, Adresse öffnen, Schulname und Passwort eintragen. Verwaltet wird alles im Browser.

- ZIP: `fundkiste-webspace.zip` beim jeweiligen Release, oder selbst bauen mit `sh php/bauen.sh`
- Handbuch für Eltern, Team und Verwaltung: [PDF](docs/handbuch/fundkiste-handbuch.pdf) ·
  [Word, bearbeitbar](docs/handbuch/fundkiste-handbuch.docx)
- Kurzanleitung: [php/ANLEITUNG.txt](php/ANLEITUNG.txt)
- Tests (Docker nötig): `php/tests/alle.sh`, andere PHP-Version mit `PHP_VERSION=8.4 php/tests/alle.sh`

`style.css`, `icons.js`, `eltern.js` und `team.js` kommen beim Bauen aus `static/` und gelten für beide Versionen.
Änderungen am Serverteil (`app.py`) und an `templates/` müssen in `php/` nachgezogen werden.

---

## Schnellstart (zum Ausprobieren)

```bash
cd fundkiste
python3 -m venv .venv && source .venv/bin/activate
pip install -r requirements.txt
python fk_migrate.py
python app.py
```

Beim Start werden die drei Adressen ausgegeben, u. a. der Team-Schlüssel.
Im Handy-Browser (gleiches WLAN) `http://<rechner-ip>:5000/` öffnen, um die
Optik mobil zu testen.

- Eltern:  `http://127.0.0.1:5000/`
- Team:    `http://127.0.0.1:5000/team/<SCHLÜSSEL>`
- QR-Code: `http://127.0.0.1:5000/team/<SCHLÜSSEL>/qr`  (zum Ausdrucken)

---

## Der geheime Team-Zugang

Beim ersten Start wird ein Schlüssel erzeugt und in `data/team_key.txt`
gespeichert. Die Team-Seite ist nur unter `/team/<SCHLÜSSEL>` erreichbar – jede
andere URL liefert „nicht gefunden". Den zugehörigen QR-Code findest du unter
`/team/<SCHLÜSSEL>/qr`: ausdrucken und **nur intern** aufhängen (Lehrerzimmer,
Sekretariat, beim Hausmeister) – nicht für Eltern sichtbar.

Eigenen Schlüssel festlegen: Umgebungsvariable `FUNDKISTE_TEAM_KEY` setzen.

---

## Betrieb in der Schulplattform

In der Schulplattform läuft die Fundkiste als Container; Einrichtung, Domain,
Zertifikat und Sicherung übernimmt die Plattform. Den Team-Zugang zeigt
`./install.sh app-setup fundkiste`. Details: [PLATFORM.md](PLATFORM.md).

## Produktivbetrieb ohne Plattform (Ubuntu, hinter nginx)

Vor dem ersten Start einmal `python fk_migrate.py` ausführen (legt Datenbank und
Team-Schlüssel an, übernimmt bestehende Daten).

Empfohlen unter `/opt/fundkiste`, analog zu `/opt/schulbefragung`.

**1. Abhängigkeiten + Gunicorn**

```bash
cd /opt/fundkiste
python3 -m venv .venv && source .venv/bin/activate
pip install -r requirements.txt gunicorn
```

**2. systemd-Service** – `/etc/systemd/system/fundkiste.service`

```ini
[Unit]
Description=Digitale Fundkiste
After=network.target

[Service]
WorkingDirectory=/opt/fundkiste
Environment="FUNDKISTE_SCHULE=GGS Niederkassel"
Environment="FUNDKISTE_TEAM_KEY=DEIN-GEHEIMER-SCHLUESSEL"
ExecStart=/opt/fundkiste/.venv/bin/gunicorn -w 2 -b 127.0.0.1:8000 app:app
Restart=always
User=www-data

[Install]
WantedBy=multi-user.target
```

```bash
sudo systemctl enable --now fundkiste
```

**3. nginx** – Server-Block (mit HTTPS via Let's Encrypt)

```nginx
location / {
    proxy_pass http://127.0.0.1:8000;
    proxy_set_header Host $host;
    proxy_set_header X-Forwarded-Proto $scheme;
    client_max_body_size 15M;   # für Foto-Uploads
}
```

> **HTTPS empfohlen.** Der Team-Schlüssel steht in der URL; über HTTPS ist er im
> Transport geschützt. Außerdem geben einige Smartphone-Browser die Kamera nur
> über eine sichere Verbindung frei.

---

## Konfiguration (Umgebungsvariablen)

| Variable             | Bedeutung                                   | Standard          |
|----------------------|---------------------------------------------|-------------------|
| `FUNDKISTE_SCHULE`   | Schulname im Kopf der Seite                 | GGS Niederkassel  |
| `FUNDKISTE_TEAM_KEY` | geheimer Team-Schlüssel                     | wird erzeugt      |
| `FUNDKISTE_RETENTION`| Aufbewahrungsdauer in Tagen (0 = aus)       | 60                |
| `FUNDKISTE_ABHOLUNG` | Hinweis für Eltern, z. B. „Sekretariat, 8 bis 12 Uhr“ | –       |
| `FUNDKISTE_IMPRESSUM`| Link zum Impressum (`https://…`)            | –                 |
| `FUNDKISTE_DATENSCHUTZ`| Link zur Datenschutzerklärung (`https://…`) | –               |
| `FUNDKISTE_DATA`     | Datenverzeichnis (DB + Fotos)               | `./data`          |

---

## Datenschutz (DSGVO)

- **Keine Standort-/Gerätedaten in Fotos:** Beim Speichern werden Bilder neu
  kodiert; EXIF-Daten (inkl. GPS) werden dabei entfernt. Fotos werden zudem auf
  max. 1400 px verkleinert.
- **Sparsame Daten:** Suchanzeigen brauchen nur eine Beschreibung; Name/Klasse
  ist optional.
- **Automatisches Aufräumen:** Einträge älter als `FUNDKISTE_RETENTION` Tage
  werden beim Start gelöscht (Fotos inklusive). Für regelmäßiges Aufräumen einen
  täglichen Neustart oder Cron-Aufruf einplanen.
- **Empfehlung Fundsachen-Fotos:** möglichst nur den Gegenstand fotografieren,
  keine Kinder. Trinkflaschen/Etiketten mit Namen sind in der Praxis oft
  hilfreich – das liegt in eurer pädagogischen Abwägung.

---

## Datensicherung

Alles steckt im Ordner `data/` (`fundkiste.db` + `photos/`). Für ein Backup
genügt es, dieses Verzeichnis zu sichern.

---

## Projektaufbau

```
fundkiste/
├── app.py                # Backend: API, Foto-Verarbeitung, Auth, QR
├── requirements.txt
├── templates/
│   ├── eltern.html       # Elternansicht
│   ├── team.html         # Team-/Verwaltungsansicht
│   └── qr.html           # druckbarer QR-Code
├── static/
│   ├── style.css         # gemeinsames Design (Kategorie-Farbsystem)
│   ├── icons.js          # Kategorie-Icons + Helfer
│   ├── eltern.js
│   └── team.js
└── data/                 # wird zur Laufzeit angelegt (DB + Fotos)
```

## Kategorien anpassen

Die Kategorien sind die einzige Quelle der Wahrheit in `app.py`
(Liste `CATEGORIES`: Schlüssel, Beschriftung, Farbe). Neue Kategorie ergänzen
und – falls gewünscht – ein passendes Icon in `static/icons.js` (Objekt `ICONS`)
hinterlegen. Frontend und Datenbank ziehen automatisch nach.
```

## Lizenz

[MIT-Lizenz](LICENSE): Die Digitale Fundkiste darf kostenlos genutzt, angepasst und weitergegeben werden.
Eigene Lizenzen haben die Schriften Nunito und Plus Jakarta Sans (SIL Open Font License, Texte in `static/fonts/`)
und der QR-Code-Baustein `php/static/qrcode.js` von Kazuhiko Arase (MIT).
