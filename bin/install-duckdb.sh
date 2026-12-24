#!/bin/bash
# Installs the command line program of DuckDB to /usr/local/bin/duckdb: garlic-hub writes the reports of the players
# with it (docs/player-reports.md). Used by the Docker image, the Raspberry Pi image and the CI, run it as root for an
# installation by hand. .ddev/web-build/Dockerfile has the same version. Needs curl and unzip.
set -euo pipefail

VERSION=1.5.6
case "$(uname -m)" in
    x86_64)        ARCH=amd64; SHA256=6e89deac1ebbc36eed0291caf8b567b030c7b86ac35998f71854e22b3c5d5e2f ;;
    aarch64|arm64) ARCH=arm64; SHA256=c544e92c9b7c31fc53c2139802cabd8e2d1b2b3e3f933117f31611239c1402db ;;
    *) echo "DuckDB: no program for $(uname -m)" >&2; exit 1 ;;
esac

TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT
curl -fsSL --retry 3 -o "$TMP/duckdb.zip" "https://github.com/duckdb/duckdb/releases/download/v$VERSION/duckdb_cli-linux-$ARCH.zip"
echo "$SHA256  $TMP/duckdb.zip" | sha256sum -c --quiet -
unzip -q "$TMP/duckdb.zip" -d "$TMP"
install -m 755 "$TMP/duckdb" /usr/local/bin/duckdb
/usr/local/bin/duckdb --version
