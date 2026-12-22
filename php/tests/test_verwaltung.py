import io
import json
import re
import time
import unittest
import zipfile

from basis import PASSWORT, WEB, Browser, Fundkiste, feld
from test_speicher import ALT


class Hilfe:
    def setUp(self):
        super().setUp()
        self.anlegen()

    def anmelden(self, passwort=PASSWORT, b=None):
        return (b or self.b).post("?verwaltung", {"aktion": "anmelden", "passwort": passwort})

    def aktion(self, aktion, dateien=None, **felder):
        csrf = feld(self.b.get("?verwaltung").text, "csrf")
        return self.b.post("?verwaltung", {"aktion": aktion, "csrf": csrf or "", **felder}, dateien)

    def schluessel(self):
        return self.sh("cat daten-*/team_key.txt").decode().strip()

    def fund(self, note="blau", foto=True):
        r = self.b.post("index.php?r=/api/items", {"category": "jacke", "note": note},
                        {"photo": ("a.jpg", self.bild(60, 40))} if foto else None, headers={"X-Team-Key": self.schluessel()})
        self.assertEqual(r.status, 201, r.text)
        return r.json()

    def bestand(self):
        """Alles, was beim Einspielen erhalten oder ersetzt wird."""
        return (self.sql("SELECT * FROM items ORDER BY id"), self.sql("SELECT * FROM requests ORDER BY id"),
                self.schluessel(), self.sh("cd daten-*/photos && md5sum *.jpg 2>/dev/null || true"))


class Verwaltung(Hilfe, Fundkiste):
    def test_verwaltung_ohne_anmeldung(self):
        r = self.b.get("?verwaltung")
        self.assertIn('value="anmelden"', r.text)
        self.assertNotIn(self.key, r.text)
        for aktion in ("neuer_link", "sicherung", "einstellungen", "einspielen", "vorherige_sicherung"):
            r = self.b.post("?verwaltung", {"aktion": aktion, "schule": "X", "aufbewahrung": "60"})
            self.assertIn('value="anmelden"', r.text, aktion)
        self.assertEqual(self.schluessel(), self.key)

    def test_anmelden_und_abmelden(self):
        self.assertIn("Falsches Passwort", self.anmelden("falsch-falsch").text)
        self.assertIn("Team-Zugang", self.anmelden().text)
        r = self.aktion("abmelden").text
        self.assertIn('value="anmelden"', r)
        self.assertIn("Abgemeldet.", r)
        self.assertNotIn("Abgemeldet.", self.anmelden().text)
        self.aktion("abmelden")
        self.assertIn('value="anmelden"', self.b.get("?verwaltung").text)

    def test_cookie_eigenschaften(self):
        cookie = self.b.get("?verwaltung").headers["Set-Cookie"]
        self.assertIn("HttpOnly", cookie)
        self.assertIn("SameSite=Strict", cookie)
        self.assertNotIn("Set-Cookie", self.b.get("").headers)      # Elternseite ohne Cookies

    def test_csrf_403(self):
        self.anmelden()
        r = self.b.post("?verwaltung", {"aktion": "neuer_link", "csrf": "falsch"})
        self.assertEqual(r.status, 403)
        self.assertEqual(self.schluessel(), self.key)

    def test_sperre_nach_5(self):
        for _ in range(5):
            self.anmelden("falsch-falsch")
        self.assertIn("15 Minuten", self.anmelden().text)
        self.sh(f"php -r '$p=\"{self.ordner}/sperre.json\";$s=json_decode(file_get_contents($p),true);"
                "foreach($s as &$e)$e[\"bis\"]=time()-1;file_put_contents($p,json_encode($s));'")
        self.assertIn("Team-Zugang", self.anmelden().text)

    def test_einstellungen(self):
        self.anmelden()
        r = self.aktion("einstellungen", {"logo": ("l.png", self.bild(30, 30, "png"))}, schule="Neue Schule", aufbewahrung="0")
        self.assertIn("Gespeichert", r.text)
        self.assertEqual(self.php('echo config()["schule"], config()["aufbewahrung"];'), "Neue Schule0")
        self.assertIn("brand-logo", self.b.get().text)
        self.aktion("einstellungen", schule="Neue Schule", aufbewahrung="0")
        self.assertIn("brand-logo", self.b.get().text)          # ohne neue Datei bleibt das Logo
        self.aktion("einstellungen", schule="Neue Schule", aufbewahrung="0", logo_entfernen="1")
        self.assertNotIn("brand-logo", self.b.get().text)
        self.assertIn("Namen der Schule", self.aktion("einstellungen", schule="", aufbewahrung="0").text)

    def test_abholhinweis_und_pflichtlinks(self):
        vorher = self.b.get().text
        self.assertNotIn("Impressum", vorher)                  # ohne Angaben (auch nach einem Update) erscheint nichts
        self.assertNotIn("abholhinweis", vorher)
        self.anmelden()
        self.aktion("einstellungen", schule="S", aufbewahrung="60", abholung="Sekretariat, 8 bis 12 Uhr <b>",
                    impressum="www.schule.example/impressum", datenschutz="https://schule.example/ds?a=1&b=2")
        seite = self.b.get().text
        self.assertEqual(seite.count("Sekretariat, 8 bis 12 Uhr &lt;b&gt;"), 2)      # Liste und Abholmeldung
        self.assertIn('href="https://www.schule.example/impressum"', seite)
        self.assertIn('href="https://schule.example/ds?a=1&amp;b=2"', seite)
        self.assertIn('value="www.schule.example/impressum"'.replace("www", "https://www"), self.b.get("?verwaltung").text)
        self.aktion("einstellungen", schule="S", aufbewahrung="60", abholung="", impressum="", datenschutz="")
        self.assertNotIn("Impressum", self.b.get().text)

    def test_unbrauchbare_links_werden_abgelehnt(self):
        self.anmelden()
        for link in ("javascript:alert(1)", "siehe Homepage", "https://", "ftp://schule.example/x", "impressum"):
            r = self.aktion("einstellungen", schule="Neu", aufbewahrung="60", impressum=link)
            self.assertIn("vollständige Adresse", r.text, link)
            self.assertEqual(self.php('echo config()["schule"];'), "Testschule", link)

    def test_neuer_team_link(self):
        self.anmelden()
        self.aktion("neuer_link")
        neu = self.schluessel()
        self.assertNotEqual(neu, self.key)
        self.assertEqual((self.b.get("?team=" + self.key).status, self.b.get("?team=" + neu).status), (404, 200))

    def test_passwort_aendern_meldet_andere_ab(self):
        anderer = Browser(self.basis)
        self.anmelden()
        self.anmelden(b=anderer)
        neu = "ganz-neues-passwort"
        self.assertIn("bisherige Passwort", self.aktion("passwort", bisher="falsch", passwort=neu, passwort2=neu).text)
        self.assertIn("geändert", self.aktion("passwort", bisher=PASSWORT, passwort=neu, passwort2=neu).text)
        self.assertIn("Team-Zugang", self.b.get("?verwaltung").text)
        self.assertIn('value="anmelden"', anderer.get("?verwaltung").text)
        self.assertIn("Falsches Passwort", self.anmelden(b=anderer).text)
        self.assertIn("Team-Zugang", self.anmelden(neu, b=anderer).text)

    def test_passwort_vergessen_datei(self):
        for name, inhalt in (("passwort-vergessen.txt", b"\xef\xbb\xbfneu-per-ftp-1\r\n"),
                             ("passwort-vergessen.txt.txt", b"neu-per-ftp-2")):
            self.sh(f"cat > {self.ordner}/{name}", eingabe=inhalt)
            self.assertIn("neue Passwort", self.b.get("?verwaltung").text)
            self.assertNotIn(name, self.sh(f"ls {self.ordner}").decode())
            self.assertIn("Team-Zugang", self.anmelden(inhalt.decode("utf-8-sig").strip()).text)
            self.aktion("abmelden")
        self.sh(f"cat > {self.ordner}/passwort-vergessen.txt", eingabe=b"kurz")
        self.assertIn("mindestens 10 Zeichen", self.b.get("?verwaltung").text)
        self.assertIn("Team-Zugang", self.anmelden("neu-per-ftp-2").text)

    def test_zustand(self):
        self.anmelden()
        r = self.b.get("?verwaltung").text
        self.assertIn("https://", r)                             # Test laeuft ohne Verschluesselung
        self.assertIn(f'data-probe="{self.ordner}/probe.txt"', r)
        self.assertNotIn("letzte Sicherung ist", r)
        self.php('$c=config(); $c["eingerichtet"]=time()-31*86400; config_speichern($c);')
        self.assertIn("Noch keine Sicherung", self.b.get("?verwaltung").text)
        self.php('$c=config(); $c["letzte_sicherung"]=time()-40*86400; config_speichern($c);')
        self.assertIn("vor 40 Tagen", self.b.get("?verwaltung").text)

    def test_fehlender_team_schluessel_sperrt_verwaltung_nicht_aus(self):
        self.anmelden()
        self.sh(f"rm {self.ordner}/team_key.txt")
        self.assertEqual(self.b.get("?verwaltung").status, 200)
        self.aktion("neuer_link")
        self.assertEqual(self.b.get("?team=" + self.schluessel()).status, 200)


class SicherungHilfe(Hilfe):
    def setUp(self):
        super().setUp()
        self.anmelden()

    def herunterladen(self):
        r = self.aktion("sicherung")
        self.assertEqual((r.status, r.headers["Content-Type"]), (200, "application/zip"), r.text[:300])
        return r.body

    def einspielen(self, roh, name="s.zip"):
        return self.aktion("einspielen", {"sicherung": (name, roh)})

    def packen(self, **dateien):
        puffer = io.BytesIO()
        with zipfile.ZipFile(puffer, "w") as z:
            for name, inhalt in dateien["dateien"]:
                z.writestr(name, inhalt)
        return puffer.getvalue()

    def alte_dateien(self, sql, wal=False):
        """fundkiste.db (und -wal) wie von der Python-Version; bei wal bleibt die Verbindung bis zum Kopieren offen."""
        self.sh("rm -rf /tmp/alt && mkdir /tmp/alt")
        self.sh("cat > /tmp/alt/x.sql", eingabe=sql.encode())
        self.sh("""php -r '$d=new PDO("sqlite:/tmp/alt/q.db"); """ + ('$d->query("PRAGMA journal_mode=WAL");' if wal else "") +
                """$d->exec(file_get_contents("/tmp/alt/x.sql")); copy("/tmp/alt/q.db","/tmp/alt/fundkiste.db");"""
                """@copy("/tmp/alt/q.db-wal","/tmp/alt/fundkiste.db-wal");'""")
        return [(n, self.sh("cat /tmp/alt/" + n)) for n in (["fundkiste.db", "fundkiste.db-wal"] if wal else ["fundkiste.db"])]


class Sicherung(SicherungHilfe, Fundkiste):
    def test_sicherung_rundreise(self):
        self.fund("eins")
        self.fund("zwei", foto=False)
        self.b.post("index.php?r=/api/requests", js={"text": "Mütze", "contact": "2b"})
        vorher = self.bestand()
        roh = self.herunterladen()
        self.assertIn("heute", self.b.get("?verwaltung").text)
        self.b.post("index.php?r=/api/reset", headers={"X-Team-Key": self.key})
        self.aktion("neuer_link")
        self.assertNotEqual(self.bestand(), vorher)
        self.assertIn("eingespielt", self.einspielen(roh).text)
        self.assertEqual(self.bestand(), vorher)
        reste = self.sh(f"ls {self.ordner}").decode().split()
        self.assertFalse([n for n in reste if re.search(r"^(neu|alt|tmp)", n)], reste)

    def test_vorheriger_stand_ist_abrufbar(self):
        roh = self.herunterladen()
        self.fund("erst nach der Sicherung")
        danach = self.bestand()
        self.einspielen(roh)
        self.assertEqual(self.bestand()[0], [])
        r = self.aktion("vorherige_sicherung")
        self.assertEqual(r.headers["Content-Type"], "application/zip")
        self.einspielen(r.body)
        self.assertEqual(self.bestand(), danach)

    def test_sicherung_ohne_passwort_hash(self):
        self.fund()
        namen = zipfile.ZipFile(io.BytesIO(self.herunterladen())).namelist()
        self.assertEqual(sorted(re.sub(r"[0-9a-f]{32}", "X", n) for n in namen), ["fundkiste.db", "photos/X.jpg", "team_key.txt"])

    def test_python_daten(self):
        foto = self.bild(20, 20)
        dateien = self.alte_dateien(ALT + "UPDATE items SET photo='f1.jpg'; INSERT INTO requests VALUES "
                                    "('r1','Mütze',NULL,'','2099-01-01T00:00:00+00:00','offen');", wal=True)
        self.assertGreater(len(dateien[1][1]), 0)
        roh = self.packen(dateien=[("data/" + n, i) for n, i in dateien] + [
            ("data/team_key.txt", "AbCdEfGhIjKl\n"), ("data/photos/f1.jpg", foto),
            ("__MACOSX/data/photos/._f1.jpg", b"mac"), ("data/.DS_Store", b"mac"), ("data/.schema.lock", b"")])
        self.assertIn("eingespielt", self.einspielen(roh).text)
        self.assertEqual(self.b.get("?team=AbCdEfGhIjKl").status, 200)
        fund, = self.b.get("index.php?r=/api/items").json()
        self.assertEqual((fund["id"], fund["note"]), ("a1", "blau"))
        self.assertEqual(self.b.get(fund["photo"]).body, foto)
        self.assertEqual(self.b.get("index.php?r=/api/requests").json()[0]["text"], "Mütze")


class SicherungFehler(SicherungHilfe, Fundkiste):
    def abgelehnt(self, roh, text):
        self.fund()
        vorher = self.bestand()
        self.assertIn(text, self.einspielen(roh).text)
        self.assertEqual(self.bestand(), vorher)
        self.assertEqual(self.b.get("index.php?r=/api/items").status, 200)

    def test_boeses_zip(self):
        db = self.alte_dateien(ALT)[0]
        self.abgelehnt(self.packen(dateien=[db, ("photos/../../boese.php", "<?php")]), "keine Sicherung")
        self.assertEqual(self.b.get("boese.php").status, 404)

    def test_kaputtes_foto_wird_uebersprungen(self):
        db = self.alte_dateien(ALT)[0]
        r = self.einspielen(self.packen(dateien=[db, ("photos/x.jpg", "<?php echo 1;"), ("photos/leer.jpg", b""), ("photos/gut.jpg", self.bild(9, 9))]))
        self.assertIn("eingespielt", r.text)
        self.assertIn("2 beschädigte Fotos", r.text)
        self.assertEqual(self.sh(f"ls {self.ordner}/photos").decode().split(), ["gut.jpg"])

    def test_defekte_db(self):
        self.abgelehnt(self.packen(dateien=[("fundkiste.db", b"SQLite format 3\0" + b"x" * 5000)]), "beschädigt")

    def test_fremde_db(self):
        self.abgelehnt(self.packen(dateien=self.alte_dateien("CREATE TABLE wp_posts (id INT);")), "passt nicht")

    def test_kein_zip_und_ohne_db(self):
        self.abgelehnt(b"hallo", "keine Sicherung")
        self.abgelehnt(self.packen(dateien=[("urlaub.jpg", b"x")]), "keine Sicherung")

    def test_abgebrochenes_zip(self):
        self.fund()
        self.abgelehnt(self.herunterladen()[:-200], "keine Sicherung")

    def test_zu_grosse_sicherung_nennt_ftp_weg(self):
        r = self.einspielen(b"\0" * (9 << 20))
        self.assertIn("wiederherstellen.zip", r.text)

    def test_einspielen_per_ftp(self):
        self.fund()
        vorher = self.bestand()
        roh = self.herunterladen()
        self.b.post("index.php?r=/api/reset", headers={"X-Team-Key": self.key})
        self.assertNotIn('value="einspielen_ftp"', self.b.get("?verwaltung").text)
        self.sh(f"cat > {self.ordner}/wiederherstellen.zip", eingabe=roh)
        self.assertIn('value="einspielen_ftp"', self.b.get("?verwaltung").text)
        self.assertIn("eingespielt", self.aktion("einspielen_ftp").text)
        self.assertEqual(self.bestand(), vorher)
        self.assertNotIn('value="einspielen_ftp"', self.b.get("?verwaltung").text)

    def test_einrichtung_mit_sicherung(self):
        self.fund()
        vorher = self.bestand()
        roh = self.herunterladen()
        felder = {"aktion": "einrichten", "schule": "Umzug", "aufbewahrung": "60", "passwort": PASSWORT, "passwort2": PASSWORT}
        self.sh("rm -rf daten-*")
        r = self.b.post("", felder, {"sicherung": ("s.zip", b"kaputt")})
        self.assertIn("keine Sicherung", r.text)
        self.assertEqual(self.sh("ls -d daten-* 2>/dev/null || true"), b"")
        r = self.b.post("", felder, {"sicherung": ("s.zip", roh)})
        self.assertIn("Fertig!", r.text)
        self.assertEqual(self.bestand(), vorher)

    def test_einspielen_ueber_defekte_datenbank(self):
        self.fund()
        vorher = self.bestand()
        roh = self.herunterladen()
        self.sh(f"rm {self.ordner}/team_key.txt; head -c 9000 /dev/urandom > {self.ordner}/fundkiste.db; echo x > {self.ordner}/fundkiste.db-journal")
        r = self.b.get("?verwaltung").text
        self.assertIn("Einträge sind nicht lesbar", r)
        self.assertIn("Team-Zugang fehlt", r)
        r = self.einspielen(roh)
        self.assertIn("eingespielt", r.text)
        self.assertEqual(self.bestand(), vorher)
        self.assertIn("fundkiste.db", self.sh(f"ls {self.ordner}/beschaedigt-*/").decode().split())
        self.assertNotIn("fundkiste.db-journal", self.sh(f"ls {self.ordner}").decode().split())
        self.assertNotIn("nicht lesbar", self.b.get("?verwaltung").text)

    def test_mehrmals_einspielen_behaelt_urspruenglichen_stand(self):
        roh = self.herunterladen()
        self.fund("nur hier")
        self.einspielen(roh)
        self.einspielen(roh)
        namen = re.findall(r'name="datei" value="([^"]+)"', self.b.get("?verwaltung").text)
        self.assertEqual(len(namen), 2)
        inhalte = [self.aktion("vorherige_sicherung", datei=n).body for n in namen]
        self.assertEqual([sum("photos/" in x for x in zipfile.ZipFile(io.BytesIO(i)).namelist()) for i in inhalte], [0, 1])
        for _ in range(3):
            self.einspielen(roh)
        self.assertEqual(len(self.sh(f"ls {self.ordner} | grep vor-dem").split()), 3)
        self.assertIn("keinen früheren Stand", self.aktion("vorherige_sicherung", datei="../config.php").text)

    def test_fruehere_staende_verfallen(self):
        roh = self.herunterladen()
        self.einspielen(roh)
        self.sh(f"cd {self.ordner} && cp fundkiste.db fundkiste-vor-update.db && mkdir beschaedigt-x && touch beschaedigt-x/a")
        alte = f"cd {self.ordner} && ls -d vor-dem* fundkiste-vor* beschaedigt* 2>/dev/null | wc -l"
        self.sh(f"cd {self.ordner} && touch -d '2 hours ago' aufgeraeumt")
        self.b.get("")
        self.assertEqual(self.sh(alte).strip(), b"3")
        self.php('$c=config(); $c["aufbewahrung"]=0; config_speichern($c);')
        self.sh(f"cd {self.ordner} && touch -d '31 days ago' vor-dem* fundkiste-vor* beschaedigt-x && touch -d '2 hours ago' aufgeraeumt")
        self.b.get("")
        self.assertEqual(self.sh(alte).strip(), b"0")
        self.einspielen(roh)
        self.b.post("index.php?r=/api/reset", headers={"X-Team-Key": self.key})
        self.assertEqual(self.sh(alte).strip(), b"0")

    def test_alte_eintraege_verschwinden_nicht_sofort(self):
        alt = ALT.replace("2099", "2020")
        roh = self.packen(dateien=self.alte_dateien(alt))
        r = self.einspielen(roh)
        self.assertIn("nie löschen", r.text)
        self.sh(f"touch -d '2 hours ago' {self.ordner}/aufgeraeumt")
        self.assertEqual(len(self.b.get("index.php?r=/api/items").json()), 1)
        self.assertIn("Automatisches Löschen ist angehalten", self.b.get("?verwaltung").text)
        self.aktion("einstellungen", schule="S", aufbewahrung="60")
        self.assertNotIn("angehalten", self.b.get("?verwaltung").text)
        self.sh(f"touch -d '2 hours ago' {self.ordner}/aufgeraeumt")
        self.assertEqual(self.b.get("index.php?r=/api/items").json(), [])

    def test_umzug_ohne_team_schluessel_weist_darauf_hin(self):
        roh = self.packen(dateien=self.alte_dateien(ALT.replace("2099", "2020")))
        self.sh("rm -rf daten-*")
        r = self.b.post("", {"aktion": "einrichten", "schule": "Umzug", "aufbewahrung": "60", "passwort": PASSWORT, "passwort2": PASSWORT},
                        {"sicherung": ("s.zip", roh)})
        self.assertIn("Fertig!", r.text)
        self.assertIn("QR-Codes neu drucken", r.text)
        self.assertIn("nie löschen", r.text)


class Hoster(Hilfe, Fundkiste):
    """Eigenheiten mancher Webspaces."""

    def konfigurieren(self, ini):
        self.sh("cat > /usr/local/etc/php/conf.d/zz-test.ini", eingabe=ini.encode(), root=True)
        self.sh("apache2ctl graceful", root=True)
        soll = ini.split("=")[0].strip()
        for _ in range(50):
            time.sleep(0.1)
            if self.b.get("ini.php?" + soll).text.strip() == ini.split("=")[1].split("\n")[0].strip():
                return
        self.fail("PHP-Einstellung kommt nicht an")

    def setUp(self):
        super().setUp()
        self.sh("cat > ini.php", eingabe=b"<?php echo ini_get(key($_GET));")
        self.addCleanup(self.sh, "rm -f /usr/local/etc/php/conf.d/zz-test.ini; apache2ctl graceful; chown www-data /var/www/html/index.php", root=True)

    def test_gesperrte_funktionen(self):
        self.konfigurieren("disable_functions=set_time_limit,ignore_user_abort,ini_set")
        self.assertEqual(self.b.get("").status, 200)
        self.anmelden()
        self.fund()
        r = self.aktion("sicherung")
        self.assertEqual(r.headers["Content-Type"], "application/zip")
        self.assertIn("eingespielt", self.aktion("einspielen", {"sicherung": ("s.zip", r.body)}).text)

    def test_grenze_und_ftp_weg_bei_der_einrichtung(self):
        self.konfigurieren("upload_max_filesize=64M\npost_max_size=8M")
        self.sh("rm -rf daten-*")
        r = self.b.post("", {"schule": "x"}, {"sicherung": ("s.zip", b"\0" * (9 << 20))})
        self.assertIn("höchstens 8 MB", r.text)
        self.assertIn("ohne Sicherung einrichten", r.text)

    def test_ftp_benutzer_ohne_zugriff_auf_datenordner(self):
        self.sh(f"echo -n 'neu-per-ftp-1' > {WEB}/passwort-vergessen.txt")
        self.assertNotIn("neue Passwort gilt", self.b.get("?verwaltung").text)   # gleicher Benutzer: nur der Datenordner zaehlt
        self.assertEqual(self.b.get("passwort-vergessen.txt").status, 403)
        self.sh(f"chown root {WEB}/index.php", root=True)
        self.assertIn("neue Passwort gilt", self.b.get("?verwaltung").text)
        self.assertEqual(self.sh("ls | grep -c vergessen || true").strip(), b"0")
        self.assertIn("Team-Zugang", self.anmelden("neu-per-ftp-1").text)
        self.fund()
        self.sh("cat > wiederherstellen.zip", eingabe=self.aktion("sicherung").body)
        self.assertEqual(self.b.get("wiederherstellen.zip").status, 403)
        self.assertIn("eingespielt", self.aktion("einspielen_ftp").text)
        self.assertEqual(self.sh("ls | grep -c wiederher || true").strip(), b"0")

    def test_geleertes_passwort_oeffnet_nicht(self):
        self.php('$c=config(); $c["passwort_hash"]=""; config_speichern($c);')
        self.assertIn('value="anmelden"', self.b.get("?verwaltung").text)
        self.php('$c=config(); unset($c["passwort_hash"]); config_speichern($c);')
        self.assertIn('value="anmelden"', self.b.get("?verwaltung").text)


if __name__ == "__main__":
    unittest.main()
