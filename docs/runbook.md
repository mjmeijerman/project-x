# Runbook

Operationele procedures voor Vakproef. Deze pagina wordt gevuld zodra de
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

## Opruimen

`make reap` is de enige opruimtaak, en hij is met opzet voorzichtig:

- een compose-project wordt alleen verwijderd als de werkmap die het zelf vastlegde
  niet meer bestaat. Een stack die alleen gestopt is, houdt zijn map en blijft staan;
  er wordt nooit op naam of op leeftijd verwijderd.
- een worktree gaat alleen weg als zijn branch in `main` gemerged is of niet meer
  bestaat, zijn werkboom schoon is en hij niet de checkout is waar je in staat.
- er wordt begrensd gepruned: build-cache ouder dan zeven dagen
  (`BUILD_CACHE_KEEP_DAYS`), alleen dangling images, nergens `-a` en nooit
  `docker system prune`.

Zonder `REAP=yes` is het een droge run die alleen laat zien wat het zou verwijderen;
`make from-scratch` eindigt ermee. Op een machine waar per wijziging een worktree en
twee stacks achterblijven is dat het verschil tussen een gate van een minuut en een
schijf die volloopt.

De gedeelde laagcache staat buiten elke checkout
(`${XDG_CACHE_HOME:-$HOME/.cache}/vakproef/buildx`, te overriden met
`BUILDX_CACHE_DIR`). De `docker`-driver van Docker Desktop kan geen laagcache
exporteren: `docker/buildx-build.sh` zegt dat in één regel en bouwt dan met de cache
van de daemon zelf. Met een docker-container builder (`docker buildx create --driver
docker-container`) gebruikt hij die map wel, en dan overleeft de cache ook een
`docker builder prune`.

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
  `compact|normal|roomy`, mode `light|dark|system`, logo height `THEME_LOGO_HEIGHT`
  16-96 pixels), and `SHARED_DB_*` lets an instance split the admin users and
  translation overrides onto their own schema (unset by default: they live in
  `DB_DATABASE`). Every invalid value fails at boot with the allowed values
  in the message.
  These are the *shipped* defaults: once an admin has saved an appearance in the
  panel, the saved tokens win (ADR-0006, ADR-0007). A `THEME_*` change is for a new
  instance or a reset, not for rebranding a live one.
- **Own database.** One database per instance (`DB_DATABASE`): the five context
  connections and the shared one all point at it until an instance splits one of
  them onto its own schema. No instance can read another's data because it is a
  different database, not because of a `where` clause.

### Instances

Three deployments exist, one per customer, all running the same image:

| Instance | `TENANT` | Hostname |
|---|---|---|
| demo | `demo` | `vakproef.markmeijerman.nl` |
| Huisartsen | `huisarts` | `vakproef-huisarts.markmeijerman.nl` |
| Slingeland | `slingeland` | `vakproef-slingeland.markmeijerman.nl` |

The `.env` of an instance is the whole difference. Slingeland, in full:

```sh
TENANT=slingeland
APP_URL=https://vakproef-slingeland.markmeijerman.nl
MAIL_FROM_ADDRESS=noreply@vakproef.markmeijerman.nl
```

Huisartsen is the same file with two lines changed:

```sh
TENANT=huisarts
APP_URL=https://vakproef-huisarts.markmeijerman.nl
```

A new customer is a new instance: its own database, its own `.env`, its own admin
account, its own backups, its own subdomain. Never a row in a shared table and never
a `where tenant = ?` — the separation is the database, not a filter (ADR-0004).

One database per instance, not one schema per bounded context. The contexts have a
connection each and `config/database.php` reads `CATALOG_DB_DATABASE`,
`ENROLLMENT_DB_DATABASE`, `CERTIFICATION_DB_DATABASE`, `TRAINEE_DB_DATABASE` and
`SHARED_DB_DATABASE`, so a split is an environment change later — until then every
one of them is unset and everything lands in `DB_DATABASE`.

On an empty database server that database does not exist yet, and `migrate` cannot
create the database it is told to connect to — the server only creates
`MARIADB_DATABASE`. Run this once on the database server before the first migration:

```sh
mariadb -e "CREATE DATABASE IF NOT EXISTS \`vakproef_slingeland\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
```

(The development stack does this from `docker/mariadb-init.sql`, which creates the
development database and the suites' one; that file is development-only and is not
shipped in the production image. `make schemas` verifies the same list on a local
volume.)

After a first deploy on an empty database: `php artisan migrate --force`, then
`php artisan vakproef:translations:sync` (one row per shipped key per locale) and
`php artisan db:seed --class=InstanceSeeder --force` (the overrides this instance
ships with). The admin account is created, not registered:
`php artisan vakproef:admin beheer@example.com` (wrapped by `make admin EMAIL=...`),
which prints a generated password when none is given.

## Deploy

_TODO (PR 7): commando, volgorde, healthcheck, wat te doen bij een falende stap._

## Rollback

_TODO (PR 7): vorige image-tag, database-migraties die niet terug kunnen._

## Backup

_TODO (PR 7): dagelijkse dump, locatie, retentie._

## Restore

_TODO (PR 7): de geteste restore-procedure, met tijdmeting._

## Certificaten

Een certificaat ontstaat vanzelf: Enrollment schrijft `enrollment.enrollment_completed`
in zijn outbox, de relay publiceert dat bericht, Certification maakt het certificaat en
schrijft `certification.certificate_issued` in zijn eigen outbox. Beide relays moeten dus
daadwerkelijk lopen (zie `docs/events.md`, _Running the relays_), anders staat er een
afgeronde inschrijving zonder certificaat te wachten. De relays zijn idempotent: tweemaal
draaien levert nooit een tweede certificaat op.

Controleren of een certificaat echt is: `GET /certificates/{nummer}` op het domein van de
instance. Geen login, geen javascript. Een 404 betekent dat het nummer niet bestaat
(nooit uitgegeven, of een typefout); een 200 met een blok _Ingetrokken_ betekent dat het
nummer klopt en dat het certificaat is ingetrokken, met de reden erbij.

**Een certificaat voor de verkeerde persoon.** Intrekken, niet verwijderen:

```sh
curl -X POST https://<instance>/certificates/<certificate-id>/revoke \
  -H "Authorization: Bearer <token>" \
  -H "Content-Type: application/json" \
  -d '{"reason":"Verkeerde deelnemer: twee inschrijvingen door elkaar gehaald"}'
```

Of, met de hand, in het paneel onder _Certificaten_: de actie _Intrekken_, met dezelfde
reden. Daarna:

1. De reden staat op het certificaat en is op de publieke pagina te lezen; schrijf er
   geen persoonsgegevens in die er niet al staan.
2. Het nummer blijft bezet en de rij blijft bestaan. Wie het nummer intikt, ziet waarom
   het certificaat niet meer geldt in plaats van een 404.
3. Opnieuw uitgeven kan in deze versie niet: dezelfde deelnemer plus dezelfde cursus
   wordt geweigerd (`certificate_already_issued`), ook na intrekken. De juiste gang van
   zaken is de inschrijving corrigeren en de deelnemer de cursus opnieuw laten afronden
   zodra heruitgifte bestaat; meld het als incident in plaats van de database met de hand
   te repareren.

**Een certificaat zonder naam.** De naam komt uit het inschrijfverzoek (`learner_name`)
en reist mee in het feit. Een inschrijving van vóór de migratie heeft een lege naam; het
certificaat wordt dan geweigerd met `invalid_certificate_holder` en de relay blijft het
bericht opnieuw aanbieden (het staat in Horizon met de fout erbij). Los dat op door de
inschrijving van een naam te voorzien, niet door het certificaat met de hand aan te
maken.

## Horizon en queues

_TODO (PR 7): dashboard, `horizon:terminate` na deploy, wat te doen bij een
vastgelopen worker._

## Incidenten

_TODO: waar je kijkt (logs, Horizon, healthcheck) en wie je waarschuwt._
