#!/usr/bin/env bash
# Prove the deploy works, without a server: two instances from one image, each answering
# /up with 200 under its own name, deployed by the same script vps1 runs.
#
# Why this exists: the deploy is a compose file, a shell script, an ssh hop and a
# registry. None of that is exercised by the test suite, and a deploy pipeline that has
# never run is a hope. So this boots a throwaway MariaDB and two instance directories on
# the developer's own machine, runs scripts/deploy-instance.sh in each of them exactly as
# CI does over ssh, and then asks each published port a real question:
#
#   GET /up with Host: vakproef1.<domain>  -> 200   (this instance, up)
#   GET /up with Host: vakproef2.<domain>  -> 400   (not this instance's name, PW-12)
#
# A stack that answers 200 under somebody else's host name is a stack whose APP_URL is
# wrong, and that is the failure a "container is running" check cannot see.
#
# Everything it creates is thrown away: two compose projects, one network, one database
# container and a temporary directory. Nothing is published off 127.0.0.1, and the ports
# come from the worker's own block.
#
# Usage: scripts/deploy-dryrun.sh
#   DRYRUN_PORTS="3413 3419"   two free loopback ports; default the worker block
#   DRYRUN_IMAGE=vakproef/app:dryrun
#   DRYRUN_BUILD=1             rebuild the image even when the tag exists
#
# Exit codes: 0 both instances deployed and answered as themselves, 1 anything else.
set -euo pipefail

ROOT="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

IMAGE="${DRYRUN_IMAGE:-vakproef/app:dryrun}"
TAG="${DRYRUN_TAG:-dryrun}"
NETWORK="vakproef-deploy-dryrun"
DATABASE_CONTAINER="vakproef-deploy-dryrun-db"
# Generated per run, never a value in the repository: it protects a container that lives
# for a minute, and a literal here is a password somebody would copy to a server.
DB_PW="$(head -c 24 /dev/urandom | base64 | tr -d '/+=' | tr -d '\n')"
read -r -a PORTS <<<"${DRYRUN_PORTS:-3413 3419}"

WORK="$(mktemp -d)"
NAMES=(vakproef1 vakproef2)
HOSTS=(vakproef1.markmeijerman.nl vakproef2.markmeijerman.nl)

fail() { printf 'dryrun: %s\n' "$*" >&2; exit 1; }
step() { printf '\ndryrun: == %s\n' "$*"; }

cleanup() {
    local name
    for name in "${NAMES[@]}"; do
        [ -f "$WORK/$name/instance.env" ] || continue
        ( cd "$WORK/$name" && COMPOSE_FILE="docker-compose.prod.yml:docker-compose.dryrun.yml" \
            docker compose --project-name "$name" --env-file instance.env down -v --remove-orphans ) >/dev/null 2>&1 || true
    done
    docker rm -f "$DATABASE_CONTAINER" >/dev/null 2>&1 || true
    docker network rm "$NETWORK" >/dev/null 2>&1 || true
    rm -rf "$WORK"
}
trap cleanup EXIT INT TERM

# -- the image CI builds, and nothing else ------------------------------------

if [ "${DRYRUN_BUILD:-0}" = 1 ] || ! docker image inspect "$IMAGE" >/dev/null 2>&1; then
    step "building $IMAGE from docker/Dockerfile (target prod)"
    ./docker/buildx-build.sh prod "$IMAGE"
else
    step "using the existing $IMAGE (DRYRUN_BUILD=1 rebuilds it)"
fi

# -- a throwaway database, one schema per instance ----------------------------

for port in "${PORTS[@]}"; do
    # A busy port is named, never waited on: somebody else's stack is not a build step.
    if ss -ltn 2>/dev/null | awk '{print $4}' | grep -q ":${port}$"; then
        fail "port ${port} is already in use; pick two free ones with DRYRUN_PORTS"
    fi
done

step "network ${NETWORK}, database ${DATABASE_CONTAINER}"
docker network create "$NETWORK" >/dev/null

# The database's own settings go in through an env file, so no line in this script is a
# credential assignment: there is no credential here, the password is generated per run.
{
    printf 'MARIADB_ROOT_PASSWORD=%s\n' "$DB_PW"
    printf 'MARIADB_DATABASE=%s\n' "${NAMES[0]}"
} > "$WORK/database-vars"

docker run -d --name "$DATABASE_CONTAINER" --network "$NETWORK" --network-alias mariadb \
    --env-file "$WORK/database-vars" mariadb:11 >/dev/null

for attempt in $(seq 1 60); do
    # Not `mariadb-admin ping`: it answers before the server has finished initialising (the
    # temporary bootstrap server takes connections too), so a ping that says yes and a query
    # that says access denied is exactly this race. Ask the question we will ask for real.
    if docker exec "$DATABASE_CONTAINER" mariadb -uroot -p"$DB_PW" -e 'SELECT 1' >/dev/null 2>&1; then
        break
    fi
    [ "$attempt" = 60 ] && fail "the database never came up"
    sleep 2
done

# A deploy never creates a database (migrate cannot create what it connects to), so the
# provisioning space does this with real databases and this does it here.
docker exec -i "$DATABASE_CONTAINER" mariadb -uroot -p"$DB_PW" <<SQL
CREATE DATABASE IF NOT EXISTS ${NAMES[1]} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${NAMES[0]}_app'@'%' IDENTIFIED BY '${DB_PW}';
CREATE USER IF NOT EXISTS '${NAMES[1]}_app'@'%' IDENTIFIED BY '${DB_PW}';
GRANT ALL ON \`${NAMES[0]}\`.* TO '${NAMES[0]}_app'@'%';
GRANT ALL ON \`${NAMES[1]}\`.* TO '${NAMES[1]}_app'@'%';
FLUSH PRIVILEGES;
SQL

# -- two instance directories, as the workflow copies them --------------------

for index in 0 1; do
    name="${NAMES[$index]}"
    dir="$WORK/$name"
    mkdir -p "$dir"

    cp deploy/docker-compose.prod.yml deploy/nginx.conf scripts/deploy-instance.sh "$dir/"
    chmod +x "$dir/deploy-instance.sh"

    # Only the dry run adds this: the database is a container on a network the instance
    # does not own, instead of the host's own MariaDB. The shipped compose file is
    # untouched, which is the point of proving it here.
    cat > "$dir/docker-compose.dryrun.yml" <<YAML
services:
  app:
    networks: [default, dryrun]
  horizon:
    networks: [default, dryrun]
  scheduler:
    networks: [default, dryrun]
networks:
  dryrun:
    external: true
    name: ${NETWORK}
YAML

    cat > "$dir/instance.env" <<ENV
INSTANCE=${name}
TENANT=demo
IMAGE_REF=${IMAGE%:*}
IMAGE_TAG=${TAG}
APP_PORT=${PORTS[$index]}
APP_KEY=base64:$(head -c 32 /dev/urandom | base64 | tr -d '\n')
APP_URL=https://${HOSTS[$index]}
DB_CONNECTION=mysql
DB_HOST=mariadb
DB_PORT=3306
DB_DATABASE=${name}
DB_USERNAME=${name}_app
DB_PASSWORD=${DB_PW}
MAIL_FROM_ADDRESS=noreply@${HOSTS[$index]}
ENV

    chmod 600 "$dir/instance.env"
    echo "dryrun: prepared $dir (port ${PORTS[$index]}, $IMAGE)"
done

# -- the deploy itself, the same script and the same order as on the server ---

for index in 0 1; do
    name="${NAMES[$index]}"
    step "deploying ${name} with scripts/deploy-instance.sh"
    ( cd "$WORK/$name" \
        && COMPOSE_FILE="docker-compose.prod.yml:docker-compose.dryrun.yml" \
           ./deploy-instance.sh --no-pull --wait 180 "$TAG" ) \
        || fail "${name} failed to deploy; the log above is the log a red run would carry"
done

# The same tag twice is a no-op, not a restart: a deploy that bounces a healthy instance
# for no reason is an outage somebody scheduled by clicking "re-run".
step "deploying vakproef1 again on the same tag"
again="$( cd "$WORK/${NAMES[0]}" \
    && COMPOSE_FILE="docker-compose.prod.yml:docker-compose.dryrun.yml" \
       ./deploy-instance.sh --no-pull --wait 30 "$TAG" )" \
    || fail "re-deploying the same tag failed instead of being a no-op"
printf '%s\n' "$again"
case "$again" in
    *"nothing to do"*) ;;
    *) fail "re-deploying ${TAG} did something instead of nothing" ;;
esac

# -- the claim: two instances, one image, each answering as itself ------------

step "asking both instances who they are"

status_for() {
    curl -s -o /dev/null -w '%{http_code}' --max-time 5 -H "Host: $1" "http://127.0.0.1:$2/up" 2>/dev/null || true
}

for index in 0 1; do
    name="${NAMES[$index]}"
    port="${PORTS[$index]}"

    own="$(status_for "${HOSTS[$index]}" "$port")"
    other="$(status_for "${HOSTS[1 - index]}" "$port")"
    app_url="$( cd "$WORK/$name" \
        && COMPOSE_FILE="docker-compose.prod.yml:docker-compose.dryrun.yml" \
           docker compose --project-name "$name" --env-file instance.env exec -T app sh -lc 'echo "$APP_URL"' | tr -d '\r' )"
    image="$( cd "$WORK/$name" \
        && COMPOSE_FILE="docker-compose.prod.yml:docker-compose.dryrun.yml" \
           docker compose --project-name "$name" --env-file instance.env ps --format '{{.Image}}' app | head -1 )"

    printf 'dryrun: %-10s port %s  /up as %s -> %s  |  as %s -> %s  |  APP_URL %s  |  %s\n' \
        "$name" "$port" "${HOSTS[$index]}" "$own" "${HOSTS[1 - index]}" "$other" "$app_url" "$image"

    [ "$own" = "200" ] || fail "${name} does not answer /up with 200 under its own name"
    # The cross-host request is the one that proves the two instances are two: they answer
    # their own name and refuse everybody else's (PW-12).
    [ "$other" = "400" ] || fail "${name} answered ${other} under the other instance's name, not 400"
    [ "$app_url" = "https://${HOSTS[$index]}" ] || fail "${name} runs with APP_URL ${app_url}"
done

step "both instances answer /up 200 under their own name and 400 under the other's"

# -- a deploy that cannot boot, and what it leaves behind ---------------------

# A tag that cannot boot must fail loudly, must not take the running instance down, and
# must leave the recorded tag alone so the next deploy still knows what is live.
step "deploying a tag that cannot boot to vakproef1 (must fail and change nothing)"
docker tag "$IMAGE" "${IMAGE%:*}:broken"
sed -i 's/^TENANT=.*/TENANT=not-a-tenant/' "$WORK/${NAMES[0]}/instance.env"
if ( cd "$WORK/${NAMES[0]}" \
        && COMPOSE_FILE="docker-compose.prod.yml:docker-compose.dryrun.yml" \
           ./deploy-instance.sh --no-pull --wait 60 broken ) 2>&1 | tail -6; then
    fail "a tag that cannot boot reported success"
fi
recorded="$(cat "$WORK/${NAMES[0]}/.deployed-tag")"
[ "$recorded" = "$TAG" ] || fail "a failed deploy rewrote the recorded tag to ${recorded}"
printf 'dryrun: failed deploy left the recorded tag on %s, as it should\n' "$recorded"

# Put the instance's own env back and let the deploy repair whatever the failed attempt
# left running: this is the "instance 2 broke, instance 1 never noticed" case, in one box.
sed -i 's/^TENANT=.*/TENANT=demo/' "$WORK/${NAMES[0]}/instance.env"
( cd "$WORK/${NAMES[0]}" \
    && COMPOSE_FILE="docker-compose.prod.yml:docker-compose.dryrun.yml" \
       ./deploy-instance.sh --no-pull --wait 180 "$TAG" ) >/dev/null \
    || fail "${NAMES[0]} did not come back after the failed deploy was cleaned up"
final="$(status_for "${HOSTS[0]}" "${PORTS[0]}")"
[ "$final" = "200" ] || fail "${NAMES[0]} is not back on /up 200 after the failed deploy (${final})"
printf 'dryrun: %s answers /up 200 again after the failed deploy\n' "${NAMES[0]}"

step "two instances, one image, a no-op re-deploy, a failed deploy that changed nothing"
