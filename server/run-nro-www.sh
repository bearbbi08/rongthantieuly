#!/usr/bin/env bash
set -euo pipefail
cd -- "$(dirname -- "${BASH_SOURCE[0]}")"

nro_original=target/rongthanonline-0.0.1-SNAPSHOT.jar
for required in "$nro_original" nro-hso/nro-hso.jar nro-hso/config.properties resources/json/SkillPaint.json nro-web-ops/nro-web-ops.jar nro-web-ops/web-ops.properties; do
    if [[ ! -f "$required" ]]; then
        printf 'Missing required NRO file: %s\n' "$required" >&2
        exit 1
    fi
done

nro_java=java
if [[ -n "${JAVA_HOME:-}" && -x "$JAVA_HOME/bin/java" ]]; then
    nro_java="$JAVA_HOME/bin/java"
fi
export LOADER_MAIN=com.beemobi.rongthanonline.auth.NroHsoLauncher
export LOADER_PATH=./nro-web-ops/nro-web-ops.jar,./nro-hso/nro-hso.jar
exec "$nro_java" -Dfile.encoding=UTF-8 -Djava.awt.headless=true \
    -cp "$nro_original" org.springframework.boot.loader.PropertiesLauncher \
    --spring.config.additional-location=file:./nro-hso/config.properties,file:./nro-web-ops/web-ops.properties --server.address=127.0.0.1
