#!/usr/bin/env bash
# Deploys one instance, on the server, from an image that CI already built.
#
# This is the only thing that runs deploy/docker-compose.prod.yml in production. The
# GitHub workflow does not compose anything: it copies this script, the compose file and
# nginx.conf into the instance's directory and runs this, over ssh, with the tag to
# deploy. So the command a person runs on a bad afternoon and the command CI runs on
# every merge are the same command (ADR-0012).
#
# What it does, in order, and why in this order:
#
#   1. take the lock          two deploys at once is two migrations at once
#   2. read the instance env  INSTANCE, TENANT, APP_PORT, APP_URL, IMAGE_REF, and the entries
#                             the compose file interpolates; nothing is guessed. A port has no
#                             default: one is per instance, and a wrong one is invisible.
#   3. compare with the tag it deployed last time, and stop if it is the same one
#                             a re-run of the same sha is not a deploy, and must not
#                             restart a healthy stack (the deploy is idempotent). The
#                             nginx config is part of that comparison: an edited
#                             nginx.conf behind the same tag is a deploy, and then it
#                             is *only* the config - no pull, no migrate, no `up`,
#                             because nothing in the image moved.
#   4. validate nginx.conf    against the image that will load it, in a container that is
#                             thrown away. A config nginx refuses stops the deploy here,
#                             before anything is pulled or migrated - the same promise the
#                             migration makes, one step earlier.
#   5. pull the image         fail here and nothing has changed
#   6. migrate                an explicit step, before the new containers exist, so a
#                             failed migration leaves the previous tag serving
#   7. up                     recreate what changed, leave the rest alone - and an edited
#                             .env is *not* part of "what changed": compose does
#                             not look inside the file, and Laravel caches its config at
#                             boot. Change the file by hand and run
#                             `docker compose --project-name <instance> --env-file
#                             .env up -d --force-recreate`, or the stack keeps
#                             serving the old values.
#   8. apply the nginx config a copy changes the file and the service definition does not,
#                             so `up` leaves nginx running: reload it, or recreate that
#                             one container when the copy replaced the file its bind
#                             mount pinned. Both end by asking the container which config
#                             it holds, and failing the deploy when the answer is not the
#                             one this deploy shipped.
#   9. wait for /up           with the instance's own Host header: a stack that answers
#                             under another name is a stack with the wrong APP_URL
#  10. roll back on failure   to the tag that was deployed before, and exit non-zero, so
#                             the run is red and the instance is not left half-new
#
# The one thing it cannot undo is a migration: the new schema stays when the image goes
# back. docs/runbook.md, "Rollback", says what that costs.
#
# Usage: ./deploy-instance.sh [options] [tag]
#   tag                  the image tag to deploy (a commit sha). Omitted: --status only.
#   --dir <path>         the instance directory (default: the directory of this script)
#   --wait <seconds>     how long to wait for /up (default 180)
#   --no-pull            do not pull; the image is already here (a local dry run)
#   --status             say what is deployed and stop; changes nothing
#
# Exit codes: 0 deployed or already there, 1 deploy failed (previous tag restored when
# there was one), 2 the invocation or the instance directory is wrong.
set -euo pipefail

DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
WAIT=180
PULL=yes
STATUS=no
TAG=""

die() { printf 'deploy: %s\n' "$*" >&2; exit 2; }

while [ "$#" -gt 0 ]; do
    case "$1" in
        --dir)    DIR="${2:?--dir needs a path}"; shift 2 ;;
        --wait)   WAIT="${2:?--wait needs seconds}"; shift 2 ;;
        --no-pull) PULL=no; shift ;;
        --status) STATUS=yes; shift ;;
        -h|--help) sed -n '2,45p' "${BASH_SOURCE[0]}" | sed 's/^# \{0,1\}//'; exit 0 ;;
        -*)       die "unknown option $1" ;;
        *)        TAG="$1"; shift ;;
    esac
done

cd "$DIR" || die "cannot enter $DIR"

# The instance's own environment, at $DEPLOY_PATH/.env. It is called `.env` because that
# is what compose reads without an argument, so the two halves cannot disagree - and it is
# the name the hosts were provisioned with. The script used to say instance.env, the
# compose file said .env, and the first real deploy stopped on a file that existed under
# the other name (run 47655674356). An old host is told to rename it rather than guessed at.
ENV_FILE="${ENV_FILE:-.env}"

if [ ! -f "$ENV_FILE" ] && [ -f instance.env ]; then
    die "$DIR has instance.env and no .env: rename it (mv instance.env .env), because this script and deploy/docker-compose.prod.yml both read .env"
fi

[ -f "$ENV_FILE" ] || die "$DIR/$ENV_FILE does not exist: that file is the instance"

# One value out of the env file, without sourcing it: a password with a space in it, a
# `#`, or a `$(...)` is a value here, not something for the shell to run.
env_get() {
    awk -v key="$1" '
        index($0, key "=") == 1 {
            value = substr($0, length(key) + 2)
            sub(/\r$/, "", value)
            if (value ~ /^".*"$/ || value ~ /^\x27.*\x27$/) value = substr(value, 2, length(value) - 2)
            print value
            exit
        }
    ' "$ENV_FILE"
}

INSTANCE="$(env_get INSTANCE)"
[ -n "$INSTANCE" ] || die "$ENV_FILE must set INSTANCE (the compose project name)"

# The identity the application boots as. Refused here and not 90 seconds later in a
# container's log, for the same reason APP_KEY is: the app stops the boot on an empty
# TENANT too, and a deploy that reports "did not come up" hides the one line that says why.
TENANT="$(env_get TENANT)"
[ -n "$TENANT" ] || die "$ENV_FILE must set TENANT (this instance's own name: lowercase letters, digits and dashes, for example vakproef1)"

# No default, on purpose. This read `:-8095`, so the second instance on a host was
# deployed on the first instance's port and the run printed
# 'url https://vakproef2... -> 127.0.0.1:8095' for both: one instance's health check
# answering for the other. A port is per instance, so it is required, not invented.
APP_PORT="$(env_get APP_PORT)"
[ -n "$APP_PORT" ] || die "$ENV_FILE must set APP_PORT (the loopback port the host's nginx forwards to this instance; it has no default, because two instances on one port is one instance answering for the other)"
case "$APP_PORT" in
    *[!0-9]*) die "APP_PORT must be a port number, and \"$APP_PORT\" is not" ;;
esac
APP_URL="$(env_get APP_URL)"
IMAGE_REF="$(env_get IMAGE_REF)"; IMAGE_REF="${IMAGE_REF:-ghcr.io/mjmeijerman/project-x/app}"

# The host half of APP_URL: the Host header the health check sends, so the request goes
# through the same trusted-host test a browser does (PW-12).
APP_HOST="$(printf '%s' "$APP_URL" | sed -e 's#^[a-z]*://##' -e 's#/.*$##')"
[ -n "$APP_HOST" ] || die "$ENV_FILE must set APP_URL (the instance's own address)"

# COMPOSE_FILE is compose's own way of taking more than one file; the dry run uses it to
# add a throwaway network, the server uses the one file.
export COMPOSE_FILE="${COMPOSE_FILE:-docker-compose.prod.yml}"
export ENV_FILE

compose() { docker compose --project-name "$INSTANCE" --env-file "$ENV_FILE" "$@"; }

DEPLOYED_FILE="$DIR/.deployed-tag"
previous="$(cat "$DEPLOYED_FILE" 2>/dev/null || true)"

# The nginx config this instance's container was last told to load, as a sha of the file.
# A config is the one part of a deploy compose does not compare: an edit behind a bind
# mount changes neither the image nor the service definition, so `up -d` leaves the nginx
# container alone and it keeps serving the config it started with. #72 shipped a policy
# for static files exactly that way - /opt/vakproef1/nginx.conf was current, .deployed-tag
# was the new sha, and `docker exec vakproef1-nginx-1 grep -c file_csp
# /etc/nginx/conf.d/default.conf` answered 0 for weeks while /favicon.ico carried no policy
# at all. This file is what lets a deploy notice. Absent (a box deployed before this line
# existed) means "not known to be served", so the first deploy after it applies what is on
# disk instead of trusting a tag.
CONFIG_FILE="$DIR/.deployed-nginx"
applied_config="$(cat "$CONFIG_FILE" 2>/dev/null || true)"
# Empty when the file is not here at all, so `--status` still says what it knows and the deploy
# itself dies with the one sentence that explains what is missing.
shipped_config="$( [ -f "$DIR/nginx.conf" ] && sha256sum "$DIR/nginx.conf" | awk '{print $1}' || true)"

image_for() { printf '%s:%s' "$IMAGE_REF" "$1"; }

running() {
    [ -n "$(compose ps --status running --quiet app 2>/dev/null || true)" ]
}

# -- the nginx config, in the container that serves it ------------------------

# The last config this instance is known to have served, kept as content and not only as a
# sha: a config nginx refuses is already on disk - the copy happened before this script ran,
# and the bind mount means the running container reads that path - so putting the last good
# one back is what makes "the stack was not touched" true of the disk too, and not only of the
# process that is still holding yesterday's config in memory.
LAST_GOOD="$DIR/.nginx.conf.last-good"

restore_last_good_config() {
    [ -f "$LAST_GOOD" ] || return 0

    cat "$LAST_GOOD" > "$DIR/nginx.conf"
    printf 'deploy: put the config this instance last served back on disk (%s), so a restart of its nginx does not load the refused one\n' \
        "$(sha256sum "$DIR/nginx.conf" | awk '{print $1}' | cut -c1-12)" >&2
}

# The image this stack runs nginx from, read from the stack and not assumed: a probe against
# a different nginx than the one that will load the file proves something about the wrong
# binary. The running container is the truth when there is one; on a first deploy it is the
# compose file that says it.
nginx_image() {
    local image

    image="$(compose ps -q nginx 2>/dev/null | head -1 \
        | xargs -r docker inspect --format '{{.Config.Image}}' 2>/dev/null || true)"

    if [ -z "$image" ]; then
        image="$(compose config --images 2>/dev/null | grep -E 'nginx:' | head -1 || true)"
    fi

    printf '%s' "$image"
}

# Validate the file this deploy shipped, not the file the container happens to hold.
#
# That distinction is the whole defect: after a copy that replaced the inode, the file inside
# the container and the file next to this script are two different files with one name, so
# `compose exec nginx nginx -t` validates yesterday's config and happily passes. Here the
# shipped file is mounted where the compose file mounts it, in a container that is thrown
# away afterwards - so this fails on a config the running nginx is not even holding.
validate_shipped_config() {
    if [ -z "$1" ]; then
        printf 'deploy: cannot tell which nginx image to validate against\n' >&2
        return 1
    fi

    docker run --rm -v "$DIR/nginx.conf:/etc/nginx/conf.d/default.conf:ro" "$1" nginx -t
}

# The inode answers "does this container read the file on disk": a bind mount of a file pins
# one inode, and a copy that writes a new file and renames it over the old one (rsync does
# that by default) leaves the container reading the copy it was created with.
container_config_inode() {
    docker exec "$1" stat -c %i /etc/nginx/conf.d/default.conf 2>/dev/null || true
}

# What the container actually holds, which is the second question: the same path is not the
# same content, and only the content says a reload or a recreate did anything.
container_config_sha() {
    docker exec "$1" sha256sum /etc/nginx/conf.d/default.conf 2>/dev/null | awk '{print $1}' || true
}

# Make the running nginx serve the config on disk, or fail the deploy saying why not.
#
# Two ways, and the file system decides which one:
#
#   reload     the container still reads the file on disk, so nginx loaded a config from
#              this path when it started and one HUP makes it read the current edition.
#              No downtime, nothing else restarted, no request lost: the normal case, and
#              the reason this is a reload rather than a recreate (a recreate is a second
#              of the instance's only listener, on every deploy, for nothing).
#   recreate   the copy replaced the inode, so the container and the host hold different
#              files with the same name. A reload re-reads the container's own copy and
#              reports success - the deploy that lies. Only a new container re-resolves the
#              bind mount, so that is the one case that pays for it.
#
# Both end in the same two witnesses, asked inside the container: it holds the inode that is
# on disk, and it holds the content this deploy shipped. "The reload exited 0" is a claim
# about a signal, never about a file.
apply_nginx_config() {
    local id

    id="$(compose ps -q nginx 2>/dev/null | head -1 || true)"
    if [ -z "$id" ]; then
        printf 'deploy: %s has no nginx container to serve its config\n' "$INSTANCE" >&2
        return 1
    fi

    if [ "$(container_config_inode "$id")" != "$(stat -c %i "$DIR/nginx.conf")" ]; then
        echo "deploy: $INSTANCE nginx still holds the config the copy replaced; recreating that container to re-resolve the mount"

        compose up -d --no-deps --force-recreate nginx || {
            printf 'deploy: %s nginx did not come back after the recreate\n' "$INSTANCE" >&2
            return 1
        }

        id="$(compose ps -q nginx 2>/dev/null | head -1 || true)"
    else
        compose exec -T nginx nginx -t || return 1
        compose exec -T nginx nginx -s reload || return 1
    fi

    if [ -z "$id" ]; then
        printf 'deploy: %s has no nginx container after applying its config\n' "$INSTANCE" >&2
        return 1
    fi

    if [ "$(container_config_inode "$id")" != "$(stat -c %i "$DIR/nginx.conf")" ]; then
        printf 'deploy: %s nginx is not holding the config on disk after the apply\n' "$INSTANCE" >&2
        return 1
    fi

    if [ "$(container_config_sha "$id")" != "$shipped_config" ]; then
        printf 'deploy: %s nginx holds a different config than the one this deploy shipped\n' "$INSTANCE" >&2
        return 1
    fi

    # Recorded here and nowhere earlier: this file means "the container is holding this
    # config", and the idempotency check in a minute has to be able to trust it. The content
    # is kept next to the sha for the one case that needs it: a later config that nginx
    # refuses gets replaced by this one.
    printf '%s\n' "$shipped_config" > "$CONFIG_FILE"
    cp "$DIR/nginx.conf" "$LAST_GOOD"
    printf 'deploy: nginx serves the shipped config (%s)\n' "${shipped_config:0:12}"
}

# What nginx answers, not what it was told: the number of Content-Security-Policy headers on
# a file the image serves from disk. One is the point of the map in deploy/nginx.conf; zero
# is the defect this whole step exists for, and two would be the intersection the panel's
# Alpine components died on. A line in the log and not an exit code: which policy a path
# carries is deploy/nginx.conf's business, and tests/Arch/EdgeHeaderConfigTest.php owns it.
static_file_policy_headers() {
    if ! command -v curl >/dev/null 2>&1; then
        printf 'not checked (no curl here)'
        return 0
    fi

    curl -sI --max-time 5 -H "Host: $APP_HOST" "http://127.0.0.1:$APP_PORT/favicon.ico" 2>/dev/null \
        | grep -ci '^content-security-policy:' || true
}

# What /up answers right now, so a failure can say what changed and what did not: an
# instance that was already answering 500 before a config-only deploy is not an instance
# this deploy broke, and a report that does not say so sends someone to the wrong log.
up_code() {
    if command -v curl >/dev/null 2>&1; then
        curl -s -o /dev/null -w '%{http_code}' --max-time 5 \
            -H "Host: $APP_HOST" "http://127.0.0.1:$APP_PORT/up" 2>/dev/null || printf 'no answer'
    else
        printf 'unknown (no curl here)'
    fi
}

# One HTTP request per second to the published port, with the instance's own name: a 200
# under its own Host header and nothing else is what "this instance is up" means.
healthy() {
    local attempt=0

    while [ "$attempt" -lt "$(( WAIT / 3 ))" ]; do
        attempt=$(( attempt + 1 ))

        if command -v curl >/dev/null 2>&1; then
            if [ "$(curl -s -o /dev/null -w '%{http_code}' --max-time 5 \
                -H "Host: $APP_HOST" "http://127.0.0.1:$APP_PORT/up" 2>/dev/null || true)" = "200" ]; then
                return 0
            fi
        elif compose exec -T nginx wget -q -O /dev/null -T 5 http://127.0.0.1/up >/dev/null 2>&1; then
            return 0
        fi

        sleep 3
    done

    return 1
}

# The end of a deploy that worked, in one place: a config-only deploy and a tag deploy reach
# the same three witnesses (the recorded tag, /up under the instance's own Host header, and
# the policy a static file answers with), and neither may report success without them.
deployed() {
    printf '%s\n' "$TAG" > "$DEPLOYED_FILE"
    echo "deploy: $INSTANCE is on $TAG; $APP_URL answered /up 200 on 127.0.0.1:$APP_PORT"
    printf 'deploy: a static file answers with %s Content-Security-Policy header(s)\n' "$(static_file_policy_headers)"
    echo "deploy: mail $(mail_state)"
    compose ps
}

report_state() {
    printf 'deploy: instance %s, directory %s\n' "$INSTANCE" "$DIR"
    printf 'deploy: url %s -> 127.0.0.1:%s\n' "$APP_URL" "$APP_PORT"
    printf 'deploy: deployed tag %s\n' "${previous:-<none>}"
    printf 'deploy: nginx config %s\n' "${applied_config:-<not recorded>}"
    printf 'deploy: image %s\n' "$(image_for "${previous:-latest}")"
    printf 'deploy: mail %s\n' "$(mail_state)"
    compose ps || true
}

# Mail is the one part of a deploy that has nothing to assert: /up answers 200 whether or
# not a single message can leave, and the first person to notice is a customer waiting for
# an invitation. So the deploy asks the container the same question the entrypoint asked at
# boot (docker/entrypoint.sh) and prints the answer. A relay that is down is not a reason
# to roll back a working site, which is why this is a line and not an exit code.
mail_state() {
    compose exec -T app php -r '
        $mailer = getenv("MAIL_MAILER") ?: "smtp";
        $host = getenv("MAIL_HOST") ?: "127.0.0.1";
        $port = (int) (getenv("MAIL_PORT") ?: 25);
        if ($mailer === "sendmail") {
            echo "MAIL_MAILER=sendmail, and this image has no /usr/sbin/sendmail: no mail can leave";
            exit(0);
        }
        if ($mailer !== "smtp" && $mailer !== "smtps") {
            printf("%s: mail is written to the log and never sent", $mailer);
            exit(0);
        }
        if (@fsockopen($host, $port, $errno, $errstr, 5)) {
            printf("%s at %s:%d answers, mail can leave", $mailer, $host, $port);
            exit(0);
        }
        printf("NOTHING ANSWERS on %s:%d (%s): invitations, password resets and 2FA codes will not arrive", $host, $port, $errstr ?: "no answer");
    ' 2>/dev/null || printf 'not checked: the instance did not answer a shell command';
}

if [ "$STATUS" = yes ]; then
    report_state
    exit 0
fi

[ -n "$TAG" ] || die "usage: $0 [--dir <path>] [--wait <s>] [--no-pull] [--status] <tag>"

[ -n "$shipped_config" ] || die "$DIR/nginx.conf is missing: deploy/nginx.conf is copied next to this script on every deploy, and the instance's nginx container serves exactly that file"

# The two values a stack cannot boot without, said here rather than 90 seconds later in a
# container's log: an empty APP_KEY is replaced by key:generate on the first boot, and
# every session, every encrypted column and every signed link dies with it; an empty
# DB_PASSWORD surfaces as "access denied" from inside the app, which a deploy reports as
# "did not come up". Both belong in the instance's file, and neither is a default.
if [ -z "$(env_get APP_KEY)" ]; then
    die "$DIR/$ENV_FILE must set APP_KEY (docker run --rm <image> php artisan key:generate --show); an empty one is rotated by the first boot and takes every session and encrypted value with it"
fi

if [ -z "$(env_get DB_PASSWORD)" ]; then
    die "$DIR/$ENV_FILE must set DB_PASSWORD (the password of the instance's database login, from provisioning)"
fi

# Two instances on one loopback port is one instance answering for the other, and the
# deploy that made the mistake looks like the deploy that worked. Docker would refuse
# the binding eventually, in the middle of `compose up`, with a message about a socket;
# this says which instance holds the port before anything is pulled.
holders="$(docker ps --filter "publish=$APP_PORT" --format '{{.Label "com.docker.compose.project"}}\t{{.Names}}' 2>/dev/null \
    | awk -F'\t' -v own="$INSTANCE" '$1 != own { print ($1 == "" ? $2 : $1) }' \
    | sort -u | tr '\n' ' ' || true)"

if [ -n "$holders" ]; then
    die "APP_PORT=$APP_PORT is already published by ${holders% }: $APP_PORT belongs to that instance, and a second instance on it makes one instance's /up answer for the other (give this instance its own loopback port)"
fi

# Two deploys at once is two migrations at once. flock is on the instance directory, so
# a deploy that arrives during another waits its turn instead of interleaving.
exec 9>"$DIR/.deploy.lock"
if ! flock -n 9; then
    die "another deploy of $INSTANCE is running ($DIR/.deploy.lock)"
fi

IMAGE="$(image_for "$TAG")"

# The tag and the config, both. A deploy of the same tag with an edited nginx.conf is not a
# no-op: .deployed-tag says which image is live and cannot say whether the running nginx ever
# loaded the file next to it. That is the sha in .deployed-nginx, and it is why an edit alone
# still reaches the reload below.
if [ "$TAG" = "$previous" ] && running && healthy && [ "$applied_config" = "$shipped_config" ]; then
    echo "deploy: $INSTANCE is already on $TAG and serves the shipped nginx config; nothing to do"
    exit 0
fi

# -- the config, before anything is touched ----------------------------------
#
# Before the pull and the migration, so a config nginx refuses costs this instance nothing:
# the promise a failed migration already makes, one step earlier and cheaper.
NGINX_IMAGE="$(nginx_image)"
if [ -z "$NGINX_IMAGE" ]; then
    printf 'deploy: cannot tell which nginx image %s runs, so its config cannot be validated\n' "$INSTANCE" >&2
    exit 1
fi

echo "deploy: validating nginx.conf against $NGINX_IMAGE"
if ! validate_shipped_config "$NGINX_IMAGE"; then
    printf 'deploy: nginx refused the shipped config; nothing was pulled, nothing was migrated and %s is still on %s\n' \
        "$INSTANCE" "${previous:-nothing}" >&2
    restore_last_good_config
    exit 1
fi

# The tag did not move, so nothing in the image changed and no migration can be new: the only
# thing that changed is the file next to the compose file, and applying that alone is also the
# only correct thing to do. `compose run --rm app php artisan migrate` boots a second copy of
# the app against the same storage volume, the entrypoint clears and rebuilds the compiled
# views, and the *running* app is left holding paths to view files that are now gone: every
# page then dies on `filemtime(): stat failed for .../storage/framework/views/<hash>.php` and
# /up answers 500. A tag move recreates the app and hides that; here nothing would recreate it.
if [ "$TAG" = "$previous" ] && running; then
    echo "deploy: $TAG is already running, so only the shipped nginx config is applied"

    before="$(up_code)"
    if [ "$before" != "200" ]; then
        printf 'deploy: %s answered /up %s before this deploy touched anything; only the nginx config changes here\n' \
            "$INSTANCE" "$before" >&2
    fi

    if apply_nginx_config && healthy; then
        deployed
        exit 0
    fi

    echo "deploy: $INSTANCE did not serve the shipped nginx config" >&2
    compose ps >&2 || true
    compose logs --tail 40 nginx app >&2 || true
    printf 'deploy: %s is still on %s; /up answered %s before the config change and %s after it, and a person has to look at it\n' \
        "$INSTANCE" "$TAG" "$before" "$(up_code)" >&2
    exit 1
fi

if [ "$PULL" = yes ]; then
    echo "deploy: pulling $IMAGE"
    docker pull "$IMAGE" || die "cannot pull $IMAGE: has CI pushed this commit's image, and is the GHCR login still valid?"
fi

docker image inspect "$IMAGE" >/dev/null 2>&1 || die "$IMAGE is not here; without --no-pull this script pulls it"

# Exported, so every later compose call (migrate, up, rollback) asks for this tag without
# rewriting the instance's env file: shell environment beats --env-file.
export IMAGE_TAG="$TAG"

echo "deploy: migrating on $IMAGE"
# Redis first, and only Redis: the app's entrypoint waits for it before it will run a single
# artisan command (cache, session and queue all live there), while nothing serves traffic
# yet. --no-deps then keeps the migration off the app container the old tag is still using.
compose up -d --wait redis || die "cannot start redis for $INSTANCE; the stack was not touched"
if ! compose run --rm --no-deps app php artisan migrate --force --no-interaction; then
    echo "deploy: migration failed; the stack was not touched and $INSTANCE is still on ${previous:-nothing}" >&2
    exit 1
fi

echo "deploy: starting $TAG"
if compose up -d --remove-orphans --no-build && apply_nginx_config && healthy; then
    deployed
    exit 0
fi

# -- failed: say what broke, put the previous tag back -------------------------

echo "deploy: $INSTANCE did not come up on $TAG after ${WAIT}s" >&2
compose ps >&2 || true
compose logs --tail 40 app nginx >&2 || true

if [ -z "$previous" ] || [ "$previous" = "$TAG" ]; then
    echo "deploy: no earlier tag to go back to; $INSTANCE is down and needs a person" >&2
    exit 1
fi

echo "deploy: rolling $INSTANCE back to $previous" >&2
export IMAGE_TAG="$previous"

if compose up -d --remove-orphans --no-build && healthy; then
    printf '%s\n' "$previous" > "$DEPLOYED_FILE"
    echo "deploy: $INSTANCE is back on $previous; $TAG failed" >&2
else
    echo "deploy: the rollback to $previous did not come up either; $INSTANCE needs a person now" >&2
    compose logs --tail 40 app nginx >&2 || true
fi

exit 1
