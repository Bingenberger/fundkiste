#!/bin/sh
# Baut das ZIP und fuehrt alle Testdateien gleichzeitig aus (je Klasse ein eigener Container).
# PHP_VERSION=8.4 php/tests/alle.sh  prueft mit einer anderen PHP-Version.
set -eu
cd "$(dirname "$0")"
V="${PHP_VERSION:-8.1}"
docker image inspect "fk-test:$V" >/dev/null 2>&1 || docker build -q --build-arg "PHP=$V" -t "fk-test:$V" .
[ "${OHNE_BAUEN:-}" ] || sh ../bauen.sh
T="$(mktemp -d)"; trap 'rm -rf "$T"' EXIT
for f in ${*:-test_*.py}; do
  ( python3 -m unittest -v "${f%.py}" >"$T/$f.log" 2>&1 && echo 0 >"$T/$f.rc" || echo 1 >"$T/$f.rc" ) &
done
wait
rc=0
for f in ${*:-test_*.py}; do
  if [ "$(cat "$T/$f.rc")" != 0 ]; then rc=1; cat "$T/$f.log"; fi
done
for f in ${*:-test_*.py}; do echo "$f: $(grep -E '^Ran ' "$T/$f.log") – $(tail -1 "$T/$f.log")"; done
[ $rc = 0 ] && echo "PHP $V: alle Tests bestanden" || echo "PHP $V: FEHLER"
exit $rc
