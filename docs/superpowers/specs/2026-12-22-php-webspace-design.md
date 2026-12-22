# Fundkiste für normalen Webspace (PHP) – Entwurf

## Ziel und Grund
Schulen ohne eigenen Server und ohne IT-Fachleute sollen die Fundkiste auf ihrem vorhandenen
PHP-Webspace betreiben können. Vorgabe: Die PHP-Version entsteht **parallel** zur Python-Version
und ist **sehr einfach zu administrieren**, auch für Menschen, die sonst wenig mit IT zu tun haben.

**Maßstab:** Wer eine Datei per FTP hochladen kann, schafft Einrichtung und Betrieb ohne Hilfe:
keine Konfigurationsdatei, keine Kommandozeile, keine Datenbank beim Hoster.

**Nicht-Ziele:** Änderungen an der Python-Version, am Container oder an dessen Release-Ablauf;
MySQL; Benutzerkonten; Kategorien im Browser bearbeiten; Selbst-Update aus dem Internet.

## Ansätze
1. **PHP parallel im Ordner `php/` (gewählt).** Die Plattform bleibt unberührt; der Serverteil ist doppelt zu pflegen.
2. PHP ersetzt Python: nur ein Code, aber der Container müsste umgestellt werden. Vom Auftraggeber verworfen.

Um doppelte Pflege klein zu halten, übernimmt das ZIP `style.css`, `icons.js`, `eltern.js`, `team.js`
und `logo.png` unverändert aus `static/`. Eine kleine Brücke im Browser übersetzt deren API-Adressen.

## Einrichtung
1. ZIP entpacken, Ordner hochladen (Hauptverzeichnis oder Unterordner).
2. Adresse öffnen. Jede Prüfung zeigt grün oder rot, bei Rot mit einem Satz, was beim Hoster zu tun ist.
3. Schulname, optional Logo, Verwaltungspasswort (zweimal, mindestens 10 Zeichen); Aufbewahrung ist auf 60 Tage voreingestellt.
4. Fertig-Seite: Elternadresse, Team-Link, QR-Code zum Drucken, Link zur Verwaltung. Die Einrichtung ist danach gesperrt.

Alternativ lässt sich in Schritt 3 eine Sicherung einspielen.

## Verwaltung (`?verwaltung`, eigenes Passwort)
Eine Seite, Alltagssprache, je Aufgabe ein Kasten:

    Fundkiste · Verwaltung                          [Abmelden]
    ● Alles in Ordnung            Letzte Sicherung: vor 12 Tagen
    Team-Zugang     [QR-Code drucken]  [Neuen Team-Link erzeugen]
    Einstellungen   Schulname, Logo, Aufbewahrung   [Speichern]
    Sicherung       [Herunterladen]  [Einspielen …]
    Passwort        [Ändern]

- Neuer Team-Link: Rückfrage „Der alte QR-Code funktioniert dann nicht mehr“.
- Einspielen ersetzt alles, nach Rückfrage. Vorher wird der jetzige Stand automatisch gesichert;
  eine ungültige Datei verändert nichts.
- Der Zustand nennt Probleme samt Lösung: kein HTTPS, Ordner nicht beschreibbar, Datenordner von außen
  lesbar, letzte Sicherung älter als 30 Tage.
- Passwort vergessen: per FTP im Datenordner `passwort-vergessen.txt` mit dem neuen Passwort anlegen.
  Beim nächsten Öffnen der Anmeldung wird es übernommen und die Datei gelöscht.
- Update: neues ZIP darüberkopieren. Daten sind nicht im ZIP und bleiben erhalten. Datenbankänderungen
  laufen von selbst, vorher wird die Datenbank kopiert.

## Eltern und Team
Funktionen, Aussehen, Kategorien und Regeln wie in der Python-Version. Zwei Unterschiede:
- „Name / Klasse“ einer Suchanzeige geht nur an das Team; das Formular sagt das.
- Schriften liegen lokal; es gibt keine Verbindung zu Google.

## Technik und Sicherheit
- PHP ab 8.1 mit `pdo_sqlite` und `gd` (JPEG). `zip` nur für Sicherungen, `exif` optional. Kein Composer.
- Adressen über `index.php?…`, daher ohne Rewrite nutzbar. Mit Apache-Rewrite gehen auch alte `/team/<Schlüssel>`-Adressen.
- Daten in `daten-<32 Hex-Zeichen>/`: `fundkiste.db`, `photos/`, `team_key.txt`, `config.php`.
  Schutz doppelt: `.htaccess` und nicht erratbarer Name (für Server, die `.htaccess` ignorieren).
- SQLite mit `journal_mode=DELETE`, weil WAL auf Netzlaufwerken von Hostern unzuverlässig ist. Tabellen und `user_version=1` wie in Python.
- Das Sicherungs-ZIP hat das Format des Python-Ordners `data/`; so gelingt der Umzug samt Team-Schlüssel.
- Fotos: neu kodiert als JPEG, höchstens 1400 px, Qualität 82, ohne EXIF; höchstens 12 MB und 40 Megapixel.
- Verwaltung: `password_hash`, Sitzungscookie HttpOnly/SameSite=Strict, CSRF-Token, 15 Minuten Sperre je IP nach 5 Fehlversuchen.
- `Referrer-Policy: no-referrer`, da der Team-Schlüssel in der Adresse steht. In den Zugriffsprotokollen des Hosters bleibt er sichtbar.
- Zwischen Hochladen und Einrichtung könnte ein Fremder schneller sein. Die Anleitung sagt deshalb: direkt nach dem Hochladen einrichten.

## Ergänzungen nach der Schlussprüfung
- Einspielen gelingt auch über eine unlesbare Datenbank; deren Dateien bleiben 30 Tage im Datenordner. Der Zustand meldet unlesbare Einträge und fehlenden Team-Zugang.
- Aufgehoben werden die letzten drei Stände vor dem Einspielen, höchstens 30 Tage; „Fundkiste komplett zurücksetzen“ löscht sie mit.
- Enthält eine Sicherung Einträge jenseits der Aufbewahrungszeit, wird das automatische Löschen angehalten, bis in den Einstellungen eine Zeit gespeichert wird.
- Beschädigte Fotos werden ausgelassen und gezählt, statt die ganze Sicherung abzulehnen.
- Läuft PHP unter einem anderen Benutzer als FTP, gehören `passwort-vergessen.txt` und `wiederherstellen.zip` in den Hauptordner. Die Oberfläche nennt den richtigen Ordner; Apache liefert beide Dateien nicht aus.
