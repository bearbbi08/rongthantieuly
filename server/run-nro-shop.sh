#!/usr/bin/env bash
set -euo pipefail
cd -- "$(dirname -- "${BASH_SOURCE[0]}")"

nro_original=target/rongthanonline-0.0.1-SNAPSHOT.jar
for required in "$nro_original" nro-live-shops.jar nro-hso/nro-hso.jar nro-hso/config.properties \
    resources/json/SkillPaint.json nro-web-ops/nro-web-ops.jar nro-web-ops/web-ops.properties; do
    if [[ ! -f "$required" ]]; then
        printf '[NRO] Missing: %s\n' "$required" >&2
        exit 1
    fi
done

nro_java=java
if [[ -n "${JAVA_HOME:-}" && -x "$JAVA_HOME/bin/java" ]]; then
    nro_java="$JAVA_HOME/bin/java"
fi
"$nro_java" -cp nro-live-shops.jar com.beemobi.rongthanonline.shop.WebShopBridgeCheck nro-hso/nro-hso.jar

nro_loader=("-Dloader.path=./nro-live-shops.jar,./nro-web-ops/nro-web-ops.jar,./nro-hso/nro-hso.jar"
    "-Dloader.main=com.beemobi.rongthanonline.shop.WebNpcLauncher"
    -cp "$nro_original" org.springframework.boot.loader.PropertiesLauncher)
if [[ "${1:-}" == --check ]]; then
    exec "$nro_java" -Dnro.npc.check=true "${nro_loader[@]}"
fi
exec "$nro_java" -Dfile.encoding=UTF-8 -Djava.awt.headless=true "${nro_loader[@]}" \
    --spring.config.additional-location=file:./nro-hso/config.properties,file:./nro-web-ops/web-ops.properties \
    --server.address=127.0.0.1 --logging.file.name=./log/nro-startup.log "$@"
