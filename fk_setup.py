"""Zeigt dem Team auf der Konsole seinen geheimen Zugang (Team-Seite und druckbarer QR-Code).

Plattform: ./install.sh app-setup fundkiste
Der Schluessel wird nicht geaendert. Ausgabe nur auf dem Terminal, nicht in Logs.
"""
import sys

import app as fundkiste


def main():
    key = fundkiste.read_team_key()
    if not key:
        sys.exit("Noch kein Team-Schluessel – zuerst 'python fk_migrate.py' ausfuehren.")
    root = fundkiste.BASE_URL or "http://<adresse-der-fundkiste>"
    print(f"Team-Seite:  {root}/team/{key}")
    print(f"QR-Code:     {root}/team/{key}/qr   (ausdrucken, nur intern aushaengen)")
    print("Den Link nur im Team weitergeben; wer ihn kennt, kann Fundstuecke anlegen und loeschen.")


if __name__ == "__main__":
    main()
