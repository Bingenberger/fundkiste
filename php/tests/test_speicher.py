import json
import re
import unittest

from basis import Fundkiste, _phpstr

ALT = """CREATE TABLE items (id TEXT PRIMARY KEY, category TEXT NOT NULL, note TEXT NOT NULL DEFAULT '',
 photo TEXT, created_at TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'offen');
CREATE TABLE requests (id TEXT PRIMARY KEY, text TEXT NOT NULL, category TEXT, contact TEXT NOT NULL DEFAULT '',
 created_at TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'offen');
INSERT INTO items VALUES ('a1','jacke','blau',NULL,'2099-01-01T00:00:00+00:00','offen');"""


class Speicher(Fundkiste):
    def alte_db(self, sql):
        self.php(f'$p=daten_ordner()."/fundkiste.db"; unlink($p); $d=new PDO("sqlite:$p"); $d->exec({_phpstr(sql)});')

    def test_datenordner_name(self):
        self.assertRegex(self.anlegen(), r"^daten-[0-9a-f]{32}$")
        self.assertGreaterEqual(len(self.key), 32)

    def test_db_nicht_abrufbar(self):
        self.anlegen()
        for datei in ("fundkiste.db", "team_key.txt", "config.php", "probe.txt", ""):
            self.assertEqual(self.b.get(f"{self.ordner}/{datei}").status, 403, datei)

    def test_schema_wie_python(self):
        self.anlegen()
        spalten = {t: {z["name"] for z in self.sql(f"PRAGMA table_info({t})")} for t in ("items", "requests")}
        self.assertEqual(spalten, {
            "items": {"id", "category", "note", "photo", "created_at", "status", "claimed_by"},
            "requests": {"id", "text", "category", "contact", "created_at", "status"}})
        self.assertEqual(self.sql("PRAGMA user_version")[0]["user_version"], 1)
        self.assertEqual(self.sql("PRAGMA journal_mode")[0]["journal_mode"], "delete")

    def test_migration_kopiert_db_vorher(self):
        self.anlegen()
        self.alte_db(ALT)
        self.assertEqual(self.sql("SELECT note, claimed_by FROM items"), [{"note": "blau", "claimed_by": ""}])
        vorher = self.php('$d=new PDO("sqlite:".daten_ordner()."/fundkiste-vor-update.db");'
                          'echo $d->query("PRAGMA user_version")->fetchColumn(), $d->query("SELECT count(*) FROM items")->fetchColumn();')
        self.assertEqual(vorher, "01")

    def test_neuerer_stand_wird_abgelehnt(self):
        self.anlegen()
        self.sql("PRAGMA user_version=2")
        self.assertIn("neuer", self.php('try { db(); } catch (SpeicherFehler $e) { echo $e->getMessage(); }'))

    def test_unbekannte_spalten_werden_abgelehnt(self):
        self.anlegen()
        self.alte_db(ALT + "ALTER TABLE requests ADD COLUMN telefon TEXT;")
        self.assertIn("passt nicht", self.php('try { db(); } catch (SpeicherFehler $e) { echo $e->getMessage(); }'))

    def test_config_rundreise(self):
        self.anlegen("O'Brien & Söhne <?php ?> \"x\"")
        self.assertEqual(self.php('echo config()["schule"];'), "O'Brien & Söhne <?php ?> \"x\"")
        self.assertEqual(self.php('$c=config(); $c["aufbewahrung"]=0; config_speichern($c); echo config()["aufbewahrung"];'), "0")

    def test_kategorien_wie_python(self):
        from pathlib import Path
        app = (Path(__file__).resolve().parents[2] / "app.py").read_text("utf-8")
        python = [list(t) for t in re.findall(r'\{"key": "(\w+)",\s*"label": "([^"]+)",\s*"color": "(#\w+)"\}', app)]
        self.assertEqual(json.loads(self.php('echo json_encode(array_map("array_values", KATEGORIEN));')), python)


if __name__ == "__main__":
    unittest.main()
