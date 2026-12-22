#!/bin/sh
# Stellt den hochladbaren Ordner und das ZIP zusammen: php/build/fundkiste-webspace.zip
# Aussehen und Browserteil kommen unveraendert aus ../static (gemeinsam mit der Python-Version).
set -eu
cd "$(dirname "$0")"
rm -rf build
Z=build/fundkiste
mkdir -p "$Z/static"
cp -R index.php .htaccess .user.ini ANLEITUNG.txt lib seiten "$Z/"
cp ../LICENSE "$Z/LIZENZ.txt"
cp -R static/. "$Z/static/"
cp -R ../static/fonts "$Z/static/"
for f in schriften.css style.css icons.js eltern.js team.js; do cp "../static/$f" "$Z/static/$f"; done
python3 - <<'P'
import pathlib, zipfile
root = pathlib.Path("build")
with zipfile.ZipFile(root / "fundkiste-webspace.zip", "w", zipfile.ZIP_DEFLATED) as z:
    for p in sorted((root / "fundkiste").rglob("*")):
        if p.is_file():
            z.write(p, p.relative_to(root))
P
echo "Fertig: php/build/fundkiste-webspace.zip"
