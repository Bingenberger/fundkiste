import re
import unittest
from pathlib import Path

from basis import PHP, UNTERORDNER, WEB, Browser, Fundkiste


class ApiHilfe:
    def setUp(self):
        super().setUp()
        self.anlegen()
        self.team = {"X-Team-Key": self.key}

    def api(self, pfad, **kw):
        return self.b.post("index.php?r=" + pfad, **kw)

    def liste(self, was="items", team=False):
        r = self.b.anfrage("index.php?r=/api/" + was, headers=self.team if team else {})
        self.assertEqual(r.status, 200, r.text)
        return r.json()

    def neu(self, foto=None, name="fund.jpg", **felder):
        return self.api("/api/items", felder={"category": "jacke", **felder}, headers=self.team,
                        dateien={"photo": (name, foto)} if foto else None)


class Api(ApiHilfe, Fundkiste):
    def test_fund_anlegen_und_abholen(self):
        r = self.neu(note="  blau <b>  ")
        self.assertEqual(r.status, 201, r.text)
        fund = r.json()
        self.assertEqual((fund["category"], fund["note"], fund["status"], fund["photo"]), ("jacke", "blau <b>", "offen", None))
        self.assertRegex(fund["created_at"], r"^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\.\d{6}\+00:00$")
        melden = f"/api/items/{fund['id']}/abholmeldung"
        self.assertEqual(self.api(melden, js={"claimed_by": "Mia 2a"}).status, 200)
        self.assertEqual(self.api(melden, js={}).status, 409)
        self.assertEqual(self.api(f"/api/items/{fund['id']}/zurueck", headers=self.team).status, 200)
        self.assertEqual(self.liste(team=True)[0]["claimed_by"], "")
        self.assertEqual(self.api(f"/api/items/{fund['id']}/abgeholt", headers=self.team).status, 200)
        self.assertEqual(self.liste(), [])
        self.assertEqual(self.api("/api/items/gibtsnicht/abholmeldung", js={}).status, 404)

    def test_neueste_zuerst_und_filter(self):
        a, b = self.neu(note="alt").json()["id"], self.neu(note="neu", category="hose").json()["id"]
        self.assertEqual([i["id"] for i in self.liste()], [b, a])
        self.assertEqual([i["id"] for i in self.b.get("index.php?r=/api/items&cat=hose").json()], [b])

    def test_team_wege_ohne_schluessel_403(self):
        for pfad in ("/api/items", "/api/items/x/abgeholt", "/api/items/x/zurueck", "/api/requests/x/erledigt", "/api/reset"):
            for headers in ({}, {"X-Team-Key": "falsch-falsch-falsch"}):
                self.assertEqual(self.api(pfad, felder={"category": "jacke"}, headers=headers).status, 403, pfad)
        for pfad in ("/api/items/x", "/api/requests/x"):
            self.assertEqual(self.api(pfad, headers={"X-Methode": "DELETE"}).status, 403)

    def test_unbekannter_weg_404(self):
        self.assertEqual(self.b.get("index.php?r=/api/gibtsnicht").status, 404)

    def test_ungueltige_eingaben_400(self):
        self.assertEqual(self.neu(category="quatsch").status, 400)
        self.assertEqual(self.api("/api/requests", js={"text": "  "}).status, 400)
        self.assertEqual(self.api("/api/requests", js={"text": ["liste"]}).status, 400)

    def test_loeschen_entfernt_foto(self):
        fund = self.neu(self.bild(50, 50)).json()
        self.assertEqual(self.b.get(fund["photo"]).status, 200)
        self.assertEqual(self.api(f"/api/items/{fund['id']}", headers={**self.team, "X-Methode": "DELETE"}).status, 200)
        self.assertEqual(self.b.get(fund["photo"]).status, 404)
        self.assertEqual(self.sh(f"ls {self.ordner}/photos"), b"")

    def test_suchanzeige(self):
        lang = "ü" * 600
        r = self.api("/api/requests", js={"text": lang, "category": "quatsch", "contact": "Köhler 2b"})
        self.assertEqual(r.status, 201, r.text)
        self.assertEqual((r.json()["text"], r.json()["category"]), ("ü" * 500, None))
        rid = r.json()["id"]
        self.assertEqual(self.api(f"/api/requests/{rid}/erledigt", headers=self.team).status, 200)
        self.assertEqual(self.liste("requests"), [])

    def test_contact_nur_team(self):
        r = self.api("/api/requests", js={"text": "Mütze", "contact": "Köhler 2b"})
        self.assertNotIn("contact", r.json())
        self.assertNotIn("contact", self.liste("requests")[0])
        self.assertEqual(self.liste("requests", team=True)[0]["contact"], "Köhler 2b")

    def test_claimed_by_nur_team(self):
        fund = self.neu().json()
        self.api(f"/api/items/{fund['id']}/abholmeldung", js={"claimed_by": "Mia 2a"})
        self.assertNotIn("claimed_by", self.liste()[0])
        self.assertEqual(self.liste(team=True)[0]["claimed_by"], "Mia 2a")

    def test_reset(self):
        self.neu(self.bild(50, 50))
        self.api("/api/requests", js={"text": "x"})
        self.assertEqual(self.api("/api/reset", headers=self.team).status, 200)
        self.assertEqual((self.liste(), self.liste("requests")), ([], []))
        self.assertEqual(self.sh(f"ls {self.ordner}/photos"), b"")

    def test_frist_loescht_eintrag_und_foto(self):
        foto = self.neu(self.bild(50, 50), note="uralt").json()["photo"]
        self.neu(note="frisch")
        self.api("/api/requests", js={"text": "uralt"})
        self.sql("UPDATE items SET created_at='2000-01-01T00:00:00+00:00' WHERE note='uralt'",
                 "UPDATE requests SET created_at='2000-01-01T00:00:00+00:00'")
        self.assertEqual(len(self.liste()), 2)      # in dieser Stunde wurde schon aufgeraeumt
        self.sh(f"touch -d '2 hours ago' {self.ordner}/aufgeraeumt")
        self.assertEqual([i["note"] for i in self.liste()], ["frisch"])
        self.assertEqual(self.liste("requests"), [])
        self.assertEqual(self.b.get(foto).status, 404)


class Fotos(ApiHilfe, Fundkiste):
    def groesse(self, pfad):
        """Breite, Hoehe und Farbe oben links des ausgelieferten Fotos."""
        r = self.b.get(pfad)
        self.assertEqual((r.status, r.headers["Content-Type"]), (200, "image/jpeg"))
        aus = self.sh('php -r \'$i=imagecreatefromstring(stream_get_contents(STDIN));'
                      '$f=function($x,$y)use($i){return (imagecolorat($i,$x,$y)>>16)>128?"rot":"blau";};'
                      '$b=imagesx($i);$h=imagesy($i);echo "$b $h ",$f(5,5)," ",$f($b-5,$h-5);\'', eingabe=r.body).decode().split()
        return int(aus[0]), int(aus[1]), aus[2], aus[3], r.body

    def test_foto_1400_ohne_exif(self):
        b, h, links, rechts, roh = self.groesse(self.neu(self.bild(3000, 2000, orientierung=1)).json()["photo"])
        self.assertEqual((b, h, links, rechts), (1400, 933, "rot", "blau"))
        self.assertNotIn(b"Exif", roh)

    def test_foto_gedreht(self):
        # links rot: nach 90 Grad im Uhrzeigersinn liegt Rot oben, bei 8 unten, bei 3 rechts
        for lage, erwartet in ((6, (200, 300, "rot", "blau")), (8, (200, 300, "blau", "rot")), (3, (300, 200, "blau", "rot")),
                               (2, (300, 200, "blau", "rot")), (5, (200, 300, "rot", "blau")), (7, (200, 300, "blau", "rot"))):
            r = self.neu(self.bild(300, 200, orientierung=lage))
            self.assertEqual(self.groesse(r.json()["photo"])[:4], erwartet, lage)

    def test_png_und_webp(self):
        for art in ("png", "webp"):
            self.assertEqual(self.neu(self.bild(80, 60, art), "x." + art).status, 201, art)

    def test_kein_bild_400(self):
        r = self.neu(b"<?php echo 1;", "x.php")
        self.assertEqual(r.status, 400)
        self.assertEqual(self.liste(), [])

    def test_ueber_40_megapixel_400(self):
        self.assertEqual(self.neu(self.bild(7000, 6000, "png"), "x.png").status, 400)

    def test_knapper_speicher_gibt_meldung(self):
        """Hoster mit festem kleinem Speicherlimit: Meldung statt Absturz."""
        self.assertIn("zu groß", self.php('ini_set("memory_limit","24M"); try { foto_speicher_pruefen(6000, 6000, 24<<20); echo "ok"; }'
                                          ' catch (BildFehler $e) { echo $e->getMessage(); }'))

    def test_upload_zu_gross(self):
        r = self.neu(b"\xff" * (9 << 20))           # ueber post_max_size: PHP verwirft alle Felder
        self.assertEqual(r.status, 413)
        self.assertIn("Das Foto ist zu groß", r.json()["error"])
        r = self.neu(b"\xff" * (3 << 20))           # ueber upload_max_filesize
        self.assertEqual(r.status, 413)

    def test_foto_name_kann_nicht_ausbrechen(self):
        for name in ("../team_key.txt", "..%2Fteam_key.txt", ".", "gibtsnicht.jpg"):
            self.assertEqual(self.b.get("index.php?foto=" + name).status, 404, name)


class Seiten(Fundkiste):
    def test_eltern_und_teamseite(self):
        self.anlegen("O'Brien & Söhne <b>")
        for pfad in ("", "index.php", f"?team={self.key}"):
            r = self.b.get(pfad)
            self.assertEqual(r.status, 200)
            self.assertIn("O&#039;Brien &amp; Söhne &lt;b&gt;", r.text)
            self.assertEqual(r.headers["Referrer-Policy"], "no-referrer")
            self.assertNotIn("X-Powered-By", r.headers)
        self.assertIn("sieht nur das Team", self.b.get().text)
        self.assertNotIn(self.key, self.b.get().text)
        self.assertEqual(self.b.get("?team=falsch-falsch-falsch").status, 404)
        self.assertEqual(self.b.get("?team[]=x").status, 404)

    def test_verlinkte_dateien_sind_vorhanden(self):
        self.anlegen()
        for seite in ("", f"?team={self.key}"):
            verweise = re.findall(r'(?:src|href)="(static/[^"]+)"', self.b.get(seite).text)
            self.assertGreater(len(verweise), 4)
            for v in verweise:
                self.assertEqual(self.b.get(v).status, 200, v)
        for v in re.findall(r"url\(['\"]?([^'\")]+)", self.b.get("static/schriften.css").text):
            self.assertEqual(self.b.get("static/" + v).status, 200, v)

    def test_keine_google_adresse(self):
        for p in (PHP / "build" / "fundkiste").rglob("*"):
            if p.suffix in (".php", ".js", ".css"):
                self.assertNotRegex(p.read_text("utf-8"), r"googleapis|gstatic", str(p))

    def test_unterordner(self):
        self.sh(f"cd {WEB}{UNTERORDNER} && php -r 'require \"lib/alles.php\"; daten_anlegen([\"schule\"=>\"U\"], \"ein-gutes-passwort\");'")
        key = self.sh(f"cat {WEB}{UNTERORDNER}/daten-*/team_key.txt").decode()
        b = Browser(self.basis + UNTERORDNER[1:] + "/")
        r = b.post("index.php?r=/api/items", {"category": "hose"}, {"photo": ("a.jpg", self.bild(40, 40))}, headers={"X-Team-Key": key})
        self.assertEqual(r.status, 201, r.text)
        self.assertEqual(b.get(r.json()["photo"]).status, 200)
        r = b.get(f"team/{key}")                    # Adresse der Python-Version
        self.assertEqual(r.url, f"{b.basis}?team={key}")
        self.assertEqual(r.status, 200)

    def test_alte_team_adresse(self):
        self.anlegen()
        for pfad in (f"team/{self.key}", f"team/{self.key}/"):
            r = self.b.get(pfad)
            self.assertEqual((r.status, r.url), (200, f"{self.basis}?team={self.key}"))
        self.assertEqual(self.b.get("team/falsch-falsch-falsch").status, 404)

    def test_bausteine_direkt_aufgerufen_geben_nichts_aus(self):
        self.anlegen()
        for ordner in ("lib", "seiten"):
            for p in (PHP / ordner).glob("*.php"):
                self.assertEqual(self.b.get(f"{ordner}/{p.name}").body, b"", p.name)

    def test_datenfehler_zeigt_verstaendliche_seite(self):
        self.anlegen()
        self.sql("PRAGMA user_version=9")
        r = self.b.get("index.php?r=/api/items")
        self.assertEqual(r.status, 500)
        self.assertIn("neueren Fassung", r.json()["error"])


if __name__ == "__main__":
    unittest.main()
