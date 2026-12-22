import html
import re
import unittest

from basis import PASSWORT, UNTERORDNER, WEB, Fundkiste, feld


class Einrichtung(Fundkiste):
    def einrichten(self, dateien=None, **felder):
        return self.b.post("", {"aktion": "einrichten", "schule": "Testschule", "aufbewahrung": "60",
                                "passwort": PASSWORT, "passwort2": PASSWORT, **felder}, dateien)

    def ordner_liste(self):
        return self.sh("ls -d daten-* 2>/dev/null || true").decode().split()

    def test_ohne_einrichtung_kommt_assistent(self):
        for pfad in ("", "?team=egal-egal-egal", "?verwaltung"):
            r = self.b.get(pfad)
            self.assertEqual(r.status, 200)
            self.assertIn('name="passwort2"', r.text)
        self.assertNotIn("Niederkassel", r.text)
        self.assertEqual(self.b.get("index.php?r=/api/items").status, 503)
        self.assertEqual(self.ordner_liste(), [])

    def test_einrichtung(self):
        r = self.einrichten(schule="O'Brien & Söhne <b>", aufbewahrung="90")
        self.assertEqual(r.status, 200, r.text)
        ordner, = self.ordner_liste()
        key = self.sh(f"cat {ordner}/team_key.txt").decode()
        self.assertIn(f'href="?team={key}"', r.text)
        self.assertIn(f'data-qr="?team={key}"', r.text)
        self.assertIn('href="?verwaltung"', r.text)
        self.assertEqual(self.php('echo config()["schule"], "|", config()["aufbewahrung"];'), "O'Brien & Söhne <b>|90")
        self.assertIn("O&#039;Brien &amp; Söhne &lt;b&gt;", self.b.get().text)
        self.assertNotIn(PASSWORT, self.sh(f"cat {ordner}/config.php").decode())

    def test_kurzes_oder_ungleiches_passwort(self):
        for felder, text in (({"passwort": "kurz", "passwort2": "kurz"}, "mindestens 10 Zeichen"),
                             ({"passwort2": PASSWORT + "x"}, "stimmen nicht überein"),
                             ({"schule": "  "}, "Namen der Schule")):
            r = self.einrichten(**{"schule": "Schule \"Süd\"", **felder})
            self.assertIn(text, r.text)
            self.assertEqual(self.ordner_liste(), [])
            if "schule" not in felder:
                self.assertEqual(html.unescape(feld(r.text, "schule")), 'Schule "Süd"')

    def test_einrichtung_danach_gesperrt(self):
        self.einrichten()
        vorher = self.sh("cat daten-*/config.php")
        r = self.einrichten(schule="Fremde")
        self.assertNotIn("Fremde", r.text)
        self.assertEqual((len(self.ordner_liste()), self.sh("cat daten-*/config.php")), (1, vorher))

    def test_nicht_beschreibbar_zeigt_hilfe(self):
        self.sh(f"chown root {WEB} && chmod 755 {WEB}", root=True)
        try:
            r = self.b.get()
            self.assertIn("Schreibrechte", r.text)
            self.assertNotIn('name="passwort2"', r.text)
        finally:
            self.sh(f"chown www-data {WEB}", root=True)

    def test_logo_wird_neu_kodiert(self):
        r = self.einrichten({"logo": ("logo.jpg", self.bild(1200, 600, orientierung=1))})
        self.assertEqual(r.status, 200)
        src = html.unescape(re.search(r'class="brand-logo" src="([^"]+)"', self.b.get().text).group(1))
        logo = self.b.get(src)
        self.assertEqual((logo.status, logo.headers["Content-Type"], logo.body[:4]), (200, "image/png", b"\x89PNG"))
        self.assertEqual(self.sh("php -r 'echo implode(\"x\", array_slice(getimagesizefromstring(stream_get_contents(STDIN)),0,2));'",
                                 eingabe=logo.body), b"600x300")

    def test_kaputtes_logo_richtet_nichts_ein(self):
        r = self.einrichten({"logo": ("logo.png", b"kein bild")})
        self.assertIn("JPG, PNG", r.text)
        self.assertEqual(self.ordner_liste(), [])

    def test_ohne_logo_kein_bild(self):
        self.einrichten()
        self.assertNotIn("brand-logo", self.b.get().text)
        self.assertEqual(self.b.get("?logo=1").status, 404)

    def test_zu_grosse_datei(self):
        r = self.einrichten({"logo": ("logo.png", b"\xff" * (9 << 20))})
        self.assertIn("zu groß", r.text)
        self.assertEqual(self.ordner_liste(), [])

    def test_qr_seite_nur_mit_schluessel(self):
        self.anlegen()
        r = self.b.get(f"?team={self.key}&qr")
        self.assertEqual(r.status, 200)
        self.assertIn(f'data-qr="?team={self.key}"', r.text)
        self.assertEqual(self.b.get("?team=falsch-falsch-falsch&qr").status, 404)


if __name__ == "__main__":
    unittest.main()
