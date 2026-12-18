#!/bin/sh
# Use a clean core for PHPUnit, browser tests and the ZIP installer.
set -eu
test "$COMPOSE_FILE" = "$PWD/docker-compose.ci.yml"
sed -e '/\.\/:/d' -e '/POST_CONFIGURE_COMMANDS:/d' -e '/setup-multicompany.php/d' \
    docker-compose.yml > "$COMPOSE_FILE"
docker compose up -d
curl --fail --silent --show-error --retry 60 --retry-delay 3 --retry-all-errors \
    http://localhost:8080/login > /dev/null
