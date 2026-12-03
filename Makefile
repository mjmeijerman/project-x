# Vakproef - one entry point for everything.
#
# No host PHP, no host Composer, no host Node: every target below runs inside
# the containers defined in docker/compose.yml.

SHELL := /bin/bash

# One compose project per checkout, named after the directory the checkout sits in.
# Two checkouts - a worktree next to this one, or the two instances of ADR-0004 -
# then get their own containers, volumes and database instead of adopting each
# other's. Before this, docker/compose.yml carried a fixed `name: vakproef`, so a
# second `make up` anywhere on the machine took over the first checkout's stack.
CHECKOUT := $(shell basename "$(CURDIR)" | tr 'A-Z' 'a-z' | sed 's/[^a-z0-9_.-]/-/g')
COMPOSE_PROJECT ?= vakproef-$(CHECKOUT)
export COMPOSE_PROJECT_NAME := $(COMPOSE_PROJECT)

# The test stack is always a second project: `make test` and `make ci` run in it,
# so a test run cannot restart, migrate or seed the stack a developer has open in
# the browser. It publishes no host ports, so the two stacks cannot collide either.
TEST_PROJECT := $(COMPOSE_PROJECT)-test

# CI adds a second compose file (docker/compose.ci.yml: the docker layer cache and
# the dependency caches its runner keeps between runs) by setting COMPOSE_OVERRIDE.
# Empty on a laptop, so nothing about the local loop changes.
COMPOSE_OVERRIDE ?=
COMPOSE := docker compose -f docker/compose.yml $(if $(COMPOSE_OVERRIDE),-f $(COMPOSE_OVERRIDE),)
TEST_COMPOSE := docker compose -p $(TEST_PROJECT) -f docker/compose.test.yml $(if $(COMPOSE_OVERRIDE),-f $(COMPOSE_OVERRIDE),)
DC := $(COMPOSE) exec -T app
TEST_DC := $(TEST_COMPOSE) exec -T app
# For the targets that need a service *started* (the mail catcher), not a command in a
# running container: `make mail STACK=test` reads the catcher the gate just filled.
STACK_COMPOSE := $(if $(filter test,$(STACK)),$(TEST_COMPOSE),$(COMPOSE))
# The coverage run needs xdebug in coverage mode; docker/compose.test.yml sets it
# to "off" for the plain suite runs, so this target overrides it for its own command.
TEST_DC_COVERAGE := $(TEST_COMPOSE) exec -T -e XDEBUG_MODE=coverage app
IMAGE := vakproef/app

# Where the docker layer cache lives. Outside every checkout on purpose: a cache
# inside the working tree is rebuilt from scratch by the next `git worktree add`,
# which is the case this is for. docker/buildx-build.sh imports it before a build and
# exports it (mode=max) after one, and `make reap` drops it once nothing has written
# to it for a week. XDG_CACHE_HOME is honoured when it is set.
XDG_CACHE_HOME ?= $(HOME)/.cache
BUILDX_CACHE_DIR ?= $(XDG_CACHE_HOME)/vakproef/buildx
export BUILDX_CACHE_DIR

# Where the panel answers; docker/compose.yml reads the same variable, so a second
# checkout can be checked on its own port.
APP_PORT ?= 8080

# Which stack a target talks to. `make ci` passes STACK=test for the steps that
# have to run inside the gate's stack; a CI runner keeps the default, because the
# development stack is the only stack it has (the workflow starts it by name).
STACK ?= dev
ifeq ($(STACK),test)
DC := $(TEST_DC)
endif

# CI exports BUILDX_BUILDER (the builder docker/setup-buildx-action created) and passes
# BUILD= to `make up` after it built the dev image itself. Both are empty on a laptop:
# `up` builds, and the plain local layer cache is the only cache.
BUILD ?= --build

.DEFAULT_GOAL := help
.PHONY: help env up down build restart sh logs ps test test-up test-down test-logs pest e2e mail demo coverage lint stan arch assets install image dev-image smoke ci doctor-uid filament migrate schemas fresh from-scratch queue guard pr-check reap

help: ## Show this overview
	@grep -E '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) | sort | awk 'BEGIN {FS = ":.*?## "}; {printf "\033[36m%-12s\033[0m %s\n", $$1, $$2}'

env: ## Create .env from .env.example when it is missing (best effort)
	@test -f .env || { cp .env.example .env 2>/dev/null && echo "env: created .env from .env.example" || echo "env: checkout is read-only; the compose environment is used instead (tests will log a phpdotenv warning about the missing .env)" >&2; }

up: env ## Start the local stack (builds the dev image when needed)
	$(COMPOSE) up -d --wait mariadb
	@$(MAKE) --no-print-directory schemas
	$(COMPOSE) up -d $(BUILD) --wait --wait-timeout 300
	@# A volume that predates a new context gets the new schema from `schemas`, but its
	@# tables are still missing: `up` applies them, so a fresh pull never meets a page
	@# that 500s on a table that does not exist yet. A container that was recreated
	@# migrated already; this is the cheap second half that makes it true either way.
	$(DC) php artisan migrate --force
	@$(COMPOSE) ps

down: ## Stop the local stack
	$(COMPOSE) down --remove-orphans

build: ## Build the dev image only
	$(COMPOSE) build app

restart: ## Recreate the app and horizon containers
	$(COMPOSE) up -d --force-recreate app horizon

sh: ## Shell inside the app container
	$(COMPOSE) exec app bash

logs: ## Tail the logs of every service
	$(COMPOSE) logs -f --tail=100

ps: ## Container status
	$(COMPOSE) ps

install: ## Install Composer and Node dependencies inside the container
	$(DC) composer install --no-interaction --prefer-dist --no-progress
	$(DC) npm ci --no-audit --no-fund

# The test stack: own compose project, own MariaDB, no published ports. Its
# volumes belong to that project too, so `make test` cannot touch the vendor/,
# storage/ or database of the stack the browser is talking to. The costs are
# honest: a cold test stack installs both dependency sets once (Composer and npm,
# ~1 min), and the stack is thrown away afterwards so nothing is left behind.
#
# Both sets, because every gate step that needs a dependency runs here: the suites
# need vendor/, the asset build needs node_modules/. Installing them in the dev
# stack only was the bug that made `make ci` fail with `vite: not found`.
#
# The image is built only when it is missing. `docker compose build` would bypass
# the buildx builder CI created, so a forced build here would be cold on every run
# (the PR #2 lesson: a compose build step with 0 CACHED lines); CI loads
# vakproef/app:dev before this runs, and on a laptop `make ci` builds it with
# `make dev-image`.
test-up: ## Start the test stack and install its dependencies
	@docker image inspect $(IMAGE):dev >/dev/null 2>&1 || $(TEST_COMPOSE) build app
	$(TEST_COMPOSE) up -d --no-build --wait --wait-timeout 300
	$(TEST_DC) composer install --no-interaction --prefer-dist --no-progress
	$(TEST_DC) npm ci --no-audit --no-fund

test-down: ## Remove the test stack, its database and its volumes
	$(TEST_COMPOSE) down -v --remove-orphans

test-logs: ## Tail the test stack's logs
	$(TEST_COMPOSE) logs -f --tail=100

test: ## Run every Pest suite in the test stack, which is removed afterwards
	@$(MAKE) --no-print-directory test-up
	@$(TEST_DC) php artisan test; status=$$?; $(TEST_COMPOSE) down -v --remove-orphans; exit $$status

mail: ## Print the newest mail Mailpit caught, links and all (STACK=dev|test)
	@$(STACK_COMPOSE) up -d --wait mailpit
	@$(STACK_COMPOSE) run --rm --no-deps -e MAILPIT_API=http://mailpit:8025 app php scripts/mail.php

pest: ## Run every Pest suite in the current stack (STACK=dev|test)
	$(DC) php artisan test

# The browser journey: invitation, password, sign-in, two lessons, a certificate.
#
# It runs in the test stack because it writes: a fresh database, the demo admin, the
# journey seeder and the scheduler. The seeded catalog is relayed once after seeding,
# because the seed is not a request and there is no response to wait for; from then on
# every hop the browser looks at - the reserved seat after an invitation, the certificate
# after a pass - is published inside the request that causes it, so the journey does not
# wait for a scheduler tick.
e2e: ## Run the browser journey in the test stack (Playwright, no host browser needed)
	@$(MAKE) --no-print-directory test-up
	@$(TEST_DC) php artisan migrate:fresh --force
	@$(TEST_DC) php artisan vakproef:dev-admin
	@$(TEST_DC) php artisan db:seed --class=E2eSeeder --force
	@$(TEST_DC) php artisan catalog:outbox:relay --limit=1000
	@$(TEST_DC) php artisan trainee:outbox:relay --limit=1000
	@$(TEST_DC) php artisan outbox:relay --limit=1000
	@$(TEST_DC) php artisan certification:outbox:relay --limit=1000
	@$(TEST_DC) php artisan vakproef:outbox:relay --limit=1000
	@$(TEST_COMPOSE) --profile e2e up -d --no-build --force-recreate nginx
	@$(TEST_COMPOSE) --profile scheduler up -d --no-build --force-recreate scheduler
	$(TEST_COMPOSE) --profile e2e run --rm e2e; status=$$?; $(TEST_COMPOSE) --profile e2e stop nginx >/dev/null 2>&1 || true; $(TEST_COMPOSE) --profile scheduler stop scheduler >/dev/null 2>&1 || true; exit $$status

demo: ## Seed the demo Laravel course, its lesson quizzes and its final exam (STACK=dev|test)
	$(DC) php artisan db:seed --class=DemoCourseSeeder --force

coverage: ## Run the suites once with coverage and enforce the coverage gates
	@# Coverage instruments every line the suites touch, and the arch tests parse the whole
	@# source tree: the app's 256M is not the ceiling a measured run needs.
	@$(TEST_DC_COVERAGE) php -d memory_limit=1G ./vendor/bin/pest --coverage --coverage-clover=/tmp/clover.xml
	@$(TEST_DC_COVERAGE) php scripts/coverage-gate.php /tmp/clover.xml

lint: ## Check code style with Pint
	$(DC) ./vendor/bin/pint --test

stan: ## Static analysis with Larastan level 8
	$(DC) ./vendor/bin/phpstan analyse --memory-limit=1G --no-progress

assets: ## Build the frontend assets with Vite
	$(DC) npm run build

image: ## Build the production image
	./docker/buildx-build.sh prod $(IMAGE):prod

dev-image: ## Build the dev image with buildx (the gate builds it too)
	./docker/buildx-build.sh dev $(IMAGE):dev

smoke: ## Boot the production image and check that /up answers 200
	./docker/smoke-prod.sh $(IMAGE):prod

# The gate runs on the test stack from start to finish, so running it while the
# development stack is open in the browser changes nothing there. A failing step
# leaves the test stack up to look at (`make test-logs`); `make test-down` removes it.
#
# `dev-image` comes first: the gate is also the thing that proves the dev target of
# docker/Dockerfile still builds, and buildx is the builder whose cache works (the
# test stack only builds an image when none exists).
ci: ## The quality gate: identical locally and in CI, on the test stack
	@$(MAKE) --no-print-directory guard
	@$(MAKE) --no-print-directory dev-image
	@$(MAKE) --no-print-directory doctor-uid
	@$(MAKE) --no-print-directory test-up
	@$(MAKE) --no-print-directory lint STACK=test
	@$(MAKE) --no-print-directory stan STACK=test
	@$(MAKE) --no-print-directory coverage
	@$(MAKE) --no-print-directory assets STACK=test
	@$(MAKE) --no-print-directory e2e
	@$(MAKE) --no-print-directory image
	@$(MAKE) --no-print-directory smoke
	@$(MAKE) --no-print-directory test-down

guard: ## Fail when a workflow step reads a variable nothing set
	@./scripts/workflow-env-guard.sh

# The body gate the working agreement documents. `make pr-check BODY=body.md` refuses a
# body that would go out without a mission, a tier, a word about the tests and a Radar
# citation - seconds, no container, and the same four rules the reviewer applies by hand.
pr-check: ## Check a pull request body file: make pr-check BODY=<file>
	@BODY=$(BODY) ./scripts/pr-check.sh

reap: ## List what abandoned checkouts left behind (REAP=yes removes it)
	@./docker/reap.sh

doctor-uid: ## Prove the gate runs against a checkout another uid owns
	@./docker/doctor-uid.sh $(IMAGE):dev

filament: ## Publish the panel's CSS/JS into this checkout (a laptop only)
	$(DC) php artisan filament:upgrade

admin: ## Create an admin for the panel: make admin EMAIL=you@example.com
	@test -n "$(EMAIL)" || { echo "admin: set EMAIL, e.g. 'make admin EMAIL=beheer@example.com'"; exit 1; }
	$(DC) php artisan vakproef:admin "$(EMAIL)"

schemas: ## Create every schema the app connects to (idempotent, also on an existing volume)
	@$(COMPOSE) exec -T mariadb sh -c 'i=0; until mariadb -uroot -p"$$MARIADB_ROOT_PASSWORD" -e "select 1" >/dev/null 2>&1; do i=$$((i+1)); if [ $$i -gt 60 ]; then echo "schemas: MariaDB did not answer" >&2; exit 1; fi; sleep 1; done; mariadb -uroot -p"$$MARIADB_ROOT_PASSWORD" < /docker-entrypoint-initdb.d/10-schemas.sql'
	@# A replay that quietly did nothing is the bug this catches: every schema the file
	@# names has to answer afterwards, on a fresh volume and on one that predates a
	@# context. docker/mariadb-init.sql is the single list; tests/Arch/SchemaFilesTest.php
	@# keeps it in step with config/database.php.
	@expected="$$(awk 'tolower($$1)=="create" && tolower($$2)=="database" {gsub(/[^a-z0-9_]/, "", $$5); print $$5}' docker/mariadb-init.sql | sort -u)"; \
	actual="$$($(COMPOSE) exec -T mariadb sh -c 'mariadb -uroot -p"$$MARIADB_ROOT_PASSWORD" -N -B -e "show databases"' | sort -u)"; \
	for db in $$expected; do \
		echo "$$actual" | grep -qx "$$db" || { echo "schemas: $$db is missing after the replay" >&2; exit 1; }; \
	done; \
	echo "schemas: $$(echo "$$expected" | wc -w | tr -d ' ') schemas in place, $$(echo "$$expected" | tr '\n' ' ')"

migrate: schemas ## Run the database migrations
	$(DC) php artisan migrate --force

fresh: ## Drop all tables in the development database (needs FRESH=yes)
	@test "$(FRESH)" = yes || { echo "fresh: refusing: this drops every table in the $(COMPOSE_PROJECT) database."; echo "fresh: rerun as 'make fresh FRESH=yes' if that is what you want."; exit 1; }
	@env=$$($(DC) printenv APP_ENV 2>/dev/null); test "$$env" = local || { echo "fresh: refusing: the app runs with APP_ENV=$${env:-unset}, not local."; exit 1; }
	$(DC) php artisan migrate:fresh --force

from-scratch: ## Prove the loop from empty: volumes gone, stack up, demo admin, styled panel, then the gate
	@echo "from-scratch: removing $(COMPOSE_PROJECT), its volumes and its database"
	@$(COMPOSE) down -v --remove-orphans
	@$(MAKE) --no-print-directory up
	@echo "from-scratch: the demo course, bilingual, with a quiz per lesson and a final exam"
	@$(DC) php artisan db:seed --class=DemoCourseSeeder --force
	@# The check runs after the seed on purpose: it proves a published course reaches the
	@# learner side without anyone typing a relay command, which needs a course to exist.
	@./docker/dev-loop-check.sh "http://localhost:$(APP_PORT)"
	@echo "from-scratch: the panel answers and is styled; now the gate, which is the point"
	@$(MAKE) --no-print-directory ci
	@echo "from-scratch: and last, the housekeeping that keeps a machine with a worktree per change usable"
	@$(MAKE) --no-print-directory reap REAP=yes

queue: ## Run a queue worker in the foreground
	$(COMPOSE) exec horizon php artisan queue:work
