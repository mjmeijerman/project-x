# Runbook

Operationele procedures voor Vakproef. De omgeving staat: twee instances op vps1,
gevoed door één image en één deploy-workflow. Wat de server moet leveren staat in
`docs/adr/0012-two-instances-one-image.md` en in de inrichtingslijst van de space die
vps1 provisioneert.

## Omgeving

Twee instances op één host (vps1), dezelfde image, eigen database, eigen naam
(ADR-0004, ADR-0012). Eén is de stage, één is het product:

| Instance | Rol | URL | map op de server | poort (loopback) | database |
|---|---|---|---|---|---|
| vakproef1 | productie | https://vakproef.nl | `/opt/vakproef1` | `127.0.0.1:8095` | `vakproef1` |
| vakproef2 | staging | https://staging.vakproef.nl | `/opt/vakproef2` | `127.0.0.1:8096` | `vakproef2` |

De apex is canonical: `https://www.vakproef.nl` antwoordt een 301 naar
`https://vakproef.nl` in de vhost van de host, dus vóór de instance iets ziet. Het
TLS-certificaat op de host dekt die drie namen (`vakproef.nl`, `www.vakproef.nl`,
`staging.vakproef.nl`); de instance zelf termineert geen TLS.

DNS staat live en is het werk van de operator, niet van een deploy:

| Naam | Record |
|---|---|
| `vakproef.nl` | `A 5.79.100.71` en `AAAA 2001:1af8:4700:a121:4::` |
| `staging.vakproef.nl` | `A 5.79.100.71` en `AAAA 2001:1af8:4700:a121:4::` |
| `www.vakproef.nl` | `CNAME vakproef.nl` (301 naar de apex) |
| `vakproef.nl` (TXT) | SPF met `ip4:5.79.100.71`, DMARC `p=none` |

Alleen IPv4 in SPF is geen vergetelheid: de Postfix van de box is
`inet_protocols = ipv4` en verstuurt dus nooit over IPv6. Zie *Mail* hieronder.

De deploy-gebruiker is `vakproef` (geen root, wel in de `docker`-groep) en de
SSH-sleutel, de host-key en de rest van de per-instance waarden staan in de GitHub
Environments `vakproef1` en `vakproef2`: `APP_URL`, `DEPLOY_HOST`, `DEPLOY_USER`,
`DEPLOY_PATH`, `DEPLOY_PORT`, `INSTANCE_PORT`, `DB_DATABASE`, `DB_USERNAME`,
`DB_HOST`, `REDIS_HOST`, `INSTANCE_NAME`, en de secrets `DEPLOY_SSH_KEY` en
`DEPLOY_KNOWN_HOSTS`. Er is geen `GHCR_TOKEN` in een environment: de workflow logt de
server in met het token van de run zelf (`packages: read`), dat na ongeveer een uur
verloopt - de login gebeurt daarom bij elke deploy opnieuw.

- nginx op de host termineert TLS en proxyt naar de loopback-poort van de instance. De
  instance publiceert niets anders; Redis in de stack publiceert niets (ADR-0010).
- MariaDB draait op de host, bereikbaar vanaf de container als
  `host.docker.internal:3306` (te overriden met `DB_HOST` in de instance-file; de
  compose-file mapt die naam op de host-gateway).
- Redis en Horizon zitten in de stack van de instance zelf.
- Elke instance-map bevat `docker-compose.prod.yml`, `nginx.conf` en
  `deploy-instance.sh` (die drie zet de deploy neer) plus `.env` en
  `.deployed-tag` (die twee zijn van de server en worden nooit overschreven).
- De loopback-poorten 8095 en 8096 zijn wat de host-kant heeft ingericht; `APP_PORT` in
  de instance-file en de vhost van de host-nginx moeten dezelfde waarde noemen.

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
- **Own `.env`.** `TENANT` is the instance's name and nothing else: any slug (lowercase
  letters, digits and single dashes) is an instance, so a third customer is an
  environment file, not a pull request. A missing or malformed name stops the boot with
  a sentence that names the value; there is no list of acceptable customers anywhere in
  the code. What the name does not say comes from the same file: `INSTANCE_BRAND`,
  `INSTANCE_LOCALE` and `INSTANCE_TRANSLATION_OVERRIDES` (a JSON object of shipped key
  to text). `THEME_*` sets the house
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

Two deployments are live on one host, the same image in both: production for the
customer, and staging - the same application, deployed first, so a merge has somewhere to
fail that is not a customer's screen:

| Instance | `TENANT` | Rol | Hostname |
|---|---|---|---|
| vakproef1 | `vakproef1` | productie | `vakproef.nl` (apex; `www` 301't hierheen) |
| vakproef2 | `vakproef2` | staging | `staging.vakproef.nl` |

The `TENANT` value is the instance's own name, and it is data: the third customer is
an environment file with a third name in it. Nothing in the code enumerates customers,
and `docs/security`'s harness and the local stack boot as `vakproef1` because a
fixture should use a name that exists. A name that is empty or not slug-shaped stops
the boot.

**De instance-env heet `.env`, staat in `/opt/<instance>/.env` en is van de server.**
Eigenaar is de deploy-gebruiker (`vakproef`), groep `docker`, mode 0640 — het bestand
bevat `APP_KEY` en het databasewachtwoord, dus het staat nooit in de repository en er
komt geen pull request aan te pas. De provisioning maakt het aan; de deploy leest het en
schrijft het nooit. `deploy-instance.sh` gebruikt `.env` tenzij `ENV_FILE` iets anders
zegt, en `deploy/docker-compose.prod.yml` leest dezelfde naam: één naam, twee lezers. Zo
niet altijd — het script vroeg om `instance.env` terwijl de hosts `.env` hadden, en de
eerste echte deploy stopte op `instance.env does not exist` (run 47655674356). Een host
met de oude naam wordt niet geraden: het script zegt dat je hem omnoemt.

De `.env` van een instance is het hele verschil. Instance 1, in full:

```sh
TENANT=vakproef1
APP_URL=https://vakproef.nl
APP_PORT=8095
MAIL_FROM_ADDRESS=noreply@vakproef.nl
```

Instance 2 is the same file with those four lines changed:

```sh
TENANT=vakproef2
APP_URL=https://staging.vakproef.nl
APP_PORT=8096
MAIL_FROM_ADDRESS=noreply@staging.vakproef.nl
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
mariadb -e "CREATE DATABASE IF NOT EXISTS \`vakproef2\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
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

Een merge naar `main` deployed vanzelf, als de gate groen is. De keten:

1. CI bouwt de productie-image één keer en pusht hem op `main` als
   `ghcr.io/mjmeijerman/vakproef/app:<commit-sha>` (job `image` in `ci.yml`). Het pakket heet
   sinds de rename van de repository `vakproef`; GHCR hernoemt een pakket niet mee, dus de
   images van vóór de rename staan nog in het pakket onder de oude naam. Een terugrol naar
   zo'n tag pullt daar vandaan: controleer bij de eerste deploy na de rename dat de `image`-job
   naar het nieuwe pakket pushte en dat `deploy-staging` die tag vindt.

   **Actie vóór die eerste deploy.** `IMAGE_REF` komt uit het instance-env op de server, niet
   uit deze repository. Staat daar nog het pakket onder de oude repositorynaam
   (`ghcr.io/mjmeijerman/<oude-naam>/app`), dan stopt
   `deploy-instance.sh` bij de pull (`cannot pull ...: has CI pushed this commit's image`) en is
   de stack niet aangeraakt - dat is een weigering, geen halve deploy. Zet in `/opt/vakproef1/.env`
   en `/opt/vakproef2/.env` `IMAGE_REF=ghcr.io/mjmeijerman/vakproef/app`, of laat de regel weg
   zodat de default van het script geldt.
2. `.github/workflows/deploy.yml` start op `workflow_run` van `ci` en controleert eerst
   dat die tag echt in GHCR staat. Ontbreekt hij, dan is de run rood en is er niets
   aangeraakt.
3. Eerst de stage: job `deploy-staging` kopieert naar de GitHub Environment `vakproef2`
   (`https://staging.vakproef.nl`) `deploy/docker-compose.prod.yml`, `deploy/nginx.conf`
   en `scripts/deploy-instance.sh` naar de instance-map en draait daar
   `./deploy-instance.sh <sha>`.
4. En pas als dat slaagde: job `deploy-prod` doet hetzelfde voor environment `vakproef1`
   (`https://vakproef.nl`). `needs: [image, deploy-staging]` is die volgorde, en er is
   géén handmatige goedkeuring: de operator wil dat promotie vanzelf gebeurt op een
   groene staging-deploy. Een rode staging-deploy slaat productie over - die blijft op de
   tag van zijn vorige geslaagde deploy staan - en de run wordt rood op staging.
5. Dat script doet, in deze volgorde: lock, env lezen, `APP_KEY` en `DB_PASSWORD`
   controleren, tag vergelijken, image pullen, migreren, `up -d`, wachten tot `/up` 200
   antwoordt met de eigen Host-header. Mislukt er iets na de pull, dan gaat de instance
   terug naar de tag van de vorige geslaagde deploy en is de run rood.

Twee dingen weigert het script, met de reden erbij, in plaats van ze 90 seconden later
als een container die niet opkomt te melden:

- **`APP_KEY` leeg.** De eerste boot van een image zonder key draait `key:generate` en
  schrijft een nieuwe: elke sessie, elke versleutelde kolom en elke gesigneerde link is
  dan weg. Zet hem er vóór de eerste deploy in.
- **`DB_PASSWORD` leeg.** Dat komt in de app aan als "access denied" en leest als een
  kapotte image.

**Een merge van de dependabot-bot deployt niet, en dat is de bedoeling.** De operator wil
bij elke productie-deploy aanwezig zijn, dus een merge die GitHub zelf doet (de
`GITHUB_TOKEN` van de automerge-workflow) start geen `ci`-run en dus geen deploy. Zo'n
commit staat gebouwd noch uitgerold op `main` tot iemand hem met de hand vraagt:

```sh
gh workflow run deploy.yml -f tag=<sha>   # de sha die de bot op main zette
```

Dat is geen bug om te "fixen" met een `workflow_dispatch` in de automerge-workflow of een
`push`-trigger erbij: dan rolt een bot-merge zonder toezicht door naar productie, en dat
is precies wat deze regel voorkomt. Blijft het te lang liggen, dan is het antwoord de
merge zelf niet door de bot laten doen.

**Een geannuleerde of rode CI-run deployt niet.** De workflow start op elke afgeronde
`ci`-run - `completed` telt ook een geannuleerde en een mislukte run mee - maar elke job
eist `conclusion == success` (of een handmatige dispatch), dus zo'n run levert geen deploy
op en ook geen rode deploy-run. Dat was één keer mis: een geannuleerde gate deployde een
commit waarvan de image nooit gepusht was, en de deploy werd rood op de GHCR-controle in
plaats van groen te blijven. De tag-controle blijft staan als tweede slot: een conclusie
zegt iets over een run, een tag over de bytes.

**Een gewijzigde `.env` vraagt om een herstart van de stack.** Laravel cachet
zijn configuratie bij de boot en compose kijkt niet in de env-file: `up -d` laat een
container die al draait staan. Na het bewerken van de file dus:

```sh
cd /opt/vakproef1
docker compose --project-name vakproef1 --env-file .env up -d --force-recreate
```

**Een gewijzigde `nginx.conf` bereikt de container pas na een reload, en `deploy-instance.sh`
doet die zelf** (met een `nginx -t` van de nieuwe file vóór de pull, en daarna `nginx -s reload`,
of een recreate van alleen `nginx` als de kopie de inode van de file verving). Compose vergelijkt
de service en nooit de inhoud van een bind mount, dus `up -d` alleen laat nginx op zijn oude
config staan. Een config die `nginx -t` niet haalt breekt de deploy af vóór er iets verandert.

Met de hand, op de server (of `gh workflow run deploy -f tag=<sha>`):

```sh
cd /opt/vakproef1
./deploy-instance.sh --status         # wat draait hier nu
./deploy-instance.sh <sha>            # deployen
./deploy-instance.sh --no-pull <sha>  # image staat er al
```

Twee deploys tegelijk kan niet: het script neemt een `flock` op de instance-map en
weigert de tweede. Dezelfde tag twee keer deployen is een no-op: staat de instance er al
op en antwoordt hij, dan start het script niets opnieuw.

## Rollback

De image terugzetten is één commando, en het is hetzelfde commando als deployen:

```sh
cd /opt/vakproef2
./deploy-instance.sh <vorige-sha>   # of: gh workflow run deploy.yml -f tag=<vorige-sha>
cat .deployed-tag                   # wat er nu staat
```

Een dispatch promotet net als een merge: dezelfde tag gaat eerst naar staging en pas naar
productie als die deploy slaagde. Is het de bedoeling productie alleen terug te zetten,
dan is het commando op de server het korte pad (`cd /opt/vakproef1 && ./deploy-instance.sh
<vorige-sha>`), want een tag die op de box niet wil starten hoort niet opnieuw in
productie geprobeerd te worden.

Wat een rollback **niet** terugdraait: migraties. Die zijn al gedraaid en het oude image
verwacht een ouder schema. Twee gevallen:

- **Alleen de code is fout** (een verkeerde view, een kapotte listener): rollback, klaar.
  Een additieve migratie hindert het oude image niet.
- **De migratie is de fout** (een kolom weg, een type veranderd): het oude image start
  niet meer tegen het nieuwe schema. Zet de instance in onderhoud
  (`php artisan down` in de container) en herstel de database uit de dump van vannacht
  (zie *Restore*) in plaats van te rommelen. Meld het als incident: een rollback van een
  destructieve migratie is een restore, geen deploy.

De vorige tag staat in de deploy-run van daarvoor, en in `/opt/<instance>/.deployed-tag`
voordat je iets verandert.

## Backup

Per instance één dump per nacht, op de host en buiten de container:

```sh
# /etc/cron.d/vakproef-backup, als de deploy-gebruiker
0 3 * * * /opt/vakproef1/backup.sh
```

`backup.sh` doet niets slim: `mariadb-dump --single-transaction --routines` van de
instance-database naar `/var/backups/vakproef/<instance>-$(date +%F).sql.gz`, en houdt de
laatste 14 staan. `--single-transaction` is wat een lopende instance heel laat blijven;
`--routines` is wat een restore van het paneel niet stukmaakt.

Meer dan een dump: de instance-map zelf (`.env` met `APP_KEY`, en
`.deployed-tag`) hoort in dezelfde backup. Zonder `APP_KEY` is een restore een nieuwe
installatie: versleutelde kolommen en lopende sessies zijn dan weg.

```sh
cd /opt/vakproef1 && tar czf /var/backups/vakproef/vakproef1-env-$(date +%F).tar.gz .env .deployed-tag
```

En de uploads. Een geüpload logo, favicon of mail-logo staat niet in de instance-map en
niet in de database: het staat in de Docker-volume `<instance>_storage` (in de container
`/var/www/html/storage`, met de rendities onder `storage/app/public`). Die volume bestaat
juist omdat een deploy de container weggooit: hij overleeft `--force-recreate`, een
rollback en `docker compose down`, maar hij staat niet in `/opt/<instance>` en dus niet in
de tar hierboven. Zonder deze regel is een restore een instance zonder eigen logo.

```sh
# in backup.sh, na de dump en de env-tar
docker run --rm \
  -v vakproef1_storage:/data:ro \
  -v /var/backups/vakproef:/backup \
  alpine:3 tar czf /backup/vakproef1-uploads-$(date +%F).tar.gz -C /data app/public app/private
```

`app/public` is wat de site serveert, `app/private` is waar het paneel een upload staged.
`framework/` en `logs/` blijven erbuiten: die komen uit de image of zijn leeg, en een
backup met logs erin is een backup die je niet meer terugzet.

## Restore

Database eerst, dan pas de stack: de applicatie migreert bij een deploy vanzelf verder.

1. Stoppen: `cd /opt/vakproef1 && docker compose --project-name vakproef1 --env-file .env stop app horizon scheduler nginx`
2. Terugzetten (naam uit `.env`, `DB_DATABASE`):
   `gunzip -c <dump>.sql.gz | mariadb vakproef1`
3. Uploads terug, uit dezelfde nacht als de dump - anders wijst de database naar een logo
   dat er niet meer is:

   ```sh
   docker run --rm -v vakproef1_storage:/data -v /var/backups/vakproef:/backup:ro \
     alpine:3 tar xzf /backup/vakproef1-uploads-<datum>.tar.gz -C /data
   ```

   De volume bestaat pas als de instance één keer is uitgerold. Bestaat hij niet, dan
   maakt `docker volume create vakproef1_storage` een lege aan, en vult Docker hem bij de
   eerste container met de mappen uit de image.
4. Starten: `./deploy-instance.sh --no-pull $(cat .deployed-tag)`
5. Controleren: `curl -sS -o /dev/null -w '%{http_code}\n' -H 'Host: vakproef.nl' http://127.0.0.1:8095/up`
   geeft `200`, en `/admin/login` heeft styling. (Poort 8095 voor instance 1, 8096
   voor instance 2; staging controleer je met `-H 'Host: staging.vakproef.nl'`.) Sta
   daarna op `/admin/appearance`: het logo van de instance staat er, niet het
   meegeleverde.

Een restore van een uur oude dump is data van een uur kwijt: mail uit die periode staat
niet in de outbox en wordt niet opnieuw verstuurd. Zeg dat tegen de klant in plaats van
het te repareren.

## Logs

- Applicatie en stack (vanuit de instance-map):
  `docker compose --project-name vakproef1 --env-file .env logs -f app nginx`.
- nginx op de host: `journalctl -u nginx -f`.
- Laravel zelf: `storage/logs/laravel.log` in de container (`LOG_STACK=single`). Sinds de
  storage-volume overleeft dat bestand een deploy, dus het is ook het log van de vorige
  container - dat is te lezen met `docker compose exec app tail -n 200 storage/logs/laravel.log`.
- Queues: `/admin/outbox` en het Horizon-dashboard van de instance. Een relay die
  stilstaat betekent afgeronde inschrijvingen zonder certificaat (zie *Certificaten*).

## Als één instance stuk is

De twee instances delen niets: eigen containers, eigen database, eigen Redis, eigen
poort. Dus:

1. De andere instance niet aanraken. Een deploy van instance 2 die faalt laat instance 1
   op zijn eigen tag staan; de run wordt rood op de instance die faalde.
2. `cd /opt/vakproef2 && ./deploy-instance.sh --status` zegt welke tag er staat.
3. Terug naar de vorige tag (zie *Rollback*). Duurt een halve minuut. Blijft het stuk,
   dan is het de database of de host, niet de image.
4. Alleen die ene instance in onderhoud: `docker compose ... stop` in die map. De
   host-nginx geeft dan 502 voor dat ene domein.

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

Horizon draait als service in de stack en start mee met de deploy. Na een deploy zijn de
containers opnieuw gemaakt, dus Horizon draait al op de nieuwe code;
`horizon:terminate` is alleen nodig als je code bijwerkt zonder de container te
vervangen.

Vastgelopen worker: `docker compose --project-name vakproef1 --env-file .env restart horizon`.
Dashboard: `/horizon` op het domein van de instance (achter de admin-login).

## Mail

Mail gaat over de host, niet door de image: de container heeft geen `sendmail` en
verstuurt nooit zelf iets. De app levert de boodschap af bij de Postfix van de machine op
`host.docker.internal:25` (de docker-brug, `172.17.0.1`), ongeauthenticeerd en zonder TLS
omdat het dezelfde machine is; Postfix tekent met OpenDKIM voor het domein van de
instance en geeft het door aan de wereld. Welk adres er in de `From` staat is daarom geen
detail maar de kern: DKIM tekent voor dat domein (`noreply@vakproef.nl` voor productie,
`noreply@staging.vakproef.nl` voor staging), en een
instance die als een ander domein mailt levert post die niet uitlijnt en dus in spam of
nergens landt. De relay is per instance te verzetten (`MAIL_HOST`, `MAIL_PORT`,
`MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_SCHEME` in `.env`), voor een klant die een
echte ESP wil.

**De PTR en de `myhostname` van Postfix blijven `mail.bakmark.nl`, en dat is geen bug.**
Het ziet eruit als een vergeten regel naast een `From` van `vakproef.nl`, dus staat het
hier:

- Eén IP heeft één PTR. De box verstuurt ook post voor `bakmark.nl`, en de PTR hoort bij
de machine, niet bij de klant die er toevallig op draait.
- Ontvangers controleren de HELO-naam tegen de PTR (`mail.bakmark.nl` →
  `5.79.100.71`), niet tegen het domein in de `From`. Een `myhostname` van
  `vakproef.nl` met een PTR van `mail.bakmark.nl` is juist een mismatch, en een PTR die
  je niet bezit kun je niet zetten.
- `vakproef.nl` lijnt daarom op iets anders uit: SPF met `ip4:5.79.100.71` in de TXT van
  het domein, en zijn eigen DKIM-selector `default` (`default._domainkey.vakproef.nl`),
  die OpenDKIM per domein tekent. Dat is wat de ontvanger naast de `From` legt.
- De Postfix van de box is `inet_protocols = ipv4`. Er is geen `ip6:` in de SPF-record,
en dat is geen vergeetpunt: post verlaat de machine nooit over IPv6, dus een `ip6:` zou
een bron goedkeuren die niet bestaat.

De deploy zegt bij elke geslaagde deploy één regel over de mail, en de entrypoint zegt
hetzelfde bij elke boot:

```
deploy: mail smtp at host.docker.internal:25 answers, mail can leave
```

Staat daar `NOTHING ANSWERS`, dan is de app gezond en komt er geen enkele uitnodiging,
wachtwoordreset of 2FA-code aan. In die volgorde kijken:

1. **De relay vanaf de host.** `ss -ltn | grep ':25 '` moet luisteren, en
   `postconf -n | grep -E 'inet_interfaces|mynetworks'` moet de brug toelaten
   (`172.17.0.0/16`). `systemctl status postfix`, `journalctl -u postfix -n 50`.
2. **Dezelfde vraag uit de container.** Zegt de host ja en de container nee, dan is het
   `MAIL_HOST` of de `extra_hosts`-regel, niet Postfix:
   `docker compose --project-name vakproef1 --env-file .env exec -T app php -r 'var_dump(@fsockopen(getenv("MAIL_HOST"), (int) getenv("MAIL_PORT")));'`.
3. **Postfix aannemen en tekenen.** `tail -f /var/log/mail.log`: een geweigerde afzender
   of `Relay access denied` staat daar met de reden. OpenDKIM: `systemctl status opendkim`
   en `grep -c DKIM-Signature /var/log/mail.log` (elke regel met een handtekening is er
   één).
4. **DNS, als de mail wél verzonden is.** SPF (`dig TXT vakproef.nl`),
   DKIM (`dig TXT default._domainkey.vakproef.nl`) en DMARC
   (`dig TXT _dmarc.vakproef.nl`) moeten staan zoals de box ze tekent. Voor staging zijn
   dat dezelfde vragen op `staging.vakproef.nl`.
5. **De queue, als de relay het wel doet.** Een uitnodiging gaat door de outbox en Horizon
   (zie *Horizon en queues*); `MAIL_MAILER=log` in de env-file schrijft post naar
   `storage/logs/laravel.log` in plaats van naar buiten, en dat is een configuratiefout,
   geen relay-fout.

Eén testbericht met de hand, langs precies de weg die de app neemt:

```sh
cd /opt/vakproef1
docker compose --project-name vakproef1 --env-file .env exec -T app \
  php artisan tinker --execute='Illuminate\Support\Facades\Mail::raw("test van vakproef.nl", fn ($m) => $m->to("beheer@example.com")->subject("test"));'
```

Het antwoord is leeg als het gelukt is; dezelfde regel in `/var/log/mail.log` bewijst het
en laat de `DKIM-Signature` met `d=` zien. Een lokaal bewijs zonder server: 
`scripts/deploy-dryrun.sh` met een Mailpit als relay, zie de reportage bij `feat/mail-transport`.

## Incidenten

- `/up` geeft geen 200: eerst `./deploy-instance.sh --status`, dan de logs van `app` en
  `nginx` in de stack, dan `journalctl -u nginx` op de host.
- Eén domein 502 en het andere niet: die ene instance, niet de host.
- Beide domeinen 502: nginx op de host, of de schijf vol (`df -h`).
- Wie waarschuwt: de eigenaar van de instance, via de rode deploy-run of de uptime-check
  op `/up`._
