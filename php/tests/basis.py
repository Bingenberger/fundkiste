"""Testhilfen: je Testklasse ein frischer Webserver (Apache + PHP), je Test ein leerer Datenstand."""
import json
import os
import re
import subprocess
import time
import unittest
import urllib.error
import urllib.parse
import urllib.request
import uuid
from http.cookiejar import CookieJar
from pathlib import Path

PHP = Path(__file__).resolve().parents[1]
BUILD = PHP / "build" / "fundkiste"
IMAGE = "fk-test:" + os.environ.get("PHP_VERSION", "8.1")
WEB = "/var/www/html"
UNTERORDNER = "/schule/fundkiste"
PASSWORT = "ein-gutes-passwort"


def docker(*args, **kw):
    r = subprocess.run(["docker", *args], capture_output=True, **kw)
    if r.returncode:
        raise RuntimeError(f"docker {args[0]}: {(r.stderr + r.stdout).decode()[-1500:]}")
    return r.stdout


class Antwort:
    def __init__(self, status, headers, body, url):
        self.status, self.headers, self.body, self.url = status, headers, body, url

    @property
    def text(self):
        return self.body.decode("utf-8", "replace")

    def json(self):
        return json.loads(self.body)


class Browser:
    """Kleiner HTTP-Client mit Cookies; folgt Weiterleitungen."""

    def __init__(self, basis):
        self.basis = basis
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(CookieJar()))

    def anfrage(self, pfad, daten=None, headers=None, methode=None):
        req = urllib.request.Request(urllib.parse.urljoin(self.basis, pfad), data=daten,
                                     headers=headers or {}, method=methode)
        try:
            r = self.opener.open(req, timeout=60)
        except urllib.error.HTTPError as e:
            r = e
        with r:
            return Antwort(r.status, r.headers, r.read(), r.url)

    def get(self, pfad="", **headers):
        return self.anfrage(pfad, headers={k.replace("_", "-"): v for k, v in headers.items()})

    def post(self, pfad, felder=None, dateien=None, js=None, headers=None):
        """felder/dateien als Formular (dateien: name -> (dateiname, bytes)), js als JSON."""
        headers = dict(headers or {})
        if js is not None:
            headers["Content-Type"] = "application/json"
            return self.anfrage(pfad, json.dumps(js).encode(), headers, "POST")
        grenze = uuid.uuid4().hex
        teile = []
        for k, v in (felder or {}).items():
            teile.append(f'--{grenze}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode())
        for k, (name, inhalt) in (dateien or {}).items():
            teile.append(f'--{grenze}\r\nContent-Disposition: form-data; name="{k}"; filename="{name}"\r\n'
                         f'Content-Type: application/octet-stream\r\n\r\n'.encode() + inhalt + b"\r\n")
        teile.append(f"--{grenze}--\r\n".encode())
        headers["Content-Type"] = f"multipart/form-data; boundary={grenze}"
        return self.anfrage(pfad, b"".join(teile), headers, "POST")


class Fundkiste(unittest.TestCase):
    maxDiff = None

    @classmethod
    def setUpClass(cls):
        cls.id = docker("run", "-d", "--rm", "--label", "fk-test", "-p", "127.0.0.1::80", IMAGE).decode().strip()
        cls.addClassCleanup(docker, "rm", "-f", cls.id)
        for ziel in (WEB, WEB + UNTERORDNER):
            docker("exec", cls.id, "mkdir", "-p", ziel)
            docker("cp", f"{BUILD}/.", f"{cls.id}:{ziel}")
        docker("exec", cls.id, "chown", "-R", "www-data:www-data", WEB)
        port = docker("port", cls.id, "80/tcp").decode().split(":")[-1].strip()
        cls.basis = f"http://127.0.0.1:{port}/"
        for _ in range(100):
            try:
                urllib.request.urlopen(cls.basis + "static/style.css", timeout=2).close()
                return
            except OSError:
                time.sleep(0.1)
        raise RuntimeError("Webserver startet nicht")

    def setUp(self):
        self.sh(f"rm -rf {WEB}/daten-* {WEB}{UNTERORDNER}/daten-*")
        self.b = Browser(self.basis)

    def sh(self, befehl, eingabe=None, root=False):
        nutzer = [] if root else ["-u", "www-data"]
        return docker("exec", "-i", *nutzer, "-w", WEB, self.id, "sh", "-c", befehl, input=eingabe)

    def php(self, code):
        return docker("exec", "-u", "www-data", "-w", WEB, self.id, "php", "-d", "display_errors=stderr", "-r",
                      'require "lib/alles.php"; ' + code).decode()

    def anlegen(self, schule="Testschule", aufbewahrung=60):
        """Fertig eingerichtete Fundkiste ohne den Umweg ueber den Assistenten."""
        self.php(f'daten_anlegen(["schule"=>{_phpstr(schule)},"aufbewahrung"=>{aufbewahrung}], "{PASSWORT}");')
        self.ordner = self.sh("ls -d daten-*").decode().strip()
        self.key = self.sh(f"cat {self.ordner}/team_key.txt").decode().strip()
        return self.ordner

    def sql(self, *anweisungen):
        return json.loads(self.php("$r=null; foreach (json_decode(" + _phpstr(json.dumps(anweisungen)) +
                                   ") as $s) $r=db()->query($s)->fetchAll(); echo json_encode($r);"))

    def bild(self, breite, hoehe, art="jpeg", orientierung=None):
        """Bild aus dem Container; links rot, rechts blau; optional mit EXIF-Ausrichtung."""
        roh = docker("exec", self.id, "php", "-d", "memory_limit=-1", "-r",
                     f"$i=imagecreatetruecolor({breite},{hoehe});"
                     f"imagefilledrectangle($i,0,0,intdiv({breite},2),{hoehe},0xff0000);"
                     f"imagefilledrectangle($i,intdiv({breite},2),0,{breite},{hoehe},0x0000ff);image{art}($i);")
        if orientierung:
            tiff = b"MM\x00*\x00\x00\x00\x08\x00\x01\x01\x12\x00\x03\x00\x00\x00\x01" + bytes([0, orientierung]) + b"\0" * 6
            app1 = b"Exif\0\0" + tiff
            roh = roh[:2] + b"\xff\xe1" + (len(app1) + 2).to_bytes(2, "big") + app1 + roh[2:]
        return roh


def _phpstr(s):
    return "'" + s.replace("\\", "\\\\").replace("'", "\\'") + "'"


def feld(html, name):
    m = re.search(rf'name="{name}"[^>]*value="([^"]*)"', html)
    return m and m.group(1)
