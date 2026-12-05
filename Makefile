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
GATE_COMPOSE := $(TEST_COMPOSE)
STACK_UP := test-up
else
GATE_COMPOSE := $(COMPOSE)
STACK_UP := up
endif

# Everything that can reach a database is started with this. phpunit.xml forces the
# suite settings but no longer names a database: the name comes from here, so a
# parallel worker, CI and a laptop all get their schema from one place instead of a
# constant in an XML file. tests/Integration/Database/TestEnvironmentTest.php pins it.
TEST_DATABASE ?= vakproef_testing
TEST_TEMPLATE_DATABASE ?= $(TEST_DATABASE)_template
# Measured on this machine (32 cores, 1011 tests): 8 processes 23.1 s, 16 processes 18.8 s,
# 24 17.2 s, 32 16.2 s - and the price of a process is a schema clone, about half a second
# each, paid before the suite starts. Sixteen is where the curve flattens and the clones are
# still cheaper than the seconds they save; the number stays a variable so CI can set its own.
TEST_PROCESSES ?= 16
DB_ENV := -e DB_DATABASE=$(TEST_DATABASE) \
	-e SHARED_DB_DATABASE=$(TEST_DATABASE) \
	-e CATALOG_DB_DATABASE=$(TEST_DATABASE) \
	-e ENROLLMENT_DB_DATABASE=$(TEST_DATABASE) \
	-e CERTIFICATION_DB_DATABASE=$(TEST_DATABASE) \
	-e TRAINEE_DB_DATABASE=$(TEST_DATABASE)
GATE := $(GATE_COMPOSE) exec -T $(DB_ENV) app

# Where `make ci-fast` writes one log per step, and where the gate stops being a
# sequence: lint, static analysis, the assets and the suites do not depend on each
# other once the stack is up, so they run at the same time and the slowest one is
# the cost instead of the sum.
CI_LOG_DIR ?= /tmp/vakproef-gate
export CI_LOG_DIR

# The lock files are the cache keys of everything that installs: a dependency set is
# rebuilt when, and only when, the file that describes it changed. A cached result
# that can be stale is worse than no cache.
COMPOSER_KEY := $(shell sha256sum composer.lock 2>/dev/null | cut -c1-32)
NPM_KEY := $(shell sha256sum package-lock.json 2>/dev/null | cut -c1-32)

# CI exports BUILDX_BUILDER (the builder docker/setup-buildx-action created) and passes
# BUILD= to `make up` after it built the dev image itself. Both are empty on a laptop:
# `up` builds, and the plain local layer cache is the only cache.
BUILD ?= --build

.DEFAULT_GOAL := help
.PHONY: help env up down build restart sh logs ps test test-up test-install test-down nuke-test test-reset test-db test-logs pest e2e mail demo coverage lint stan arch assets assets-now install image dev-image smoke ci ci-fast ci-full ci-quality ci-tests ci-browser doctor-uid filament migrate schemas fresh from-scratch queue guard pr-check reap e2e-check e2e-traces

help: ## Show this overview
	@# The pattern has to accept digits: `e2e` is a target and `e2e` was never listed.
	@grep -E '^[a-zA-Z0-9_-]+:.*?## ' $(MAKEFILE_LIST) | sort | awk 'BEGIN {FS = ":.*?## "}; {printf "\033[36m%-12s\033[0m %s\n", $$1, $$2}'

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
# ~1 min), and after that nothing is re-installed until a lock file changes.
#
# Both sets, because every gate step that needs a dependency runs here: the suites
# need vendor/, the asset build needs node_modules/. Installing them in the dev
# stack only was the bug that made `make ci` fail with `vite: not found`.
#
# One stack, one install. `make ci` and `make e2e` both need the test stack, and a
# second `up -d --wait` against a stack that is already healthy is a one-second no-op
# while the install next to it was a minute; both are guarded here, so a step that
# reuses the stack never pays for it again.
#
# The image is built only when it is missing. `docker compose build` would bypass
# the buildx builder CI created, so a forced build here would be cold on every run
# (the PR #2 lesson: a compose build step with 0 CACHED lines); CI loads
# vakproef/app:dev before this runs, and on a laptop `make ci` builds it with
# `make dev-image`.
test-up: ## Start the test stack, and install only what a lock file changed
	@docker image inspect $(IMAGE):dev >/dev/null 2>&1 || $(TEST_COMPOSE) build app
	@if [ -n "$$($(TEST_COMPOSE) ps --status running --quiet app 2>/dev/null)" ]; then \
		echo "test-up: the test stack is already running"; \
	else \
		$(TEST_COMPOSE) up -d --no-build --wait --wait-timeout 300; \
	fi
	@$(MAKE) --no-print-directory test-install

# The keys live in the storage volume, which survives `make test-down`: a run whose
# composer.lock and package-lock.json have not changed installs nothing at all.
test-install: ## Install Composer and Node dependencies in the test stack, keyed on the lock files
	@key=$$($(TEST_COMPOSE) exec -T app cat storage/.gate/composer.key 2>/dev/null || true); \
	if [ "$$key" = "$(COMPOSER_KEY)" ]; then \
		echo "test-install: vendor/ matches composer.lock ($(COMPOSER_KEY))"; \
	else \
		echo "test-install: composer install"; \
		$(TEST_DC) sh -c 'mkdir -p storage/.gate && echo $(COMPOSER_KEY) > storage/.gate/composer.key'; \
		$(TEST_DC) composer install --no-interaction --prefer-dist --no-progress; \
		$(TEST_DC) sh -c 'echo $(COMPOSER_KEY) > storage/.gate/composer.key'; \
	fi
	@key=$$($(TEST_COMPOSE) exec -T app cat storage/.gate/npm.key 2>/dev/null || true); \
	if [ "$$key" = "$(NPM_KEY)" ]; then \
		echo "test-install: node_modules/ matches package-lock.json ($(NPM_KEY))"; \
	else \
		echo "test-install: npm ci"; \
		$(TEST_DC) sh -c 'mkdir -p storage/.gate && echo $(NPM_KEY) > storage/.gate/npm.key'; \
		$(TEST_DC) npm ci --no-audit --no-fund; \
		$(TEST_DC) sh -c 'echo $(NPM_KEY) > storage/.gate/npm.key'; \
	fi

# Stopping is not deleting. The vendor, node_modules, phpstan and public/build
# volumes are the result of minutes of work and they do not go stale: a test run that
# starts by dropping them pays Composer, npm and a cold static analysis every time,
# which is most of what made the local gate cost ten times what CI costs.
test-down: ## Stop the test stack, keeping the dependency and cache volumes
	$(TEST_COMPOSE) down --remove-orphans

nuke-test: ## Remove the test stack and every volume it owns (the clean slate)
	$(TEST_COMPOSE) down -v --remove-orphans

test-reset: ## Recreate the test databases and the template the parallel suites clone
	$(GATE) php artisan migrate:fresh --force
	@$(TEST_COMPOSE) exec -T app rm -f storage/.gate/template.key
	@$(MAKE) --no-print-directory test-db

test-db: ## Build the migrated template database and one clone per parallel worker
	@GATE_PROJECT=$(if $(filter test,$(STACK)),$(TEST_PROJECT),$(COMPOSE_PROJECT)) \
	 GATE_COMPOSE_FILE=$(if $(filter test,$(STACK)),docker/compose.test.yml,docker/compose.yml) \
	 GATE_OVERRIDE=$(COMPOSE_OVERRIDE) \
	 ./scripts/test-databases.sh $(TEST_DATABASE) $(TEST_TEMPLATE_DATABASE) $(TEST_PROCESSES)

test-logs: ## Tail the test stack's logs
	$(TEST_COMPOSE) logs -f --tail=100

# The suites run in parallel: each worker gets its own clone of the migrated
# template database (`make test-db`), so `RefreshDatabase` never has to migrate and
# no worker can see another worker's rows. `Tests\TestCase` points every connection at
# the clone that belongs to the worker's TEST_TOKEN, and refuses any other schema.
test: ## Run every Pest suite in parallel, in the stack this target talks to
	@$(MAKE) --no-print-directory $(STACK_UP)
	@test -n "$(SKIP_TEST_DB)" || $(MAKE) --no-print-directory test-db
	$(GATE) php -d memory_limit=1G ./vendor/bin/pest --parallel --processes=$(TEST_PROCESSES)

mail: ## Print the newest mail Mailpit caught, links and all (STACK=dev|test)
	@$(STACK_COMPOSE) up -d --wait mailpit
	@$(STACK_COMPOSE) run --rm --no-deps -e MAILPIT_API=http://mailpit:8025 app php scripts/mail.php

pest: ## Run every Pest suite in parallel in the current stack (STACK=dev|test)
	$(GATE) ./vendor/bin/pest --parallel --processes=$(TEST_PROCESSES)

# The browser journey: invitation, password, sign-in, two lessons, a certificate.
#
# It runs in the test stack because it writes: a fresh database, the demo admin, the
# journey seeder and the scheduler. The seeded catalog is relayed once after seeding,
# because the seed is not a request and there is no response to wait for; from then on
# every hop the browser looks at - the reserved seat after an invitation, the certificate
# after a pass - is published inside the request that causes it, so the journey does not
# wait for a scheduler tick.
#
# One spec file per invocation, each from its own seeded instance: `scripts/e2e-reseed.sh`
# keeps one seeded template and restores it, so the per-spec price is a dump and a
# restore instead of a migration, a seed and five relays. Two specs in one run
# share a schema, a mail catcher and a throttle bucket per client, so the second one meets
# what the first left: a spent thirty-second code, a mail that belongs to a database that
# has been reseeded since, ten POSTs inside one minute. Those are the harness's artefacts,
# not the application's behaviour - a person arrives at an instance nobody has just used.
# Reseeding between spec files costs a few seconds and buys a failure that means something.
E2E_SPECS := $(sort $(notdir $(wildcard tests/e2e/*.spec.ts)))

# `make e2e SPEC=cropper` and `make e2e SPEC=cropper.spec.ts` both name
# tests/e2e/cropper.spec.ts; nothing means every spec. The name is resolved here, in
# make, so what reaches the container is never a shell variable run through a make
# function - the mistake that once handed Playwright the literal `$spec` and a path
# that does not exist inside /e2e, twice, with someone's afternoon charged to it.
SPEC ?=
E2E_SPEC := $(if $(strip $(SPEC)),$(if $(filter %.spec.ts,$(strip $(SPEC))),$(strip $(SPEC)),$(strip $(SPEC)).spec.ts),)
E2E_RUN := $(if $(E2E_SPEC),$(E2E_SPEC),$(E2E_SPECS))

# A SPEC that names no spec stops here, before a container starts. A path is refused
# by the same sentence, because SPEC is a file name in tests/e2e and the folder is
# what the container mounts at /e2e.
e2e-check:
	@spec="$(E2E_SPEC)"; \
	if [ -z "$$spec" ]; then exit 0; fi; \
	case " $(E2E_SPECS) " in \
		*" $$spec "*) exit 0;; \
	esac; \
	echo "e2e: SPEC=$(SPEC) is not a spec in tests/e2e; choose one of: $(E2E_SPECS)" >&2; \
	exit 2

# One line, because a recipe line is one shell: the loop below has to see every command
# of the reseed before it starts the spec.
E2E_DB_ENV := GATE_PROJECT=$(TEST_PROJECT) GATE_COMPOSE_FILE=docker/compose.test.yml GATE_OVERRIDE=$(COMPOSE_OVERRIDE)
E2E_RESEED := $(E2E_DB_ENV) ./scripts/e2e-reseed.sh $(TEST_DATABASE)

E2E_IMAGE := vakproef/e2e:1.56.0

# The journey's own image, built once. Its command used to `npm install
# @playwright/test` on every one of the nine invocations, which is nine downloads from
# the network per run; the install is a layer now (docker/e2e.Dockerfile), so a warm
# `make e2e` installs nothing at all and a CI runner installs it once per cache miss.
e2e-image: ## Build the browser journey's image (the test stack's Playwright container)
	@docker image inspect $(E2E_IMAGE) >/dev/null 2>&1 || $(TEST_COMPOSE) --profile e2e build e2e

e2e-traces: ## Copy the last browser journey's traces (and failure artefacts) to /tmp/e2e-traces
	@container=$(TEST_PROJECT)-e2e-run; \
	docker container inspect $$container >/dev/null 2>&1 || { \
		echo "e2e-traces: no browser container from a failed run; run \`make e2e\` first" >&2; exit 1; }; \
	rm -rf /tmp/e2e-traces && mkdir -p /tmp/e2e-traces; \
	docker cp $$container:/tmp/playwright-results/. /tmp/e2e-traces/ >/dev/null; \
	echo "e2e-traces: /tmp/e2e-traces (open one with: npx playwright show-trace /tmp/e2e-traces/<test>/trace.zip)"

e2e: e2e-check ## Run the browser journey in the test stack (Playwright, no host browser needed; SPEC=<name> runs one spec)
	@# The three steps a warm stack does not need help with: `make ci-full` has started the
	@# stack, built the browser image and compiled the assets before it gets here, and it
	@# sets E2E_NO_PREFLIGHT so the step checks what it is about to test instead of setting
	@# itself up all over again. A bare `make e2e` does all three.
	@if [ -z "$(E2E_NO_PREFLIGHT)" ]; then \
		$(MAKE) --no-print-directory test-up || exit 1; \
		$(MAKE) --no-print-directory e2e-image || exit 1; \
		$(TEST_DC) test -f public/build/manifest.json || STACK=test $(MAKE) --no-print-directory assets || exit 1; \
	fi
	@E2E_SPECS="$(E2E_RUN)" \
		TEST_PROJECT=$(TEST_PROJECT) GATE_COMPOSE_FILE=docker/compose.test.yml \
		GATE_OVERRIDE=$(COMPOSE_OVERRIDE) TEST_DATABASE=$(TEST_DATABASE) \
		TEST_TEMPLATE_DATABASE=$(TEST_TEMPLATE_DATABASE) ./scripts/e2e-run.sh

e2e-traces: ## Copy the last browser journey's traces (and failure artefacts) to /tmp/e2e-traces
	@container=$(TEST_PROJECT)-e2e-run; \
	docker container inspect $$container >/dev/null 2>&1 || { \
		echo "e2e-traces: no browser container from a failed run; run \`make e2e\` first" >&2; exit 1; }; \
	rm -rf /tmp/e2e-traces && mkdir -p /tmp/e2e-traces; \
	docker cp $$container:/tmp/playwright-results/. /tmp/e2e-traces/ >/dev/null; \
	echo "e2e-traces: /tmp/e2e-traces (open one with: npx playwright show-trace /tmp/e2e-traces/<test>/trace.zip)"

e2e: e2e-check ## Run the browser journey in the test stack (Playwright, no host browser needed; SPEC=<name> runs one spec)
	@$(MAKE) --no-print-directory test-up
	@$(MAKE) --no-print-directory e2e-image
	@# The panel builds FilePond from the compiled assets, and without them there is no
	@# file input on the appearance page at all: `cropper.spec.ts` then fails with "No logo
	@# file field on this page.", which reads like a page bug and is a missing
	@# `npm run build`. `make ci-full` has built them by the time it gets here; a bare
	@# `make e2e` on a cold stack has not.
	@$(TEST_DC) test -f public/build/manifest.json || STACK=test $(MAKE) --no-print-directory assets
	@# `up -d`, not a force-recreate: nginx resolves the application's address per request
	@# (services/nginx.conf keeps a resolver), so a recreated application needs no restart
	@# here, and a recreate of two services per run cost seconds to prove nothing changed.
	@E2E_SPECS="$(E2E_RUN)" \
		TEST_PROJECT=$(TEST_PROJECT) GATE_COMPOSE_FILE=docker/compose.test.yml \
		GATE_OVERRIDE=$(COMPOSE_OVERRIDE) TEST_DATABASE=$(TEST_DATABASE) \
		TEST_TEMPLATE_DATABASE=$(TEST_TEMPLATE_DATABASE) ./scripts/e2e-run.sh

demo: ## Seed the demo Laravel course, its lesson quizzes and its final exam (STACK=dev|test)
	$(DC) php artisan db:seed --class=DemoCourseSeeder --force

# pcov and not xdebug: xdebug is in the image for step debugging, and it charges for
# every measured line. pcov is compiled in and stays off until a command turns it on
# (docker/pcov.ini), so the plain suite pays nothing for it.
#
# Coverage stays serial: parallel workers cannot write one clover file, and the gate
# reads exactly one (scripts/coverage-gate.php, unchanged).
# The measured pass gets a schema of its own (`vakproef_testing_cov`, cloned from the same
# template `make test` uses). It used to run against `vakproef_testing` and that is only
# correct while the steps are sequential: `make ci-full` now runs coverage beside the suite
# run and beside the browser journey, and two processes on one schema fail with a lock
# rather than a line of coverage.
COVERAGE_DATABASE := $(TEST_DATABASE)_cov
COVERAGE_DB_ENV := -e DB_DATABASE=$(COVERAGE_DATABASE) \
	-e SHARED_DB_DATABASE=$(COVERAGE_DATABASE) \
	-e CATALOG_DB_DATABASE=$(COVERAGE_DATABASE) \
	-e ENROLLMENT_DB_DATABASE=$(COVERAGE_DATABASE) \
	-e CERTIFICATION_DB_DATABASE=$(COVERAGE_DATABASE) \
	-e TRAINEE_DB_DATABASE=$(COVERAGE_DATABASE)

coverage: ## Run the suites once with coverage (pcov, four chunks at once) and enforce the coverage gates
	@$(MAKE) --no-print-directory $(STACK_UP)
	@# Four chunks, each with a schema cloned from the same template `make test-db` builds:
	@# pcov cannot write one report from several processes, so each writes its own and the
	@# gate reads all four (scripts/coverage-gate.php). Coverage used to own
	@# `vakproef_testing`, which is only correct while the steps are sequential - `make
	@# ci-full` now runs it beside the suite run and beside the journey.
	@GATE_PROJECT=$(TEST_PROJECT) GATE_COMPOSE_FILE=docker/compose.test.yml \
		GATE_OVERRIDE=$(COMPOSE_OVERRIDE) TEST_DATABASE=$(TEST_DATABASE) \
		TEST_TEMPLATE_DATABASE=$(TEST_TEMPLATE_DATABASE) ./scripts/coverage-parallel.sh

lint: ## Check code style with Pint
	$(GATE) ./vendor/bin/pint --test

stan: ## Static analysis with Larastan level 8
	$(GATE) ./vendor/bin/phpstan analyse --memory-limit=1G --no-progress

# The three steps below are answers to their inputs (docker/, the lock files, resources/,
# the Vite config), and `scripts/gate-fingerprint.sh` says so: a step whose inputs are
# unchanged since it last passed on this machine prints that and exits. A changed input,
# any input, runs it as before. CI shares no cache with a laptop, so it runs everything -
# this is the local gate getting cheaper, not the gate getting weaker.
assets: ## Build the frontend assets with Vite
	@./scripts/gate-fingerprint.sh assets $(MAKE) --no-print-directory assets-now

assets-now:
	$(GATE) npm run build

image: ## Build the production image
	@./scripts/gate-fingerprint.sh image ./docker/buildx-build.sh prod $(IMAGE):prod

dev-image: ## Build the dev image with buildx (the gate builds it too)
	./docker/buildx-build.sh dev $(IMAGE):dev

smoke: ## Boot the production image and check that /up answers 200
	@docker image inspect $(IMAGE):prod >/dev/null 2>&1 || $(MAKE) --no-print-directory image
	@./scripts/gate-fingerprint.sh smoke ./docker/smoke-prod.sh $(IMAGE):prod

# Two gates, and the difference between them is what a person waits for.
#
#   make ci        exactly what CI runs: code style, static analysis, assets and
#                  the suites, then the production image and the smoke test. No
#                  coverage, no browser journey - the workflow does not run those
#                  either. `make ci` is the save-sized check.
#   make ci-full   ci, and then the two expensive ones: coverage and e2e. This is
#                  the definition of green a pull request needs; nothing was dropped.
#
# Neither ends by deleting the volumes: the next run installs nothing, static
# analysis sees changed files only. `make test-down` stops the containers and
# `make nuke-test` is the clean slate.
#
# The gate runs on the test stack from start to finish, so running it while the
# development stack is open in the browser changes nothing there. A failing step
# leaves the test stack up to look at (`make test-logs`).
#
# `dev-image` comes first: the gate is also the thing that proves the dev target of
# docker/Dockerfile still builds, and buildx is the builder whose cache works (the
# test stack only builds an image when none exists).
ci: ## The gate CI runs: style, analysis, assets and the suites in parallel, then image and smoke
	@$(MAKE) --no-print-directory guard
	@$(MAKE) --no-print-directory dev-image
	@$(MAKE) --no-print-directory doctor-uid
	@$(MAKE) --no-print-directory test-up
	@$(MAKE) --no-print-directory ci-fast
	@$(MAKE) --no-print-directory image
	@$(MAKE) --no-print-directory smoke
	@$(MAKE) --no-print-directory test-down

# What a pull request needs, without the doubling: `ci` ends in image and smoke, then
# coverage, then the journey - three expensive steps one after the other. They do not depend
# on each other (the suites own the worker schemas, coverage owns `vakproef_testing_cov`,
# the journey owns `vakproef_testing`, the image and its smoke test own their own network),
# so they run at the same time and the slowest one is the cost.
#
# The database clones come first, once: `test-db` builds the template and one schema per
# worker, and both the suite run and coverage clone from it.
ci-full: ## ci, plus coverage and the browser journey: what a pull request needs
	@$(MAKE) --no-print-directory guard
	@$(MAKE) --no-print-directory dev-image
	@$(MAKE) --no-print-directory doctor-uid
	@$(MAKE) --no-print-directory test-up
	@$(MAKE) --no-print-directory test-db
	@# Assets first and not beside the rest: the journey needs a compiled bundle, and this
	@# step is a fingerprint hit (a sentence) unless resources/ or the Vite config moved.
	@STACK=test $(MAKE) --no-print-directory assets
	@STACK=test SKIP_TEST_DB=1 E2E_NO_PREFLIGHT=1 ./scripts/gate-steps.sh lint stan test coverage e2e image smoke
	@$(MAKE) --no-print-directory test-down

# Assets first, on purpose: a test that renders a view reads public/build/manifest.json,
# and building Vite into that volume while the suites read it is a warning at best and
# a partial manifest at worst. The build is seconds; the three steps after it are the
# ones that actually wait for each other.
ci-fast: ## Assets, then style, static analysis and the suites at once, a log each
	@STACK=test $(MAKE) --no-print-directory assets
	@STACK=test ./scripts/gate-steps.sh lint stan test

# One target per CI job, so a workflow step cannot grow a second copy of a gate step.
# Each runs its share on the test stack, like `make ci` does: every path a runner takes
# is a path a laptop takes, and the dev stack of the runner is never asked to be a
# second, differently configured test fixture. The image is built in the workflow's
# image job first, so `test-up` finds `vakproef/app:dev` and starts in seconds.
ci-quality: ## CI job "quality": the foreign-uid guard, assets, Pint and Larastan at once
	@$(MAKE) --no-print-directory doctor-uid
	@$(MAKE) --no-print-directory test-up STACK=test
	@$(MAKE) --no-print-directory assets STACK=test
	@STACK=test ./scripts/gate-steps.sh lint stan

ci-tests: ## CI job "tests": the Pest suites, in parallel
	@$(MAKE) --no-print-directory test STACK=test

ci-browser: ## CI job "browser": the journey, the production image and the smoke test
	@$(MAKE) --no-print-directory e2e
	@$(MAKE) --no-print-directory image
	@$(MAKE) --no-print-directory smoke

guard: ## Fail when a workflow step reads a variable nothing set
	@./scripts/workflow-env-guard.sh

# The body gate the working agreement documents. `make pr-check BODY=body.md` refuses a
# body that would go out without a mission, a tier, a word about the tests and a Radar
# citation - seconds, no container, and the same four rules the reviewer applies by hand.
pr-check: ## Check a pull request body file: make pr-check BODY=<file>
	@BODY=$(BODY) ./scripts/pr-check.sh

reap: ## List what abandoned checkouts left behind (REAP=yes removes it)
	@./docker/reap.sh

doctor-uid: ## Prove the gate runs against a checkout another uid owns (skipped when its inputs are unchanged)
	@./scripts/gate-fingerprint.sh doctor-uid ./docker/doctor-uid.sh $(IMAGE):dev

filament: ## Publish the panel's CSS/JS into this checkout (a laptop only)
	$(DC) php artisan filament:upgrade

admin: ## Create an admin for the panel: make admin EMAIL=you@example.com
	@test -n "$(EMAIL)" || { echo "admin: set EMAIL, e.g. 'make admin EMAIL=beheer@example.com'"; exit 1; }
	$(DC) php artisan vakproef:admin "$(EMAIL)"

schemas: ## Create every schema the app connects to (idempotent, also on an existing volume)
	@$(COMPOSE) exec -T mariadb sh -c 'i=0; until mariadb -uroot -p"$$MARIADB_ROOT_PASSWORD" -e "select 1" >/dev/null 2>&1; do i=$$((i+1)); if [ $$i -gt 60 ]; then echo "schemas: MariaDB did not answer" >&2; exit 1; fi; sleep 1; done; mariadb -uroot -p"$$MARIADB_ROOT_PASSWORD" < /docker-entrypoint-initdb.d/10-schemas.sql'
	@# A replay that quietly did nothing is the bug this catches: every schema the file
	@# names has to answer afterwards, on a fresh volume and on one that predates this
	@# change. docker/mariadb-init.sql is the single list; tests/Arch/SchemaFilesTest.php
	@# keeps it in step with config/database.php.
	@#
	@# It adds and it verifies; it never drops. A volume can hold a schema from before
	@# the contexts shared one database, and emptying a developer's data to make the
	@# list look tidy is not this target's call.
	@expected="$$(awk 'tolower($$1)=="create" && tolower($$2)=="database" {for (i=3; i<=NF; i++) if ($$i ~ /^`/) {gsub(/[^a-z0-9_]/, "", $$i); print $$i; break}}' docker/mariadb-init.sql | sort -u)"; \
		test -n "$$expected" || { echo "schemas: docker/mariadb-init.sql names no database" >&2; exit 1; }; \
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
