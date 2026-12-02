# Runbook

Operationele procedures voor Credentia. Deze pagina wordt gevuld zodra de
productie-omgeving bestaat (PR 7); de koppen staan er nu al zodat niets vergeten
wordt.

## Omgeving

- Host: `vps1.markmeijerman.nl`
- Container publiceert op `127.0.0.1:8095`, nginx op de host proxyt met TLS
- MariaDB draait op de host, bereikbaar vanaf de container via `172.17.0.1`
- Redis in de stack, Horizon voor queue-beheer
- nginx serveert in productie nog geen statische assets (`public/build`): die
  container heeft de broncode niet in huis. In PR 7 komt daar een volume dat app
  en nginx delen.

## Instance configuration

One instance per customer (ADR-0004). Three things differ per deployment, and all
three are configuration, never code:

- **Own domain.** One vhost per instance, one `APP_URL`; the admin panel lives on
  `/<panel path>` (`/admin`) of that same domain. Nothing in the code knows the
  hostname.
- **Own `.env`.** `TENANT` picks the instance (`demo`, `huisarts`, `slingeland`; an
  unknown value stops the boot and names the valid ones), `THEME_*` sets the house
  style (colours as `#rrggbb`, logo png/svg/webp on the public disk under `brand/`,
  font stack one of `instrument-sans|system|serif`, radius 0-32, density
  `compact|normal|roomy`, mode `light|dark`), and `SHARED_DB_*` points at the schema
  that holds admin users and translation overrides. Every invalid value fails at
  boot with the allowed values in the message.
- **Own database.** The domain schemas plus the shared schema; no instance can read
  another's data because it is a different database, not because of a `where`
  clause.

After a first deploy on an empty database: `php artisan migrate --force`, then
`php artisan credentia:translations:sync` (one row per shipped key per locale) and
`php artisan db:seed --class=InstanceSeeder --force` (the overrides this instance
ships with). The admin account is created, not registered:
`php artisan credentia:admin beheer@example.com` (wrapped by `make admin EMAIL=...`),
which prints a generated password when none is given.

## Deploy

_TODO (PR 7): commando, volgorde, healthcheck, wat te doen bij een falende stap._

## Rollback

_TODO (PR 7): vorige image-tag, database-migraties die niet terug kunnen._

## Backup

_TODO (PR 7): dagelijkse dump, locatie, retentie._

## Restore

_TODO (PR 7): de geteste restore-procedure, met tijdmeting._

## Horizon en queues

_TODO (PR 7): dashboard, `horizon:terminate` na deploy, wat te doen bij een
vastgelopen worker._

## Incidenten

_TODO: waar je kijkt (logs, Horizon, healthcheck) en wie je waarschuwt._
