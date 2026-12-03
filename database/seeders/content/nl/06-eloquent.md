---
title: Eloquent
order: 6
slug: eloquent
minutes: 60
---

# Eloquent

## Wat je hier leert

- Een model maken en de conventies kennen (`$fillable`, `$casts`, tabelnaam, primary key).
- Relaties: `hasMany`, `belongsTo`, `belongsToMany`, `hasManyThrough`.
- N+1 herkennen, oplossen met `with()` en `withCount()`, en voorkomen met
  `Model::preventLazyLoading()`.
- Casts, accessors en mutators met de `Attribute`-class.
- Local scopes en het verschil met query-objecten.
- Waar Active Record botst met hexagonale architectuur, en hoe je dat oplost.

## Uitleg

Eloquent is Active Record: één class is zowel je tabel, je query-builder als je domeinobject. Doctrine
is Data Mapper: je entity weet niet dat er een database is, en de `EntityManager` doet het werk. Dat
verschil is niet cosmetisch. Het bepaalt waar je queries staan, hoe je relaties laadt, en waarom
Laravel-developers sneller code schrijven en vaker N+1-queries hebben.

Deze module gaat over dat verschil in de praktijk: modellen, relaties, eager loading, casts, scopes, en
de eerlijke vraag waar Active Record je architectuur in de weg zit — met de oplossingen die in
Laravel-projecten echt gebruikt worden.

Een model is klein. Laravel leidt de tabelnaam af (`Course` → `courses`) en verwacht `id`,
`created_at`, `updated_at`:

```php
<?php
// app/Models/Course.php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Course extends Model
{
    protected $fillable = ['slug', 'title', 'description', 'is_published', 'estimated_minutes'];

    protected $casts = [
        'is_published' => 'boolean',
        'estimated_minutes' => 'integer',
        'published_at' => 'immutable_datetime',
    ];

    public function modules(): HasMany
    {
        return $this->hasMany(CourseModule::class)->orderBy('position');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    public function getProgressLabelAttribute(): string
    {
        return $this->estimated_minutes >= 60
            ? round($this->estimated_minutes / 60, 1).' uur'
            : $this->estimated_minutes.' min';
    }
}
```

`$fillable` is de whitelist voor mass assignment — het equivalent van Doctrine's expliciete setters,
maar met één groot verschil: `Course::create($request->all())` met een lege whitelist gooit een
exception, en met een te ruime whitelist schrijf je velden die je niet wilt. `$guarded = []` is
verboden in nieuwbouw.

**Relaties.** De vier die je nodig hebt:

```php
// één-op-veel
public function modules(): HasMany { return $this->hasMany(CourseModule::class); }

// veel-op-één (de inverse)
public function course(): BelongsTo { return $this->belongsTo(Course::class); }

// veel-op-veel, met pivot-data
public function participants(): BelongsToMany
{
    return $this->belongsToMany(Participant::class, 'enrollments')
        ->withPivot(['status', 'progress_percent'])
        ->withTimestamps();
}

// via een tussenliggende tabel
public function enrollments(): HasManyThrough
{
    return $this->hasManyThrough(Enrollment::class, CourseModule::class);
}
```

Relaties zijn lazy by default: `$course->modules` doet een query op het moment dat je hem aanraakt. In
een loop over 50 cursussen is dat 51 queries — de klassieke N+1. Oplossen:

```php
// 2 queries in plaats van 51
$courses = Course::query()->with('modules')->published()->get();

// ook de telling, zonder de rijen te laden
$courses = Course::query()->withCount('enrollments')->get();
```

En voorkomen, in `app/Providers/AppServiceProvider.php`:

```php
use Illuminate\Database\Eloquent\Model;

public function boot(): void
{
    Model::preventLazyLoading(! $this->app->isProduction());
    Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());
}
```

Vanaf dat moment gooit een lazy load een `LazyLoadingViolationException` in plaats van stilletjes 200
queries te doen. Dit is de goedkoopste performance-maatregel in Laravel, en de eerste die in een
review thuishoort.

**Casts en accessors.** `$casts` converteert bij het lezen en schrijven: `'is_published' => 'boolean'`
geeft je een `bool`, `'published_at' => 'immutable_datetime'` een `CarbonImmutable`. Voor afgeleide
waarden gebruik je de `Attribute`-class:

```php
use Illuminate\Database\Eloquent\Casts\Attribute;

protected function title(): Attribute
{
    return Attribute::make(
        get: fn (string $value): string => ucfirst($value),
        set: fn (string $value): string => trim($value),
    );
}
```

De oude vorm (`getTitleAttribute()`, `setTitleAttribute()`) werkt nog en komt veel voor in bestaande
projecten.

**Scopes** zijn benoemde query-fragmenten: `->published()`, `->active()`. Ze zijn prima voor simpele
filters. Zodra een scope parameters krijgt die op bedrijfslogica lijken
(`->forParticipant($participant, onlyCompleted: true)`), is een query-object of een action-class
eerder op zijn plek. Dat is dezelfde grens die je in Symfony tussen repository en query-object trekt.

Drie query-gereedschappen die je vaker nodig hebt dan je denkt. `whereHas('enrollments', fn ($q) =>
$q->where('status', 'completed'))` filtert cursussen op een eigenschap van hun relatie — Doctrine's
`JOIN` in een `QueryBuilder`, maar zonder dat je de join schrijft. `->load('modules')` laadt een relatie
achteraf, wat handig is als je pas in de view weet wat je nodig hebt; het is ook de reden dat
`preventLazyLoading` je daar niet redt. En `->chunkById(500, fn ($rows) => ...)` of `->lazy()` verwerkt
een grote tabel in brokken, zodat een job over 200.000 inschrijvingen niet je geheugen opblaast.

Schrijven gaat via het model, en daar zit de tweede verrassing: `save()` schrijft meteen. Er is geen unit
of work die je aan het eind flusht, dus een halve operatie staat meteen in de database. Zet
`DB::transaction(fn () => ...)` om alles wat meer dan één write doet, en gebruik
`DB::transaction($callback, attempts: 3)` als je deadlocks wilt overleven. Observers en model-events
(`created`, `updated`) zijn de Laravel-variant van Doctrine's lifecycle-callbacks: prima voor
neveneffecten, nooit voor bedrijfsregels die ook moeten gelden als iemand `DB::table()` gebruikt.

**Waar Active Record wringt.** In een hexagonale architectuur wil je dat je domein geen
`Illuminate\Database\Eloquent\Model` kent. In Laravel is dat mogelijk maar niet gratis. De drie
oplossingen die je in het wild ziet:

1. **Fat models accepteren** (de Laravel-standaard): domeinlogica in het model, tests via de database.
   Snel, consistent, en de reden dat Laravel-projecten klein blijven.
2. **Acties en query-objecten** toevoegen: model blijft dom, `IssueCertificate` is een class met
   `__invoke()` die de transaction en de regels bevat. Dit is de tussenweg die je in de meeste
   volwassen Laravel-codebases vindt.
3. **Volledige scheiding**: eigen domeinobjecten plus mappers. Werkt, kost twee keer zoveel code, en
   niemand doet het in een team van drie.

Kies bewust, schrijf de keuze op in je `AGENTS.md` of ADR, en wees consistent. Wat níet werkt is
halverwege blijven hangen: een model dat deels domeinobject is en deels query-builder, met de
businessregels verspreid over controllers, scopes en observers.

Verder: gebruik `DB::transaction()` om meerdere writes atomair te maken, `chunkById()` of `lazy()`
voor grote tabellen in plaats van `->get()`, en `toBase()` of de `DB`-facade als je een rapportquery
met joins hebt die je niet in een model wilt proppen.

## Klaar als

- [ ] `php artisan tinker --execute="echo App\Models\Course::query()->published()->count();"` print `1` of meer.
- [ ] `php artisan tinker --execute="echo App\Models\Course::first()->modules->count();"` print `3`.
- [ ] `php artisan tinker --execute="echo App\Models\Participant::first()->courses()->count();"` print `1` of meer.
- [ ] `grep -n 'preventLazyLoading' app/Providers/AppServiceProvider.php` print een regel.
- [ ] `curl -s -o /dev/null -w '%{http_code}' localhost:8000/rapport` print `200` (dus geen lazy-loading-fout).
- [ ] De query-log van `/rapport` toont hoogstens 3 queries, niet 1 + 2 × het aantal cursussen.
- [ ] `php artisan test` blijft groen na het aanzetten van `preventLazyLoading`.
