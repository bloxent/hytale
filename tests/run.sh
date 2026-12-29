#!/usr/bin/env bash
# run.sh <panel> <server>: all tests, also those that need a real panel with its queue and scheduler, a real node and a server made for this.
# The server is the short id of one with the image ~byteprint-hytale-test:1 (the "~" tells Wings not to fetch it; tests/Dockerfile, built on the machine of the node) and an egg whose start command is
#   java -jar HytaleServer.jar --bind 0.0.0.0:{{SERVER_PORT}}   and whose stop command is   /stop
# Everything on that server is changed. The extension of this folder has to be installed on the panel.
cd "$(dirname "$0")/.."; export MSYS_NO_PATHCONV=1; [ -n "$2" ] || { echo "usage: run.sh <panel> <server>"; exit 2; }; box=$1-panel-1; bad=0
version() { sed -n 's/.*"version": *"\([^"]*\)".*/\1/p' | head -1; }
want=$(version < extension.json); have=$(docker exec "$box" cat /app/extensions/hytale/extension.json 2>/dev/null | version)
[ "$want" = "$have" ] || { echo "did not run: $1 has version '${have:-none}' and this folder is $want"; exit 1; }
docker image inspect byteprint-hytale-test:1 >/dev/null 2>&1 || docker build -q -t byteprint-hytale-test:1 tests >/dev/null || { echo "did not run: the image of the pretended game was not built"; exit 1; }
bash tests/alone.sh || bad=1
bash tests/alone.sh near || bad=1
docker exec -i "$box" sh -c 'cat > /tmp/hytale-live.php' < tests/live.php || exit 2
docker exec -u nginx "$box" timeout 2400 php /tmp/hytale-live.php "$2" || bad=1
docker exec "$box" rm -f /tmp/hytale-live.php
exit $bad
