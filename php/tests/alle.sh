#!/bin/sh
# Baut das ZIP und fuehrt alle Testklassen gleichzeitig aus (je Klasse ein eigener Container).
# PHP_VERSION=8.4 php/tests/alle.sh  prueft mit einer anderen PHP-Version.
set -eu
cd "$(dirname "$0")"
V="${PHP_VERSION:-8.1}"
docker image inspect "fk-test:$V" >/dev/null 2>&1 || docker build -q --build-arg "PHP=$V" -t "fk-test:$V" .
[ "${OHNE_BAUEN:-}" ] || sh ../bauen.sh
T="$(mktemp -d)"; trap 'rm -rf "$T"' EXIT
K="${*:-$(sed -n 's/^class \([A-Za-z]*\)(.*Fundkiste):.*/\1/p' test_*.py)}"
for k in $K; do
  m="$(basename "$(grep -l "^class $k(" test_*.py)" .py)"
  ( python3 -m unittest -v "$m.$k" >"$T/$k.log" 2>&1 && echo 0 >"$T/$k.rc" || echo 1 >"$T/$k.rc" ) &
done
wait
rc=0
for k in $K; do [ "$(cat "$T/$k.rc")" = 0 ] || { rc=1; grep -v "ok$" "$T/$k.log"; }; done
for k in $K; do echo "$k: $(grep -E '^Ran ' "$T/$k.log") – $(tail -1 "$T/$k.log")"; done
[ $rc = 0 ] && echo "PHP $V: alle Tests bestanden" || echo "PHP $V: FEHLER"
exit $rc
