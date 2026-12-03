---
title: API's met resources en Sanctum
order: 13
slug: api-resources
minutes: 50
---

# API's met resources en Sanctum

## Wat je hier leert

- `routes/api.php` versus `routes/web.php`, en de `api`-middleware-groep.
- Sanctum installeren met `php artisan install:api`, tokens uitdelen, `Sanctum::actingAs` in tests.
- `JsonResource`: `data`-wrapper, `meta`, `links`, en wanneer je de wrapper uitzet.
- Filteren, sorteren en pagineren zonder SQL-injectie en zonder `request()->all()` in je query.
- Idempotentie met een `Idempotency-Key`-header en één foutvorm voor alle fouten.

## Uitleg

Een JSON-API in Laravel is geen apart framework: het is dezelfde router, dezelfde Eloquent, andere
middleware. Wat je zelf moet beslissen is de vorm van je JSON, en daar is een `JsonResource` de plek
voor. Zonder resource lekt je model naar buiten — kolommen die je later hernoemt worden een breaking
change voor je clients.

Deze module bouwt een versie-gemounte API met Sanctum-tokens, filtering, sortering, paginering,
idempotentie en één consistente foutvorm. Symfony's equivalent is een controller met een serializer plus
API Platform; Laravel heeft geen serializer-laag en dat is precies het punt: je schrijft de vorm zelf,
in één class per model, en die is testbaar.

**Twee routers, drie verschillen.** `routes/web.php` zit in de groep `web`: sessie, cookies, CSRF.
`routes/api.php` zit in `api`: geen sessie, geen CSRF, `throttle:api` en prefix `/api`. Bestaat
`routes/api.php` niet, dan maak je hem met:

```bash
php artisan install:api
```

Dat commando zet de route-file neer, installeert Sanctum, publiceert de `personal_access_tokens`-migratie
en draait hem. Het herinnert je er ook aan dat je de `HasApiTokens`-trait op je `User` moet zetten —
vergeet je dat, dan bestaat `$user->createToken()` niet en krijg je een `BadMethodCallException`.

**Tokens.** Sanctum geeft per client een token dat aan een user hangt:

```php
$token = $user->createToken('mobiel')->plainTextToken;   // één keer te zien, niet op te slaan
$user->tokens()->delete();                                // intrekken
```

De client stuurt `Authorization: Bearer <token>`. In je route zet je `auth:sanctum`:

```php
Route::prefix('v1')->name('api.v1.')->middleware('auth:sanctum')->group(function (): void {
    Route::get('/courses', [CourseController::class, 'index'])->name('courses.index');
    Route::get('/courses/{course}', [CourseController::class, 'show'])->name('courses.show');
});
```

Het prefix `v1` is geen formaliteit: het is je enige middel om een breaking change te doen zonder oude
clients te breken. Zet de versie in het pad, niet in een header — een header die niemand meestuurt, is
geen versie.

**Resources.** Een `JsonResource` is één method:

```php
final class CourseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => 'courses',
            'attributes' => ['title' => $this->title, 'published' => $this->published],
            'relationships' => ['owner' => ['id' => $this->owner_id]],
        ];
    }
}
```

Dit is de json:api-vorm (`type` + `attributes` + `relationships`) zonder json:api-pakket. De winst is
dat je kolomnamen vrij kunt wijzigen zolang je resource het contract houdt: `published` heet in de
database misschien `is_published`, je client merkt niets.

`CourseResource::collection($paginator)` levert `data` plus `links` en `meta` automatisch, want Laravel
weet dat een paginator gepagineerd is:

```json
{
  "data": [ … ],
  "links": { "first": "…?page=1", "last": "…?page=3", "prev": null, "next": "…?page=2" },
  "meta": { "current_page": 1, "per_page": 20, "total": 57 }
}
```

`.withQueryString()` op de paginator houdt je filters in de paginalinks. Zonder die regel verliest een
client zijn filter zodra hij doorklikt — een klassieke bug die niemand test.

Wil je geen `data`-wrapper (bijvoorbeeld voor een lijst zonder meta), dan is
`JsonResource::withoutWrapping()` in `AppServiceProvider::boot()` de schakelaar. Doe dat niet halverwege
een project: het is een breaking change voor elke client.

**Filteren en sorteren.** Nooit `request()->all()` doorgeven aan `where()`. Gebruik een FormRequest met
een strikte whitelist:

```php
public function rules(): array
{
    return [
        'filter' => ['sometimes', 'array'],
        'filter.published' => ['sometimes', Rule::in(['0', '1', 'true', 'false'])],
        'filter.owner' => ['sometimes', 'integer', 'exists:users,id'],
        'sort' => ['sometimes', Rule::in(['title', '-title', 'created_at', '-created_at'])],
        'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
    ];
}
```

Dan de query, met `when()` voor elke optionele filter:

```php
Course::query()
    ->when($request->input('filter.owner'), fn ($query, $owner) => $query->where('owner_id', $owner))
    ->orderBy(...$this->sort($request->input('sort', '-created_at')))
    ->paginate($request->integer('per_page', 20))
    ->withQueryString();
```

`per_page` met een maximum van 50 is geen luxe: zonder maximum vraagt iemand `per_page=100000` en is je
API een database-DoS. Laravel 13 heeft bovendien een `SortDirection`-enum: `orderBy('title', SortDirection::Descending)`
werkt, net als `'desc'`, maar een zelfgemaakte string als `'DESC'` of een omgedraaid argument krijg je
niet meer stilzwijgend door. Let op de argumentvolgorde van `orderBy($column, $direction)`: een helper die
`[direction, column]` teruggeeft en met `...` wordt gespread, geeft precies de fout
`Order direction must be a SortDirection, "asc" or "desc"` als je hem omdraait.

**Idempotentie.** Een POST die een certificaat aanmaakt, mag niet twee certificaten opleveren als de
client zijn request opnieuw stuurt na een timeout. De afspraak: de client stuurt een `Idempotency-Key`,
de server bewaart het antwoord bij die sleutel en geeft hetzelfde antwoord terug.

```php
final class RequireIdempotencyKey
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasHeader('Idempotency-Key')) {
            return response()->json([
                'message' => 'De header Idempotency-Key is verplicht voor dit endpoint.',
            ], 400);
        }

        return $next($request);
    }
}
```

Dat is de halve implementatie: de header eisen. De andere helft is de cache:

```php
$key = 'idem:'.$request->header('Idempotency-Key');
if ($cached = Cache::get($key)) {
    return response()->json($cached, 200);
}
$result = …;   // de echte actie
Cache::put($key, $result, now()->addDay());
```

In productie wil je dat in een tabel met een unieke index, niet in de cache — een cache kan eviction
doen en dan is je garantie weg. Begin met de middleware die de header eist; dat dwingt de clients om na
te denken, en dat is de helft van de winst.

**Eén foutvorm.** Laravel geeft bij `abort(404)` in een API-route JSON als de client
`Accept: application/json` stuurt, en anders HTML. Dat is niet genoeg: je wilt één vorm. In
`bootstrap/app.php`:

```php
->withExceptions(function (Exceptions $exceptions): void {
    $exceptions->shouldRenderJsonWhen(
        fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
    );
})
```

Dan is elke fout `{"message": "…"}` met de juiste status, en hoef je per endpoint niets te doen.
Validatiefouten geven `422` met `errors` per veld; die vorm is Laravel's standaard en je moet hem niet
veranderen — elke client-library kent hem.

## Klaar als

- [ ] `php artisan route:list --path=api` toont drie routes onder `api/v1`.
- [ ] `./vendor/bin/pest tests/Feature/ApiCourseTest.php` is groen.
- [ ] `php artisan test` blijft groen.
- [ ] `curl -s -o /dev/null -w '%{http_code}' localhost:8000/api/v1/courses` print `401`.
- [ ] `grep -n 'withQueryString' app/Http/Controllers/Api/V1/CourseController.php` print een regel.
- [ ] `php artisan route:list --path=api -v` toont `auth:sanctum` bij elke route.
