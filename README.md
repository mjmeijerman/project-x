# Credentia

Trainings- en certificeringsplatform voor medische professionals: cursussen
worden gepubliceerd, deelnemers schrijven zich in en werken door de lessen,
examens leiden tot certificaten die verlopen en ingetrokken kunnen worden.

Dit is **PR 1**: het skelet. Laravel 13 in Docker, de kwaliteitspoort, de
architectuurregels en de lege bounded contexts. Nog geen domeinlogica.

## Quickstart

```sh
make up                    # stack bouwen en starten (app, nginx, MariaDB, Redis, Horizon, Vite)
make migrate               # database-migraties
curl localhost:8080/up     # -> 200
```

De applicatie draait op <http://localhost:8080>. `make ci` draait de volledige
kwaliteitspoort.

## Make-targets

| Target | Wat het doet |
|---|---|
| `make up` | Stack bouwen en starten |
| `make down` | Stack stoppen |
| `make sh` | Shell in de app-container |
| `make logs` | Logs van alle services volgen |
| `make migrate` | Migraties draaien |
| `make fresh` | Alle tabellen droppen en opnieuw migreren |
| `make install` | Composer- en Node-dependencies installeren |
| `make test` | Alle Pest-suites |
| `make lint` | Pint (code style) controleren |
| `make stan` | Larastan level 8 |
| `make assets` | Frontend bouwen met Vite |
| `make image` | Productie-image bouwen |
| `make ci` | De kwaliteitspoort: alles hierboven, in volgorde |
| `make queue` | Queue-worker in de voorgrond |

Er is geen host-PHP, host-Composer of host-Node nodig: elk target roept
`docker compose` aan.

## Stack

| Onderdeel | Versie |
|---|---|
| PHP | 8.5.13 (`php:8.5-fpm`) |
| Laravel | 13.45 |
| MariaDB | 11 |
| Redis | 7 |
| Pest | 5 |
| Larastan | 3 (level 8, zonder baseline) |
| Node | 22 (alleen in de container) |
| Horizon | 5 (queue-beheer) |

Dev en productie gebruiken dezelfde PHP-versie en dezelfde extensies
(`pdo_mysql`, `mbstring`, `intl`, `zip`, `bcmath`, `pcntl`, `opcache`,
`redis`). Alleen de doelen van de Dockerfile verschillen.

## Mappenkaart

```
app/            Framework-plumbing (providers, middleware, Filament-panels)
src/Catalog/    Inhoud en publicatie            (Domain / Application / Infrastructure)
src/Enrollment/ Inschrijvingen en voortgang     (Domain / Application / Infrastructure)
src/Certification/ Examens en certificaten      (Domain / Application / Infrastructure)
src/Shared/     Id, Clock, outbox-poorten
tests/          Unit, Integration, Functional, Arch
docker/         Dockerfile, compose voor development, php/nginx-configuratie
deploy/         Productie-compose en deploy-materiaal
docs/           ADR's en runbook
```

## Architectuur

Hexagonaal per bounded context: het domein kent geen framework, toegang tot de
buitenwereld gaat via poorten die in `Infrastructure` worden geïmplementeerd, en
contexten praten met elkaar via domain events op een transactionele outbox.

De regels staan in [AGENTS.md](AGENTS.md); de beslissingen en het waarom in
[`docs/adr/`](docs/adr/).

## Testpiramide

Unit (puur domein, geen database) → Integration (repositories en migraties tegen
echte MariaDB) → Functional (HTTP) → Arch (laaggrenzen). Browser-flows met
Playwright volgen in een latere PR.

## Kwaliteitspoort

`make ci` draait Pint, Larastan level 8 zonder baseline, alle vier de Pest-suites,
`npm run build` en de productie-image. Dezelfde stappen staan in
`.github/workflows/ci.yml` en in `bitbucket-pipelines.yml`, zodat de poort
overdraagbaar is tussen GitHub en Bitbucket.
