# DuckDB writes the reports of the players. The same version as in bin/install-duckdb.sh, which is not in the build context
ARG TARGETARCH
RUN set -eu; \
    case "$TARGETARCH" in \
        amd64) SHA256=b676268be4d39e4e41a904442c9796c9914e645cc085c7505f048f2c992b5eca ;; \
        arm64) SHA256=84e37891fcc45c887e30220f51a4914995cd8174139e87f8efd311ac83c956a7 ;; \
    esac; \
    curl -fsSL --retry 3 -o /tmp/duckdb.tar.gz "https://github.com/duckdb/duckdb/releases/download/v2.0.1/duckdb-cli-linux-$TARGETARCH.tar.gz"; \
    echo "$SHA256  /tmp/duckdb.tar.gz" | sha256sum -c -; \
    tar -xzf /tmp/duckdb.tar.gz -C /usr/local/bin --no-same-owner duckdb; \
    chmod 755 /usr/local/bin/duckdb; \
    rm /tmp/duckdb.tar.gz
