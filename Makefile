# Credentia - one entry point for everything.
#
# No host PHP, no host Composer, no host Node: every target below runs inside
# the containers defined in docker/compose.yml.

SHELL := /bin/bash
COMPOSE := docker compose -f docker/compose.yml
DC := $(COMPOSE) exec -T app
IMAGE := credentia/app

.DEFAULT_GOAL := help
.PHONY: help up down build restart sh logs ps test lint stan arch assets install image ci migrate fresh queue

help: ## Show this overview
	@grep -E '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) | sort | awk 'BEGIN {FS = ":.*?## "}; {printf "\033[36m%-12s\033[0m %s\n", $$1, $$2}'

up: ## Start the local stack (builds the dev image when needed)
	$(COMPOSE) up -d --build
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

test: ## Run every Pest suite
	$(DC) php artisan test

lint: ## Check code style with Pint
	$(DC) ./vendor/bin/pint --test

stan: ## Static analysis with Larastan level 8
	$(DC) ./vendor/bin/phpstan analyse --memory-limit=1G --no-progress

assets: ## Build the frontend assets with Vite
	$(DC) npm run build

image: ## Build the production image
	docker build -f docker/Dockerfile --target prod -t $(IMAGE):prod .

ci: up install lint stan test assets image ## The quality gate: identical locally and in CI

migrate: ## Run the database migrations
	$(DC) php artisan migrate --force

fresh: ## Drop all tables and migrate again
	$(DC) php artisan migrate:fresh --force

queue: ## Run a queue worker in the foreground
	$(COMPOSE) exec horizon php artisan queue:work
