# DuckDB writes the reports of the players. The same version as in bin/install-duckdb.sh, which is not in the build context
ARG TARGETARCH
RUN set -eu; \
    case "$TARGETARCH" in \
        amd64) SHA256=6e89deac1ebbc36eed0291caf8b567b030c7b86ac35998f71854e22b3c5d5e2f ;; \
        arm64) SHA256=c544e92c9b7c31fc53c2139802cabd8e2d1b2b3e3f933117f31611239c1402db ;; \
    esac; \
    curl -fsSL --retry 3 -o /tmp/duckdb.zip "https://github.com/duckdb/duckdb/releases/download/v1.5.6/duckdb_cli-linux-$TARGETARCH.zip"; \
    echo "$SHA256  /tmp/duckdb.zip" | sha256sum -c -; \
    unzip -q /tmp/duckdb.zip -d /usr/local/bin; \
    chmod 755 /usr/local/bin/duckdb; \
    rm /tmp/duckdb.zip
