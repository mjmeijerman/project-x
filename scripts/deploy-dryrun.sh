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
        [ -f "$WORK/$name/.env" ] || continue
        ( cd "$WORK/$name" && COMPOSE_FILE="docker-compose.prod.yml:docker-compose.dryrun.yml" \
            docker compose --project-name "$name" --env-file .env down -v --remove-orphans ) >/dev/null 2>&1 || true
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

    cat > "$dir/.env" <<ENV
INSTANCE=${name}
TENANT=${name}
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

    chmod 600 "$dir/.env"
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
           docker compose --project-name "$name" --env-file .env exec -T app sh -lc 'echo "$APP_URL"' | tr -d '\r' )"
    image="$( cd "$WORK/$name" \
        && COMPOSE_FILE="docker-compose.prod.yml:docker-compose.dryrun.yml" \
           docker compose --project-name "$name" --env-file .env ps --format '{{.Image}}' app | head -1 )"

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
# must leave the recorded tag alone so the next deploy still knows what is live. The way
# it cannot boot is the configured name: a space in it is not an instance name, so the
# application refuses at boot with a sentence that says which value is wrong - a
# customer's name that is merely unknown is no longer a failure, which is the point.
step "deploying a tag that cannot boot to vakproef1 (must fail and change nothing)"
docker tag "$IMAGE" "${IMAGE%:*}:broken"
sed -i 's/^TENANT=.*/TENANT=not a tenant/' "$WORK/${NAMES[0]}/.env"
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
sed -i "s/^TENANT=.*/TENANT=${NAMES[0]}/" "$WORK/${NAMES[0]}/.env"
( cd "$WORK/${NAMES[0]}" \
    && COMPOSE_FILE="docker-compose.prod.yml:docker-compose.dryrun.yml" \
       ./deploy-instance.sh --no-pull --wait 180 "$TAG" ) >/dev/null \
    || fail "${NAMES[0]} did not come back after the failed deploy was cleaned up"
final="$(status_for "${HOSTS[0]}" "${PORTS[0]}")"
[ "$final" = "200" ] || fail "${NAMES[0]} is not back on /up 200 after the failed deploy (${final})"
printf 'dryrun: %s answers /up 200 again after the failed deploy\n' "${NAMES[0]}"

# -- an instance that was not given a port, refused ---------------------------
#
# A port used to be invented (`APP_PORT` defaulted to 8095), which is how the second
# instance on the server was deployed on the first one's port: the deploy printed
# `url https://vakproef2... -> 127.0.0.1:8095` for both, and one instance's /up answered
# for the other. The port is required now, and an absent one stops the run.
step "deploying vakproef2 without APP_PORT (must be refused, naming the value)"
cp "$WORK/${NAMES[1]}/.env" "$WORK/${NAMES[1]}/.env.keep"
sed -i '/^APP_PORT=/d' "$WORK/${NAMES[1]}/.env"

if ( cd "$WORK/${NAMES[1]}" \
        && COMPOSE_FILE="docker-compose.prod.yml:docker-compose.dryrun.yml" \
           ./deploy-instance.sh --no-pull --wait 30 "$TAG" ) 2>&1 | tail -3 | tee "$WORK/no-port.log"; then
    fail "a deploy with no APP_PORT was accepted instead of refused"
fi
grep -q 'must set APP_PORT' "$WORK/no-port.log" || fail "the refusal does not name APP_PORT"
printf 'dryrun: refused: %s\n' "$(grep 'must set APP_PORT' "$WORK/no-port.log" | tail -1)"

# The file the next step edits, back to what the provisioning wrote: the missing line has
# to be put back before the line can be given a wrong value.
cp "$WORK/${NAMES[1]}/.env.keep" "$WORK/${NAMES[1]}/.env"

# -- two instances on one loopback port, refused ------------------------------
#
# The same mistake with the port written down and wrong. Docker would refuse the binding
# eventually, in the middle of `compose up`, as a message about a socket; the deploy says
# which instance holds the port before it pulls anything.
step "deploying vakproef2 on vakproef1's port ${PORTS[0]} (must be refused, naming the holder)"
sed -i "s/^APP_PORT=.*/APP_PORT=${PORTS[0]}/" "$WORK/${NAMES[1]}/.env"

if ( cd "$WORK/${NAMES[1]}" \
        && COMPOSE_FILE="docker-compose.prod.yml:docker-compose.dryrun.yml" \
           ./deploy-instance.sh --no-pull --wait 30 "$TAG" ) 2>&1 | tail -3 | tee "$WORK/overlap.log"; then
    fail "a second instance on the first instance's port was accepted"
fi
grep -q 'is already published by' "$WORK/overlap.log" || fail "the refusal does not name the instance that holds the port"
grep -q "${NAMES[0]}" "$WORK/overlap.log" || fail "the refusal does not name ${NAMES[0]} as the holder"
printf 'dryrun: refused: %s\n' "$(grep 'is already published by' "$WORK/overlap.log" | tail -1)"

# Neither refusal may have touched the instance that was already running: a deploy that
# fails on a wrong line is a deploy that leaves the healthy instance alone.
for index in 0 1; do
    still="$(status_for "${HOSTS[$index]}" "${PORTS[$index]}")"
    [ "$still" = "200" ] || fail "${NAMES[$index]} stopped answering after the refused deploys (${still})"
done
printf 'dryrun: both refusals left %s and %s answering /up 200\n' "${NAMES[0]}" "${NAMES[1]}"

cp "$WORK/${NAMES[1]}/.env.keep" "$WORK/${NAMES[1]}/.env"
rm -f "$WORK/${NAMES[1]}/.env.keep"

step "two instances, one image, a no-op re-deploy, a failed deploy that changed nothing"

# -- the identity is data, not a list ----------------------------------------
#
# The first real deploy stopped at the app's own boot: TENANT="vakproef1" is not a known
# instance. A name this repository has never seen has to boot too, or the third customer
# is a pull request. Renaming one instance to a name nobody wrote anywhere proves it.
step "renaming vakproef2 to a customer name this repository has never seen"
# A tag of its own, because the deploy is idempotent: an edited .env is not part of "what
# changed" (compose does not look inside the file), so a re-deploy of the same tag would
# answer "nothing to do" and prove nothing about the new name.
docker tag "$IMAGE" "${IMAGE%:*}:identity"
sed -i 's/^TENANT=.*/TENANT=zorg-groep-noord/' "$WORK/${NAMES[1]}/.env"
( cd "$WORK/${NAMES[1]}" \
    && COMPOSE_FILE="docker-compose.prod.yml:docker-compose.dryrun.yml" \
       ./deploy-instance.sh --no-pull --wait 180 identity ) >/dev/null \
    || fail "an instance named zorg-groep-noord did not deploy; the identity is still a list"
renamed="$( cd "$WORK/${NAMES[1]}" \
    && COMPOSE_FILE="docker-compose.prod.yml:docker-compose.dryrun.yml" \
       docker compose --project-name "${NAMES[1]}" --env-file .env exec -T app php -r '
            require "vendor/autoload.php";
            $app = require "bootstrap/app.php";
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            echo config("instance.name");
        ' 2>/dev/null | tr -d '\r ' )"
[ "$renamed" = "zorg-groep-noord" ] || fail "the deployed instance calls itself ${renamed:-nothing}, not zorg-groep-noord"
printf 'dryrun: %s boots as TENANT=zorg-groep-noord, a name that is not in the repository\n' "${NAMES[1]}"

