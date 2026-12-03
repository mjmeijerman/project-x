---
title: Setup en gereedschap
order: 0
slug: setup
minutes: 45
---

# Setup en gereedschap

## Wat je hier leert

- Een Laravel-project aanmaken met `laravel new` en met `composer create-project`.
- De vereiste PHP-versie en extensies controleren met één commando.
- Sail (Docker) gebruiken of juist niet, en waarom dat een keuze per team is.
- De projectstructuur naast die van Symfony leggen, map voor map.
- Je eerste `php artisan`-commando's: `about`, `serve`, `migrate`, `tinker`.

## Uitleg

Je hebt tien jaar Symfony achter je: je weet wat een kernel is, je hebt meer `composer.json`-bestanden
aangepast dan je wilt toegeven, en je hebt ooit een Doctrine-mapping met de hand geschreven. Laravel
gaat je niet verrassen met nieuwe concepten. Het verrast je met nieuwe *standaarden*: één map waar
Symfony er drie heeft, Artisan in plaats van losse console-commando's, en een framework dat vindt dat
je al die keuzes al eens te vaak hebt gemaakt.

Deze module zet de omgeving neer. Aan het eind heb je een draaiend Laravel-project dat met MariaDB
praat, en weet je welke map waarvoor dient. Alles wat daarna komt, bouwt daarop.

Laravel 12/13 vraagt PHP 8.2 of hoger; de omgeving waarin je dit leert draait PHP 8.5. Belangrijker dan de versie
zijn de extensies: `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `json`, `bcmath`
en — als je Redis gebruikt — `redis` of de Predis-package. Controleer dat in één keer:

```bash
php -v
php -m | tr '\n' ' '
composer --version
```

Composer 2 is verplicht. De officiële installer maakt een project in één commando:

```bash
laravel new mentor
# of, als de installer er niet is:
composer create-project laravel/laravel mentor
```

`laravel new` vraagt welke starter kit je wilt (Blade-only, React, Vue, Livewire), of je Pest of
PHPUnit wilt, en of je de database wilt configureren. Voor deze cursus: **Blade**, **Pest**, en
**SQLite** mag tijdens het oefenen — MariaDB komt in het echte project.

Daarna doe je alles met Artisan, de console van Laravel. Het is geen wrapper om losse scripts maar
één applicatie die je eigen classes kan aanroepen:

```bash
cd mentor
php artisan about          # PHP-, database-, cache- en queue-status in één scherm
php artisan list           # alles wat er is
php artisan serve          # http://127.0.0.1:8000
php artisan tinker         # REPL met je app geladen
php artisan migrate        # migraties draaien
```

`php artisan about` is het commando dat je bij een onbekende omgeving als eerste draait. Het vertelt
je welke PHP-versie er echt draait, welke database-driver Laravel ziet, of de cache op `file` of
`redis` staat en welke config er gecached is. In een team waar de CI anders is dan je laptop is dat
het verschil tussen tien minuten en een middag debuggen.

**Sail of geen Sail.** Sail is een dunne wrapper om `docker compose` met een `docker-compose.yml` die
Laravel voor je genereert: PHP, MariaDB, Redis, Mailpit, en optioneel Selenium. Het grote voordeel is
dat je PHP-versie, extensies en databaseservices identiek zijn aan die van je collega's en van de
Bitbucket-pipeline. Het nadeel is dat je containerbestandssysteem trager is dan je eigen schijf en dat
Xdebug-configuratie meer werk is. Kies Sail als het team het gebruikt, kies een lokale PHP als je
alleen even wilt kijken. De commando's zijn uitwisselbaar: `sail artisan migrate` doet hetzelfde als
`php artisan migrate`, alleen in de container.

```bash
php artisan sail:install --with=mariadb,redis,mailpit
./vendor/bin/sail up -d
./vendor/bin/sail artisan migrate
```

Twee instellingen in `php.ini` kosten je anders een middag: `memory_limit` (Composer en `artisan` willen
minimaal 256M) en `upload_max_filesize`/`post_max_size` als je later bestanden uploadt. Draai je in
Docker, zet die dan in de `php.ini` van de container en niet op je host — anders geldt je instelling
alleen buiten Sail.

`laravel new` en `composer create-project` leveren hetzelfde skelet; het verschil zit in de vragen en in
wat er daarna klaarstaat. De installer zet ook je `.env`, een app-key en je testframework naar keuze.
Gebruikt je team geen installer (vaak in CI), dan is `composer create-project` de route: dezelfde stappen,
zonder interactie. Weet je dat verschil, dan is de CI-fout "APP_KEY leeg" geen raadsel meer —
`php artisan key:generate`.

`php artisan serve` start Laravel's eigen dev-server: de ingebouwde PHP-server met een router-script.
Handig lokaal, onbruikbaar in productie — één proces, geen optimalisatie van static files, geen TLS. Voor
het echte werk gebruik je nginx of Apache met `public/` als document root. Waarom `public/` en niet de
projectroot? Omdat `public/index.php` het enige bestand is dat uitgevoerd mag worden; alles daarbuiten —
`.env`, `storage/`, je broncode — hoort niet bereikbaar te zijn via HTTP.

**Database.** Zonder Sail zet je in `.env` de verbinding:

```dotenv
DB_CONNECTION=mariadb
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=mentor
DB_USERNAME=mentor
DB_PASSWORD=geheim
```

`php artisan migrate` maakt daarna de tabellen `users`, `cache`, `jobs` en `password_reset_tokens` aan.
Let op de Laravel-conventie: meervoud, snake_case, `id` als primary key, `created_at`/`updated_at` als
tijdstempels. Je hoeft die kolommen niet te definiëren — je krijgt ze standaard.

**PHPStorm.** Zet de interpreter op je lokale PHP of op de Sail-container, activeer de Laravel-plugin
(die geeft je autocomplete op `route()`, `config()`, Blade en Artisan), en zet Xdebug aan met
`XDEBUG_MODE=debug` in de container. De `.env` wordt niet gecommit; je commit `.env.example` met
dezelfde sleutels en zonder waarden.

**Projectstructuur.** Dit is de map die je het vaakst zult openen:

```text
app/               je eigen code: Models, Http/Controllers, Providers, Services
bootstrap/         app.php (de opstart), cache/ (gegenereerde bestanden, niet committen)
config/            één bestand per onderwerp: database.php, cache.php, queue.php
database/          migrations/, seeders/, factories/
public/            document root: index.php, assets, build/
resources/         views/ (Blade), css/, js/, lang/
routes/            web.php, console.php, (api.php als je die aanzet)
storage/           logs, framework-cache, uploads
tests/             Pest- of PHPUnit-tests, Feature/ en Unit/
vendor/            Composer-dependencies
```

Vergelijk dat met Symfony: `src/`, `templates/`, `config/`, `migrations/`, `public/` en `var/`.
Laravel heeft geen `src/` en geen `var/`: applicatiecode staat in `app/`, en `storage/` doet wat `var/`
deed. Er is ook geen `services.yaml`: bijna alles is conventie plus een paar providers.

Tot slot: `routes/web.php` bevat standaard één route die de welkomstpagina teruggeeft. Open
`http://127.0.0.1:8000` en je ziet dat je project leeft. Dat is het hele bewijs dat de setup klopt.

## Klaar als

- [ ] `php -v` print 8.2 of hoger (8.5 in de omgeving van deze cursus).
- [ ] `composer --version` print Composer 2.x.
- [ ] `php artisan about` toont `Database` zonder foutmelding en `Environment` = `local`.
- [ ] `php artisan migrate` eindigt met `DONE` en `php artisan migrate:status` toont alle migraties als `Ran`.
- [ ] `php artisan serve` start en `curl -s -o /dev/null -w '%{http_code}' localhost:8000` print `200`.
- [ ] `docs/omgeving.txt` bestaat en bevat de uitvoer van `php artisan about`.
- [ ] `git status` (in je eigen repo) toont `.env` niet als tracked bestand.
