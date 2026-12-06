# Vakproef

Trainings- en certificeringsplatform voor medische professionals: cursussen
worden gepubliceerd, deelnemers schrijven zich in en werken door de lessen,
examens leiden tot certificaten die verlopen en ingetrokken kunnen worden.

Laravel 13 in Docker, drie bounded contexts met eigen domeinlogica (Catalog,
Enrollment, Certification) en één gedeelde kernel in `src/Shared`. Elke context heeft
een eigen schema; ze praten met elkaar via domain events op een transactionele outbox,
nooit via een gedeelde tabel of een synchrone aanroep.

## Quickstart

```sh
make up                    # maakt .env aan en start de stack (app, nginx, MariaDB, Redis, Horizon, Vite)
make migrate               # database-migraties
make filament              # CSS/JS van het beheerpaneel in public/ zetten (eenmalig, of na een Filament-update)
curl localhost:8080/up     # -> 200
```

De applicatie draait op <http://localhost:8080>. `make ci` draait de
kwaliteitspoort die CI ook draait; `make ci-full` doet daar de coverage en de
browsertest bij. Die twee heb je nodig voordat je een pull request opent.

## Testen naast je ontwikkelstack

`make test` start een eigen stack (`docker/compose.test.yml`): eigen projectnaam,
eigen containers, eigen MariaDB en géén gepubliceerde poorten. `make ci` draait er
volledig in. Je ontwikkelstack blijft dus staan zoals hij stond, en de tests raken
nooit de database die je in de browser bekijkt. De suites draaien met acht parallelle
workers, elk met een eigen kopie van de gemigreerde template-database.

Na de run stopt de stack maar blijven de volumes staan: de volgende run installeert
niets en analyseert alleen wat veranderd is. `make test-down` stopt de containers,
`make nuke-test` is de schone lei, en `make test-reset` maakt de testdatabases
opnieuw. Een mislukte run laat de stack staan om in te kijken (`make test-logs`).

Elke checkout heeft zijn eigen projectnaam en dus zijn eigen volumes, ook een
worktree. Wil je twee stacks tegelijk op één machine (twee klantinstances, of de
stack naast die van een worktree), geef de tweede andere poorten:

```sh
make up APP_PORT=8081 MARIADB_PORT=3308 REDIS_PORT=6381 VITE_PORT=5174
```

`make fresh` dropt elke tabel in de ontwikkeldatabase en weigert daarom zonder
`FRESH=yes`.

`make reap` ruimt op wat afgerond werk achterliet: compose-projecten waarvan de
checkout weg is (met hun volumes), worktrees waarvan de branch gemerged is of niet
meer bestaat, en de build-cache en dangling images ouder dan zeven dagen. Zonder
`REAP=yes` laat het alleen zien wat het zou verwijderen. `make from-scratch` draait
het als laatste stap.

De dev-image heeft één tag (`vakproef/app:dev`) voor alle checkouts. Bouw je in
checkout B een image, dan start `make restart` in A de code van B; `make down &&
make up` in A bouwt de eigen checkout weer. Een tag per project zou het image dat
CI vooraf bouwt niet meer laten matchen, dus dat is een aparte PR.

## Make-targets

| Target | Wat het doet |
|---|---|
| `make env` | `.env` aanmaken uit `.env.example` als hij nog niet bestaat |
| `make up` | Stack bouwen en starten |
| `make down` | Stack stoppen |
| `make sh` | Shell in de app-container |
| `make logs` | Logs van alle services volgen |
| `make migrate` | Schema's aanmaken (idempotent) en de migraties draaien |
| `make schemas` | De schema's van de contexten en de testdatabase aanmaken |
| `make admin` | Beheerder aanmaken voor het paneel (`EMAIL=`) |
| `make fresh` | Alle tabellen droppen en opnieuw migreren (`FRESH=yes`) |
| `make from-scratch` | Bewijst de hele lege-start: volumes weg, stack omhoog, demo-beheerder, gestyled paneel, daarna `make ci` |
| `make reap` | Opruimen: dode compose-projecten met volumes, gemergede worktrees, oude build-cache (`REAP=yes`) |
| `make guard` | Faalt als een workflow-stap een variabele leest die niemand zette |
| `make install` | Composer- en Node-dependencies installeren |
| `make filament` | Paneel-assets (CSS/JS van Filament) in je checkout publiceren |
| `make doctor-uid` | De gate draaien tegen een checkout die een andere uid bezit |
| `make test` | Alle Pest-suites, in een eigen teststack |
| `make test-up` | Teststack starten en de dependencies installeren |
| `make test-down` | Teststack, database en volumes verwijderen |
| `make lint` | Pint (code style) controleren |
| `make stan` | Larastan level 8 |
| `make assets` | Frontend bouwen met Vite |
| `make image` | Productie-image bouwen |
| `make dev-image` | Dev-image bouwen (doet de kwaliteitspoort ook) |
| `make smoke` | Productie-image starten en `GET /up` controleren |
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

### Eén codebase, één instance per klant

Elke klant krijgt dezelfde code en dezelfde image, maar een eigen instance: eigen
database, eigen subdomain (`amstelacademie.vakproef.nl`, `rav.vakproef.nl`), eigen
beheerder en eigen backups. Er zit geen tenancy-laag in de applicatie: de scheiding
is de database zelf. Huisstijl (kleuren, logo, typografie) en vertalingen stel je per
instance in, zonder dat de code daarvan verandert.

### Beheerpaneel

Het paneel staat op `/admin` en heeft een eigen `admin`-guard: een cursist-sessie is
geen beheerderssessie. Er is geen registratie en geen wachtwoord-reset per mail — de
enige weg naar binnen is het console-commando dat het account aanmaakt:

```
make admin EMAIL=beheer@example.com   # drukt een wachtwoord af als je er geen meegeeft
```

Een lokale of testende stack heeft die stap niet nodig: de entrypoint maakt één
demo-beheerder aan, alleen als hij nog niet bestaat, zodat een zelfgekozen
wachtwoord elke herstart overleeft.

```
admin@markmeijerman.eu / admin
```

Die inloggegevens staan hier omdat ze nergens anders mogen werken: het
console-commando weigert buiten `local` en `testing`, en de entrypoint roept het
alleen daar aan.

Het paneel schrijft nooit zelf in de database: elke knop is een intent-event, precies
zoals de API dat doet (zie [ADR-0003](docs/adr/0003-event-first-write-path.md)). Per
instance stel je in `.env` de naam van de instance in (`TENANT`) en de huisstijl
(`THEME_*`). Elke slug is een instance: een derde klant is een ingevuld env-bestand en
geen pull request, want nergens in de code staat een lijst met klanten (zie
[ADR-0004](docs/adr/0004-one-instance-per-customer.md)). Een lege of niet-slugvormige
naam stopt de boot met een melding die zegt wat er mis is; `THEME_*` is wél een gesloten
set, en een ongeldige waarde noemt de toegestane waarden. In het
paneel onder _Vertalingen_ pas je de tekst van een bestaande sleutel aan. Sleutels zelf
komen uit `lang/nl` en `lang/en`; een override toevoegen kan niet (zie
[ADR-0005](docs/adr/0005-translation-overrides.md)).

## Certificaten

Een afgeronde inschrijving levert precies één certificaat op, met een nummer dat een
derde partij in de browser kan controleren:

```
GET /certificates/CERT-2026-000123     # publiek, geen login, printbaar
```

De pagina noemt de deelnemer, de cursus en de datum van afgifte. Een nummer dat nooit is
uitgegeven geeft een 404; een ingetrokken certificaat blijft bereikbaar en zegt dat het
is ingetrokken, met de reden erbij — een nummer dat bestaat en een nummer dat nooit
bestond mogen niet op elkaar lijken. De pagina is HTML, geen PDF: printen doet de
browser.

Certificaten worden nooit met de hand aangemaakt. Ze ontstaan uit het feit
`enrollment.enrollment_completed` dat Enrollment in zijn outbox schrijft en dat
Certification oppakt (zie `docs/events.md`); het paneel kan ze alleen intrekken
(`POST /certificates/{id}/revoke`, of de knop in _Certificaten_). Intrekken verwijdert
niets: de rij blijft, het nummer blijft bezet.

De naam van de deelnemer en de titel van de cursus staan als momentopname op het
certificaat: iemand later hernoemen verandert niet wat er op een al uitgegeven
certificaat staat.

## Testpiramide

Unit (puur domein, geen database) → Integration (repositories en migraties tegen
echte MariaDB) → Functional (HTTP) → Arch (laaggrenzen). Browser-flows met
Playwright volgen in een latere PR.

## Kwaliteitspoort

`make ci` draait Pint, Larastan level 8 zonder baseline, alle vier de Pest-suites,
`npm run build`, de productie-image en een rooktest die die image echt start en
`GET /up` én `GET /` op 200 controleert (en daarna of nginx de app naar een nieuw
container-IP volgt zonder herstart). Dat is de enige poort. GitHub Actions
(`.github/workflows/ci.yml`) roept per stap één `make`-target aan, zodat je op de
run-pagina ziet waar de tijd heen ging en welke stap faalde.

Om niet elke run `intl` opnieuw te compileren en 134 Composer-pakketten opnieuw te
downloaden, bouwt de workflow de twee images met `docker/build-push-action` en
`cache-from`/`cache-to` `type=gha,mode=max` (de standaard `docker`-driver kan geen
lagencache exporteren, dus er staat eerst een docker-container-builder). De
Composer- en npm-downloads komen uit `actions/cache`, via
`COMPOSE_OVERRIDE=docker/compose.ci.yml` in de container gemount; lokaal staat die
variabele niet en verandert er niets. Waarom de images in de workflow gebouwd worden
en niet met `make`: `docker compose build` negeert een cache-instelling stil op de
builder die het zelf kiest. Een pull request uit een fork mag niet naar die caches
schrijven; zo'n run begint koud en duurt langer.

## Waar schrijft de container?

De checkout wordt alleen gelezen. Alles wat de applicatie schrijft gaat naar
named volumes: `vendor`, `node_modules`, `storage`, `bootstrap/cache` en
`public/build`. Daardoor maakt het niet uit van wie de checkout is — uid 1000 op
deze machine, 1001 op een GitHub-runner — en draait `make ci` overal hetzelfde. Een gevolg: `storage/logs/laravel.log` staat
niet meer in je checkout; gebruik `make sh` en `tail -f storage/logs/laravel.log`,
of `make logs` voor de containeruitvoer.
