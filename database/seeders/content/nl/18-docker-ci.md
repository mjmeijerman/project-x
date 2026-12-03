---
title: Docker en CI
order: 18
slug: docker-ci
minutes: 60
---

# Docker en CI

## Wat je hier leert

- Een multi-stage Dockerfile: `composer` voor de vendor, `node` voor de assets, `php-fpm-alpine` voor runtime.
- `compose.yaml` met app, nginx, mariadb, redis en een Horizon-worker.
- Waarom `opcache.validate_timestamps=0` in productie hoort en niet in development.
- Een CI-pipeline (GitHub Actions en Bitbucket Pipelines) die Pint, PHPStan, Pest en de frontend-build draait.
- Wat er misgaat als je de gates pas in CI voor het eerst draait — met de fouten die dat op deze machine gaf.

## Uitleg

Deze module maakt twee dingen die je tot nu toe met de hand deed: een omgeving die overal hetzelfde is,
en een check die bij elke push draait. Ze horen bij elkaar — een pipeline zonder container test tegen een
toevallige machine, en een container zonder pipeline levert een image op die niemand heeft getest.

De volgorde in deze module is bewust: eerst de quality gates lokaal groen, dan de Dockerfile, dan de
pipeline die dezelfde drie commando's draait. Wie de Dockerfile eerst doet, debugt zijn build in een
image van 400 MB.

**Multi-stage, omdat je buildtools niet in je image horen.** Eén Dockerfile met drie stages:

```dockerfile
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY . .
RUN composer dump-autoload --optimize --no-dev

FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY vite.config.ts tsconfig.json ./
COPY resources ./resources
RUN npm run build

FROM php:8.5-fpm-alpine AS runtime
RUN apk add --no-cache icu-dev libzip-dev oniguruma-dev \
    && docker-php-ext-install intl pdo_mysql zip opcache
COPY --from=vendor /app /var/www/html
COPY --from=assets /app/public/build /var/www/html/public/build
```

Drie dingen die dit goed doen. `composer install` en `npm ci` staan in hun eigen stage, dus de
uiteindelijke image bevat geen Composer, geen npm en geen node_modules — dat scheelt honderden megabytes.
De `COPY composer.json composer.lock ./` vóór `COPY . .` is de cache-truc: verandert er alleen
applicatiecode, dan hergebruikt Docker de vendor-laag. En de runtime-image krijgt alleen de gebouwde
assets uit de assets-stage, niet de bron.

`--no-scripts` bij de eerste composer-run is bewust: `artisan` bestaat op dat moment nog niet in de
image, en package-scripts die artisan aanroepen zouden falen. `dump-autoload` daarna doet het echte werk.

**php-fpm, nginx apart.** `php:8.5-fpm` serveert geen HTTP; dat doet nginx met `fastcgi_pass app:9000`.
De nginx-config is vier regels die je moet hebben:

```nginx
location / { try_files $uri $uri/ /index.php?$query_string; }
location ~ \.php$ {
    fastcgi_pass app:9000;
    fastcgi_param SCRIPT_FILENAME $realpath_root$realpath_script_name;
    include fastcgi_params;
}
```

`try_files` met de `/index.php?$query_string`-fallback is Laravel's routing. Zonder die regel werkt `/`
en geeft `/cursussen/3` een 404 van nginx. `fastcgi_param SCRIPT_FILENAME` met `$realpath_root` is wat
symlink-deploys laten werken.

**opcache in productie.**

```ini
opcache.enable = 1
opcache.validate_timestamps = 0
```

`validate_timestamps = 0` betekent: nooit kijken of een bestand veranderd is. In productie wil je dat
(geen stat-calls per request), in development is het een val: je wijzigt een bestand en de oude versie
blijft draaien tot je php-fpm herstart. Dus niet in je development-compose.

**compose.yaml met vijf services.** app, web, mariadb, redis en worker. Twee dingen om te weten:

```yaml
mariadb:
  environment:
    MARIADB_PASSWORD: ${DB_PASSWORD:?DB_PASSWORD ontbreekt}
  healthcheck:
    test: ['CMD', 'healthcheck.sh', '--connect', '--innodb_initialized']
```

`${DB_PASSWORD:?...}` laat `docker compose config` **falen** als de variabele leeg is. Dat is beter dan
een default-wachtwoord in je repo: een ontbrekend wachtwoord is een fout die je meteen ziet, een
hardcoded wachtwoord is een fout die je nooit meer ziet. De healthcheck met `condition:
service_healthy` op de app zorgt dat je migraties niet tegen een mariadb draaien die nog start.

De worker is dezelfde image met een ander commando:

```yaml
worker:
  command: php artisan horizon
```

Eén image, twee rollen. Dat is het patroon: je bouwt één applicatie-image en je start hem met een andere
entrypoint per service.

**Entrypoint.**

```sh
#!/bin/sh
set -e
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan migrate --force
exec "$@"
```

`set -e` en `exec "$@"` zijn niet optioneel: zonder `set -e` gaat een mislukte migratie door, en zonder
`exec` wordt je proces geen PID 1 en vangt je container geen SIGTERM — dan duurt een deploy dertig
seconden tot Docker hem hard killt.

**De pipeline.** Drie gates, in deze volgorde:

```yaml
- run: ./vendor/bin/pint --test
- run: ./vendor/bin/phpstan analyse --no-progress --memory-limit=1G
- run: ./vendor/bin/pest --compact
```

Pint eerst, want stijl is de goedkoopste fout. PHPStan tweede, want een typefout kost meer uitleg dan een
spatie. Pest laatste, want tests zijn het langzaamst. Bij Bitbucket Pipelines is het dezelfde lijst in
`script:`; de volgorde bepaalt hoe snel je feedback krijgt, niet of de pipeline werkt.

**Wat er misging toen ik dit voor het eerst in CI draaide.** Drie echte fouten, alle drie ontstaan
doordat ik lokaal per module alleen het commando draaide dat bij die module hoorde:

1. `pint --test` faalde op 32 bestanden. `declare(strict_types=1)` en `blank_line_after_opening_tag`
   stonden niet in de bestanden die ik na de laatste Pint-run had geschreven. Pint repareert het in één
   keer, maar je wilt die run niet in CI ontdekken.
2. `phpstan analyse` gaf `Parameter #2 $direction of method orderBy() expects 'asc'|'desc'|SortDirection,
   string given`. De sort-helper gaf een `string` terug; de oplossing is de docblock
   `@return array{0: string, 1: 'asc'|'desc'}` — een literal union, geen `string`.
3. Pest faalde op `ExampleTest`, dat de welcome-view test die `resources/js/app.js` in `@vite` noemt. Ik
   had dat bestand hernoemd naar `app.ts`, dus `Unable to locate file in Vite manifest`. Niemand had die
   test gedraaid sinds de rename.

De les is niet "draai vaker tests". De les is: **de drie gates samen zijn één commando, en dat commando
is wat CI draait.** Draai je ze apart, dan vindt CI de combinatie.

## Klaar als

- [ ] `docker compose config` is foutloos met `DB_PASSWORD` en `DB_ROOT_PASSWORD` gezet.
- [ ] `docker compose config` **faalt** zonder die variabelen (dat is de check die je wilt).
- [ ] `python3 -c "import yaml; yaml.safe_load(open('.github/workflows/ci.yml'))"` geeft geen fout.
- [ ] `./vendor/bin/pint --test` print `passed`.
- [ ] `./vendor/bin/phpstan analyse --no-progress --memory-limit=1G` print `0 errors`.
- [ ] `./vendor/bin/pest --compact` is groen.
- [ ] `docker compose build app` bouwt (of je noteert eerlijk dat de daemon niet draaide).
