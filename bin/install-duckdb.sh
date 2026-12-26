#!/bin/bash
# Installs the command line program of DuckDB to /usr/local/bin/duckdb: garlic-hub writes the reports of the players
# with it (docs/player-reports.md). Used by the Docker image, the Raspberry Pi image and the CI, run it as root for an
# installation by hand. .ddev/web-build/Dockerfile has the same version. Needs curl.
set -euo pipefail

VERSION=2.0.1
case "$(uname -m)" in
    x86_64)        ARCH=amd64; SHA256=b676268be4d39e4e41a904442c9796c9914e645cc085c7505f048f2c992b5eca ;;
    aarch64|arm64) ARCH=arm64; SHA256=84e37891fcc45c887e30220f51a4914995cd8174139e87f8efd311ac83c956a7 ;;
    *) echo "DuckDB: no program for $(uname -m)" >&2; exit 1 ;;
esac

TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT
curl -fsSL --retry 3 -o "$TMP/duckdb.tar.gz" "https://github.com/duckdb/duckdb/releases/download/v$VERSION/duckdb-cli-linux-$ARCH.tar.gz"
echo "$SHA256  $TMP/duckdb.tar.gz" | sha256sum -c --quiet -
tar -xzf "$TMP/duckdb.tar.gz" -C "$TMP" duckdb
install -m 755 "$TMP/duckdb" /usr/local/bin/duckdb
/usr/local/bin/duckdb --version
