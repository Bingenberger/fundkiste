"""
Digitale Fundkiste – schlanke, selbst-hostbare Web-App fuer eine Grundschule.

Start (Entwicklung):   python app.py
Produktion:            gunicorn -w 2 -b 127.0.0.1:8000 app:app   (hinter nginx)

Konfiguration ueber Umgebungsvariablen (optional):
  FUNDKISTE_TEAM_KEY   geheimer Schluessel fuer den Team-Zugang
                       (sonst wird beim ersten Start einer erzeugt und in
                        data/team_key.txt gespeichert)
  FUNDKISTE_SCHULE     Name der Schule (Anzeige im Kopf)
  FUNDKISTE_RETENTION  Aufbewahrungsdauer in Tagen (Standard 60)
  FUNDKISTE_DATA       Datenverzeichnis (Standard ./data)
"""

import os
import io
import re
import uuid
import time
import sqlite3
import secrets
from datetime import datetime, timezone, timedelta

from flask import (
    Flask, request, jsonify, render_template, send_from_directory,
    abort, g, url_for,
)
from PIL import Image, ImageOps
import qrcode

# --------------------------------------------------------------------------
# Konfiguration
# --------------------------------------------------------------------------

BASE_DIR = os.path.dirname(os.path.abspath(__file__))
DATA_DIR = os.environ.get("FUNDKISTE_DATA", os.path.join(BASE_DIR, "data"))
PHOTO_DIR = os.path.join(DATA_DIR, "photos")
DB_PATH = os.path.join(DATA_DIR, "fundkiste.db")
KEY_PATH = os.path.join(DATA_DIR, "team_key.txt")

SCHULE = os.environ.get("FUNDKISTE_SCHULE", "GGS Niederkassel")
RETENTION_DAYS = int(os.environ.get("FUNDKISTE_RETENTION", "60"))
MAX_UPLOAD = 12 * 1024 * 1024          # 12 MB Rohbild
PHOTO_MAX_EDGE = 1400                   # laengste Kante des gespeicherten Bilds
PHOTO_QUALITY = 82

os.makedirs(PHOTO_DIR, exist_ok=True)

# Kategorien – einzige Quelle der Wahrheit. Farben werden auch im Frontend genutzt.
CATEGORIES = [
    {"key": "jacke",        "label": "Jacke",        "color": "#3B6FE0"},
    {"key": "pulli",        "label": "Pulli",        "color": "#8B5CF6"},
    {"key": "hose",         "label": "Hose",         "color": "#119C8E"},
    {"key": "shirt",        "label": "Shirt",        "color": "#EC4899"},
    {"key": "turnzeug",     "label": "Turnzeug",     "color": "#6FA52A"},
    {"key": "trinkflasche", "label": "Trinkflasche", "color": "#0EA5E9"},
    {"key": "schuhe",       "label": "Schuhe",       "color": "#B4690E"},
    {"key": "sonstiges",    "label": "Sonstiges",    "color": "#64748B"},
]
CATEGORY_KEYS = {c["key"] for c in CATEGORIES}


def get_team_key() -> str:
    """Team-Schluessel aus Env, Datei oder neu erzeugt."""
    env = os.environ.get("FUNDKISTE_TEAM_KEY")
    if env:
        return env.strip()
    if os.path.exists(KEY_PATH):
        with open(KEY_PATH, "r", encoding="utf-8") as fh:
            saved = fh.read().strip()
            if saved:
                return saved
    new_key = secrets.token_urlsafe(9)
    with open(KEY_PATH, "w", encoding="utf-8") as fh:
        fh.write(new_key)
    return new_key


TEAM_KEY = get_team_key()

app = Flask(__name__)
app.config["MAX_CONTENT_LENGTH"] = MAX_UPLOAD

# --------------------------------------------------------------------------
# Datenbank
# --------------------------------------------------------------------------

def db():
    if "db" not in g:
        g.db = sqlite3.connect(DB_PATH)
        g.db.row_factory = sqlite3.Row
    return g.db


@app.teardown_appcontext
def close_db(_exc):
    conn = g.pop("db", None)
    if conn is not None:
        conn.close()


def init_db():
    conn = sqlite3.connect(DB_PATH)
    conn.executescript(
        """
        CREATE TABLE IF NOT EXISTS items (
            id         TEXT PRIMARY KEY,
            category   TEXT NOT NULL,
            note       TEXT NOT NULL DEFAULT '',
            photo      TEXT,
            created_at TEXT NOT NULL,
            status     TEXT NOT NULL DEFAULT 'offen',
            claimed_by TEXT NOT NULL DEFAULT ''
        );
        CREATE TABLE IF NOT EXISTS requests (
            id         TEXT PRIMARY KEY,
            text       TEXT NOT NULL,
            category   TEXT,
            contact    TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL,
            status     TEXT NOT NULL DEFAULT 'offen'
        );
        """
    )
    conn.commit()
    # Migration: claimed_by für bestehende Datenbanken nachrüsten
    try:
        conn.execute("ALTER TABLE items ADD COLUMN claimed_by TEXT NOT NULL DEFAULT ''")
        conn.commit()
    except sqlite3.OperationalError:
        pass  # Spalte existiert bereits
    conn.close()


def purge_old():
    """Alte, bereits abgeholte/erledigte Eintraege und ueberalterte Funde entfernen."""
    if RETENTION_DAYS <= 0:
        return
    cutoff = (datetime.now(timezone.utc) - timedelta(days=RETENTION_DAYS)).isoformat()
    conn = sqlite3.connect(DB_PATH)
    conn.row_factory = sqlite3.Row
    rows = conn.execute(
        "SELECT id, photo FROM items WHERE created_at < ?", (cutoff,)
    ).fetchall()
    for row in rows:
        _delete_photo(row["photo"])
    conn.execute("DELETE FROM items WHERE created_at < ?", (cutoff,))
    conn.execute("DELETE FROM requests WHERE created_at < ?", (cutoff,))
    conn.commit()
    conn.close()


# --------------------------------------------------------------------------
# Hilfsfunktionen
# --------------------------------------------------------------------------

def now_iso() -> str:
    return datetime.now(timezone.utc).isoformat()


def require_team():
    """Prueft den Team-Schluessel aus Header oder Formularfeld (zeitkonstant)."""
    given = request.headers.get("X-Team-Key") or request.form.get("team_key") or ""
    if not secrets.compare_digest(given, TEAM_KEY):
        abort(403)


def _delete_photo(name):
    if not name:
        return
    # nur reine Dateinamen zulassen
    if not re.fullmatch(r"[A-Za-z0-9_.-]+", name):
        return
    path = os.path.join(PHOTO_DIR, name)
    try:
        if os.path.exists(path):
            os.remove(path)
    except OSError:
        pass


def save_photo(file_storage) -> str:
    """Bild verkleinern, drehen, EXIF/GPS entfernen und als JPEG speichern."""
    raw = file_storage.read()
    img = Image.open(io.BytesIO(raw))
    img = ImageOps.exif_transpose(img)          # korrekte Ausrichtung
    img = img.convert("RGB")                     # auch fuer PNG/HEIC-Wandlung
    img.thumbnail((PHOTO_MAX_EDGE, PHOTO_MAX_EDGE), Image.LANCZOS)
    name = f"{uuid.uuid4().hex}.jpg"
    out = os.path.join(PHOTO_DIR, name)
    # Speichern ganz ohne exif-Parameter => keine Standort-/Geraetedaten im Bild
    img.save(out, format="JPEG", quality=PHOTO_QUALITY, optimize=True)
    return name


def item_dict(row) -> dict:
    return {
        "id": row["id"],
        "category": row["category"],
        "note": row["note"],
        "photo": url_for("photo", name=row["photo"]) if row["photo"] else None,
        "created_at": row["created_at"],
        "status": row["status"],
        "claimed_by": row["claimed_by"],
    }


def request_dict(row) -> dict:
    return {
        "id": row["id"],
        "text": row["text"],
        "category": row["category"],
        "contact": row["contact"],
        "created_at": row["created_at"],
    }


# --------------------------------------------------------------------------
# Seiten
# --------------------------------------------------------------------------

@app.route("/")
def eltern():
    return render_template("eltern.html", schule=SCHULE, categories=CATEGORIES)


@app.route("/team/<key>")
def team(key):
    if not secrets.compare_digest(key, TEAM_KEY):
        abort(404)
    return render_template(
        "team.html", schule=SCHULE, categories=CATEGORIES, team_key=TEAM_KEY
    )


@app.route("/team/<key>/qr")
def team_qr(key):
    if not secrets.compare_digest(key, TEAM_KEY):
        abort(404)
    team_url = request.url_root.rstrip("/") + url_for("team", key=TEAM_KEY)
    return render_template("qr.html", schule=SCHULE, team_url=team_url)


@app.route("/qr.png")
def qr_png():
    """QR-Code als PNG fuer eine beliebige (per ?url= uebergebene) Adresse."""
    target = request.args.get("url", "")
    if not target:
        abort(400)
    qr = qrcode.QRCode(box_size=10, border=2, error_correction=qrcode.constants.ERROR_CORRECT_M)
    qr.add_data(target)
    qr.make(fit=True)
    img = qr.make_image(fill_color="#20303F", back_color="white")
    buf = io.BytesIO()
    img.save(buf, format="PNG")
    buf.seek(0)
    from flask import send_file
    return send_file(buf, mimetype="image/png")


@app.route("/photos/<name>")
def photo(name):
    if not re.fullmatch(r"[A-Za-z0-9_.-]+", name):
        abort(404)
    return send_from_directory(PHOTO_DIR, name, max_age=86400)


# --------------------------------------------------------------------------
# API
# --------------------------------------------------------------------------

@app.route("/api/config")
def api_config():
    return jsonify({"schule": SCHULE, "categories": CATEGORIES})


@app.route("/api/items")
def api_items():
    cat = request.args.get("cat")
    sql = "SELECT * FROM items WHERE status IN ('offen', 'gemeldet')"
    params = []
    if cat and cat in CATEGORY_KEYS:
        sql += " AND category = ?"
        params.append(cat)
    sql += " ORDER BY created_at DESC"
    rows = db().execute(sql, params).fetchall()
    return jsonify([item_dict(r) for r in rows])


@app.route("/api/items", methods=["POST"])
def api_create_item():
    require_team()
    category = (request.form.get("category") or "").strip()
    if category not in CATEGORY_KEYS:
        return jsonify({"error": "Bitte eine Kategorie waehlen."}), 400
    note = (request.form.get("note") or "").strip()[:500]
    photo_name = None
    file = request.files.get("photo")
    if file and file.filename:
        try:
            photo_name = save_photo(file)
        except Exception:
            return jsonify({"error": "Das Foto konnte nicht verarbeitet werden."}), 400
    item_id = uuid.uuid4().hex
    db().execute(
        "INSERT INTO items (id, category, note, photo, created_at, status) "
        "VALUES (?, ?, ?, ?, ?, 'offen')",
        (item_id, category, note, photo_name, now_iso()),
    )
    db().commit()
    row = db().execute("SELECT * FROM items WHERE id = ?", (item_id,)).fetchone()
    return jsonify(item_dict(row)), 201


@app.route("/api/items/<item_id>/abholmeldung", methods=["POST"])
def api_claim_item(item_id):
    data = request.get_json(silent=True) or request.form
    claimed_by = (data.get("claimed_by") or "").strip()[:120]
    row = db().execute("SELECT id, status FROM items WHERE id = ?", (item_id,)).fetchone()
    if not row:
        abort(404)
    if row["status"] != "offen":
        return jsonify({"error": "Fuer dieses Fundstueck liegt bereits eine Abholmeldung vor."}), 409
    db().execute(
        "UPDATE items SET status = 'gemeldet', claimed_by = ? WHERE id = ?",
        (claimed_by, item_id),
    )
    db().commit()
    return jsonify({"ok": True})


@app.route("/api/items/<item_id>/abgeholt", methods=["POST"])
def api_return_item(item_id):
    require_team()
    db().execute("UPDATE items SET status = 'abgeholt' WHERE id = ?", (item_id,))
    db().commit()
    return jsonify({"ok": True})


@app.route("/api/items/<item_id>/zurueck", methods=["POST"])
def api_reopen_item(item_id):
    require_team()
    db().execute("UPDATE items SET status = 'offen', claimed_by = '' WHERE id = ?", (item_id,))
    db().commit()
    return jsonify({"ok": True})


@app.route("/api/items/<item_id>", methods=["DELETE"])
def api_delete_item(item_id):
    require_team()
    row = db().execute("SELECT photo FROM items WHERE id = ?", (item_id,)).fetchone()
    if row:
        _delete_photo(row["photo"])
    db().execute("DELETE FROM items WHERE id = ?", (item_id,))
    db().commit()
    return jsonify({"ok": True})


@app.route("/api/requests")
def api_requests():
    rows = db().execute(
        "SELECT * FROM requests WHERE status = 'offen' ORDER BY created_at DESC"
    ).fetchall()
    return jsonify([request_dict(r) for r in rows])


@app.route("/api/requests", methods=["POST"])
def api_create_request():
    data = request.get_json(silent=True) or request.form
    text = (data.get("text") or "").strip()[:500]
    if not text:
        return jsonify({"error": "Bitte beschreibe den gesuchten Gegenstand."}), 400
    category = (data.get("category") or "").strip() or None
    if category and category not in CATEGORY_KEYS:
        category = None
    contact = (data.get("contact") or "").strip()[:120]
    req_id = uuid.uuid4().hex
    db().execute(
        "INSERT INTO requests (id, text, category, contact, created_at, status) "
        "VALUES (?, ?, ?, ?, ?, 'offen')",
        (req_id, text, category, contact, now_iso()),
    )
    db().commit()
    row = db().execute("SELECT * FROM requests WHERE id = ?", (req_id,)).fetchone()
    return jsonify(request_dict(row)), 201


@app.route("/api/requests/<req_id>/erledigt", methods=["POST"])
def api_close_request(req_id):
    require_team()
    db().execute("UPDATE requests SET status = 'erledigt' WHERE id = ?", (req_id,))
    db().commit()
    return jsonify({"ok": True})


@app.route("/api/requests/<req_id>", methods=["DELETE"])
def api_delete_request(req_id):
    require_team()
    db().execute("DELETE FROM requests WHERE id = ?", (req_id,))
    db().commit()
    return jsonify({"ok": True})


@app.route("/api/reset", methods=["POST"])
def api_reset():
    """Komplette Fundkiste leeren: alle Fundstuecke (inkl. Fotos) und Suchanzeigen loeschen."""
    require_team()
    rows = db().execute("SELECT photo FROM items").fetchall()
    for row in rows:
        _delete_photo(row["photo"])
    db().execute("DELETE FROM items")
    db().execute("DELETE FROM requests")
    db().commit()
    return jsonify({"ok": True})


# --------------------------------------------------------------------------
# Start
# --------------------------------------------------------------------------

init_db()
purge_old()

if __name__ == "__main__":
    print("=" * 60)
    print(f"  Digitale Fundkiste – {SCHULE}")
    print(f"  Eltern:  http://127.0.0.1:5005/")
    print(f"  Team:    http://127.0.0.1:5005/team/{TEAM_KEY}")
    print(f"  QR-Code: http://127.0.0.1:5005/team/{TEAM_KEY}/qr")
    print("=" * 60)
    app.run(host="0.0.0.0", port=5005, debug=False)
