---
title: Gates en policies — autorisatie zonder pakket
order: 10
slug: policies
minutes: 40
---

# Gates en policies — autorisatie zonder pakket

## Wat je hier leert

- Gate versus policy, en de discoverie-regel die policies automatisch vindt.
- `authorize()`, `can()`, `Gate::allows()` en `@can` in Blade — en welk je waar gebruikt.
- Rollen zonder package: kolom, policy-method, `Gate::before()` voor de admin.
- Policies testen als unit (zonder database) en als feature (met `actingAs`).
- Wat je uit Symfony-voters meeneemt en wat je weggooit.

## Uitleg

Symfony heeft één autorisatiemodel: de voter. Laravel heeft er twee, en je moet weten wanneer je welke
pakt. Een **Gate** is een closure met een naam. Een **Policy** is een class met methods per actie op één
model. De regel is kort: hangt de vraag aan een model, dan een policy; is het een losse vraag, dan een
gate.

Rollen zijn in Laravel geen package. `spatie/laravel-permission` bestaat, maar je hebt het niet nodig
voor de meeste applicaties. Een kolom met een rol, een paar methods op je policy, en klaar.

**De gate als basisgeval.** Een gate is een naam plus een closure:

```php
Gate::define('view-reports', function (User $user): bool {
    return $user->role === 'admin';
});

// gebruiken
Gate::allows('view-reports');           // bool
$request->user()->can('view-reports');  // zelfde, via de User
@can('view-reports') … @endcan          // Blade
```

De `User` krijg je als eerste argument; heeft de gate extra argumenten, dan volgen die daarna. Laravel
lost de `User` zelf op uit de auth-guard. Ben je niet ingelogd, dan is het antwoord `false` en géén
exception — tenzij je `authorize()` gebruikt, want die gooit een `AuthorizationException` (403).

**De policy als het nette geval.** Een policy is een class in `app/Policies` met de naam
`{Model}Policy` en methods als `viewAny`, `view`, `create`, `update`, `delete`, `restore`,
`forceDelete`. Laravel vindt hem automatisch: `App\Models\Course` → `App\Policies\CoursePolicy`. Geen
registratie, geen `services.yaml`. Wijkt je naam af, dan registreer je hem in
`AppServiceProvider::boot()`:

```php
Gate::policy(Course::class, CoursePolicy::class);
```

De methods krijgen de user en het model:

```php
public function update(User $user, Course $course): bool
{
    return $user->canEdit($course);
}

public function viewAny(User $user): bool
{
    return true;   // viewAny krijgt géén model
}
```

`viewAny` en `create` krijgen alleen de user, want er is nog geen rij om over te beslissen. Dat is de
enige asymmetrie in de API en de meest gemaakte fout: `public function create(User $user, Course $course)`
levert een `ArgumentCountError` op zodra je `$this->authorize('create', Course::class)` doet.

**Aanroepen, vier plekken, vier vormen.**

```php
// 1. in een controller
$this->authorize('update', $course);
$this->authorize('create', Course::class);

// 2. in Blade
@can('update', $course) <a href="…">bewerken</a> @endcan

// 3. in code, zonder exception
if ($user->cannot('delete', $course)) { … }

// 4. als middleware op de route
Route::put('/cursussen/{course}', [CourseController::class, 'update'])
    ->middleware('can:update,course');
```

Die vierde variant is de goedkoopste: de check gebeurt voor de controller draait, en je controller
blijft schoon. Het nadeel is dat de foutmelding een generieke 403 is en dat de autorisatie verstopt zit
in `routes/web.php` in plaats van in de controller waar een lezer hem zoekt. Kies één stijl per project.

Sinds Laravel 11 zit `AuthorizesRequests` **niet** meer in de basis-`Controller`. Je controllert `Call to
undefined method …::authorize()` oplossen met één trait:

```php
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

class CourseController
{
    use AuthorizesRequests;
}
```

**Rollen zonder package.** Drie dingen, meer niet:

1. Een kolom: `$table->string('role')->default('author')`.
2. Een method op het model voor de vraag die je vaak stelt: `canEdit(Course $course)`.
3. `Gate::before()` voor de systeembeheerder, zodat je niet elke policy-method met een admin-check
   begint:

```php
Gate::before(function (User $user, string $ability): ?bool {
    return $user->role === 'admin' && $ability !== 'viewAny' ? true : null;
});
```

`null` betekent "geen mening, ga verder met de policy". `true` slaat de policy over. `false` zou de
admin juist blokkeren — dat is de valkuil: geef `null` terug, niet `false`.

Wil je meerdere rollen per gebruiker, dan is een `roles`-tabel met een many-to-many de volgende stap.
Doe dat pas als de kolom echt knelt; een enum-kolom met drie waarden is in de praktijk zeldzaam het
probleem.

**Policies testen.** Twee soorten, en je hebt beide nodig:

```php
// unit: geen database, geen HTTP, alleen de policy
$policy = new CoursePolicy;
expect($policy->publish($owner, new Course(['owner_id' => 1])))->toBeTrue();

// feature: de echte route, de echte middleware, de echte 403
$this->actingAs($author)->get('/cursussen/1/bewerken')->assertForbidden();
```

De unit-test bewijst de regel, de feature-test bewijst dat de route hem ook gebruikt. Alleen de
unit-test laat de klassieke fout door: een policy die klopt maar nergens wordt aangeroepen.

**Wat je van Symfony meeneemt.** Voters zijn hetzelfde idee als policies: een `supports()`-methode om te
zeggen waar je over gaat, en een `voteOnAttribute()`. Laravel heeft die `supports()`-stap vervangen door
naamgeving en discoverie. Wat je meeneemt is de gewoonte om attributen (`COURSE_EDIT`) als strings te
benoemen en nooit inline in een controller te bedenken. Wat je weggooit is de centrale
`access_decision_manager` met `affirmative`/`unanimous`-strategieën: Laravel heeft geen strategieën, en
dat is prima — je schrijft de samenstelling in de method.

**Policies testen zonder HTTP.** Een policy is een class met methoden, dus je test hem direct:

```php
$user = User::factory()->create(['role' => 'author']);
$course = Course::factory()->for($user, 'owner')->create();

expect($user->can('update', $course))->toBeTrue();
expect($user->can('delete', $course))->toBeFalse();
```

`Gate::before` die admins alles laat, geldt ook hier. Dat is precies waarom je naast de gewone
eigenaar-case ook één admin-case en één `viewAny`-uitzondering test: de eerste bewijst dat je policy
werkt, de tweede dat je niet per ongeluk alles openzet.

## Klaar als

- [ ] `php artisan route:list --path=cursussen` toont vier routes.
- [ ] `./vendor/bin/pest tests/Feature/CoursePolicyTest.php` is groen.
- [ ] `./vendor/bin/pest tests/Unit/CoursePolicyUnitTest.php` is groen.
- [ ] `php artisan tinker --execute="echo app(App\Policies\CoursePolicy::class)::class;"` print `App\Policies\CoursePolicy`.
- [ ] `php artisan test --filter=403` print minstens één groene test.
- [ ] `grep -n 'Gate::before' app/Providers/AppServiceProvider.php` print een regel.
