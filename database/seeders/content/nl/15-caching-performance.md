---
title: Caching en performance
order: 15
slug: caching-performance
minutes: 50
---

# Caching en performance

## Wat je hier leert

- `Cache::remember`, `put`, `forget`, TTL's, en waarom `rememberForever` bijna altijd fout is.
- Cache-tags: welke drivers ze ondersteunen en welke niet (database en file niet).
- N+1 opsporen met `DB::listen`, `preventLazyLoading` en de valkuil bij een losse `find()`.
- `withCount` in plaats van `count()` in een loop, en indexen bewijzen met `EXPLAIN QUERY PLAN`.
- Wat Octane verandert: geen state in properties, en `scoped()` in plaats van `singleton()`.

## Uitleg

Performance in Laravel is bijna nooit "de code is traag". Het is meestal één van drie dingen: te veel
queries per pagina, een missende index, of iets dat je elke keer opnieuw berekent. Caching lost het derde
op, eager loading het eerste, en een index het tweede. In die volgorde, want cachen wat traag is, is een
pleister op een gebroken been.

Deze module werkt ze alle drie af, met de middleware die je voor de eerste nodig hebt
(`preventLazyLoading`), de method die de tweede oplost (`withCount`), en het commando dat de derde
aantoont (`EXPLAIN QUERY PLAN`).

**Cachen, de drie methoden die je nodig hebt.**

```php
$courses = Cache::remember('courses:index', now()->addMinutes(10), fn () => Course::query()->published()->get());
Cache::forget('courses:index');
```

`remember` kijkt, en bij een miss slaat hij het resultaat op. `put` schrijft zonder te kijken —
gebruik dat alleen als je het antwoord al hebt. `rememberForever` bestaat en is bijna altijd verkeerd:
iets dat nooit verloopt, verloopt ook nooit als je schema verandert, en dan serveer je oude kolommen
zonder foutmelding.

Twee regels die je veel zoekwerk besparen. Ten eerste: een TTL is een bovengrens, geen garantie.
Verandert er data, dan `forget` je de sleutel in de observer of in de model-event, niet na tien minuten:

```php
protected static function booted(): void
{
    static::saved(fn (Course $course) => Cache::forget('courses:index'));
    static::deleted(fn (Course $course) => Cache::forget('courses:index'));
}
```

Ten tweede: cache je query, niet je view. Een view cachen die per gebruiker verschilt is de klassieke
bug ("ik zie de gegevens van iemand anders"), en dat gebeurt zodra iemand `@auth` in die view zet.

**Tags.** Een tag laat je een groep sleutels in één keer weggooien:

```php
Cache::tags(['courses'])->put('courses:index', $courses, 600);
Cache::tags(['courses'])->flush();
```

Maar: niet elke driver ondersteunt tags. `DatabaseStore` implementeert alleen `Store`, en `Cache::tags()`
geeft daar `BadMethodCallException: This cache store does not support tagging`. Dat is niet een
configuratieprobleem dat je oplost — de database-driver kan geen tag-index bijhouden. Taggable zijn
`redis`, `memcached`, `array`, `dynamodb` en `apc`. Op deze machine draait geen Redis, dus in deze module
test je tags tegen de `array`-store en in productie alleen als je Redis hebt.

**N+1 opsporen.** Het symptoom: 40 queries voor een lijst van 20. De oorzaak: een relatie in een loop.
De oplossing: `with()`. Het bewijs: queries tellen.

```php
$queries = 0;
DB::listen(function () use (&$queries): void {
    $queries++;
});

$courses = Course::query()->with('owner')->get();
foreach ($courses as $course) {
    $course->owner?->name;
}

expect($queries)->toBe(2);   // één voor de cursussen, één voor de owners
```

Zonder `with()` is het 1 + 20. Zet `DB::listen` in een test, niet in een debug-sessie: dan faalt de test
zodra iemand een `with()` weghaalt.

**`preventLazyLoading` en de valkuil.** In `AppServiceProvider::boot()`:

```php
Model::preventLazyLoading(! app()->isProduction());
```

Dan gooit een lazy load een `LazyLoadingViolationException` — in development en test, niet in productie
(daar wil je een trage pagina, geen 500). Twee dingen die ik pas zag toen ik het uitzocht:

- De vlag wordt gezet bij het **hydrateren van een collectie**. `Course::find(1)->owner` in een lege
  database ontsnapt eraan; `Course::query()->get()->first()->owner` gooit wel. Test het dus met een
  collectie, anders denk je dat de middleware niet werkt.
- Een vers aangemaakt model (`wasRecentlyCreated`) slaat de check ook over, want je hebt de relatie net
  zelf gezet. Haal het model opnieuw op in de test als je de overtreding wilt bewijzen.

**`withCount`.** In plaats van `$course->enrollments->count()` (dat laadt alle rijen) of
`$course->enrollments()->count()` (dat is één query per rij):

```php
$courses = Course::query()->withCount('enrollments')->get();
$courses->first()->enrollments_count;   // een kolom, geen relatie
```

Dat is één extra subquery in dezelfde SQL. Voor "aantal leden", "aantal reacties", "aantal openstaande
taken" is dit altijd de juiste vorm. `withCount(['enrollments as finished_count' => fn ($q) => $q->where('progress', 100)])`
geeft je een gefilterde telling in dezelfde query.

**Indexen bewijzen.** Een index toevoegen is één regel in een migratie; bewijzen dat hij gebruikt wordt
is `EXPLAIN QUERY PLAN` (SQLite) of `EXPLAIN` (MySQL). Voor een lijstquery op `published` gesorteerd op
`created_at`:

```bash
sqlite3 database/database.sqlite "EXPLAIN QUERY PLAN SELECT * FROM courses WHERE published = 1 ORDER BY created_at DESC;"
```

Zonder index:

```
|--SCAN courses
`--USE TEMP B-TREE FOR ORDER BY
```

Met `$table->index(['published', 'created_at'])`:

```
`--SEARCH courses USING INDEX courses_published_created_at_index (published=?)
```

`SCAN` betekent: alle rijen. `TEMP B-TREE` betekent: sorteren in het geheugen, en dat wordt traag bij
100.000 rijen. `SEARCH ... USING INDEX` is wat je wilt zien. Dit is het enige eerlijke bewijs dat een
index werkt — "ik heb een index toegevoegd" is geen meting.

**Octane, kort.** Octane houdt je applicatie in het geheugen tussen requests. Dat maakt het snel en het
breekt code die op "vers per request" vertrouwt:

- Geen state in een singleton-property. Een `private array $cache = []` in een singleton is na request
  drie gevuld met de data van request één.
- Gebruik `scoped()` in plaats van `singleton()` voor alles wat per request vers moet zijn.
- Statische properties op je eigen classes blijven ook hangen. Reset ze in een `RequestReceived`-listener
  als je ze echt nodig hebt.
- `config()` en `env()`: na `config:cache` werkt `env()` buiten de config-bestanden niet meer. Dat geldt
  zonder Octane ook, maar met Octane merk je het later en verwarder.

Octane is geen doel op zich: het verdubbelt je doorvoer en het verdubbelt je verrassingen. Zet het pas
aan als je queries en indexen op orde zijn, want Octane maakt een N+1 niet sneller.

## Klaar als

- [ ] `php artisan tinker --execute="echo Cache::remember('x', 60, fn () => 'berekend');"` print `berekend`.
- [ ] `./vendor/bin/pest tests/Feature/NPlusOneTest.php` is groen, inclusief de lazy-load-test.
- [ ] `php artisan tinker --execute="echo app('cache')->store('array')->tags(['a'])->put('k', 1, 60);"` geeft geen fout.
- [ ] `sqlite3 database/database.sqlite "EXPLAIN QUERY PLAN SELECT * FROM courses WHERE published = 1 ORDER BY created_at DESC;"` toont `USING INDEX`.
- [ ] `sqlite3 database/database.sqlite ".indexes courses"` noemt de index.
- [ ] `./vendor/bin/pest` blijft groen.
- [ ] `php artisan config:cache && php artisan config:clear` blijft foutloos.
