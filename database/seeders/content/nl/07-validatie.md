---
title: Validatie
order: 7
slug: validatie
minutes: 35
---

# Validatie

## Wat je hier leert

- `$request->validate()` en `$request->validated()` gebruiken zonder mass assignment te openen.
- Een form request genereren met `authorize()`, `rules()`, `messages()` en `attributes()`.
- Eigen regels: `Rule::unique()->ignore()`, `Rule::in()`, en een custom `Rule`-class.
- Foutafhandeling: `$errors`, `@error`, `old()`, error bags, en de 422-respons voor API-clients.
- Waarom Laravel's validatie naast je domein staat, niet erin.

## Uitleg

In Symfony valideer je een DTO met constraints als attributen, of je bouwt een `FormType` met
constraints per veld. In Laravel valideer je het *request*: met een array regels, een `FormRequest`-
class, of een losse `Validator`. Er is geen DTO nodig, en dat is precies waar je op moet letten — want
zonder DTO valideer je wat de gebruiker stuurt, niet wat je domein nodig heeft.

Deze module gaat over de drie niveaus (inline, form request, handmatige validator), over custom rules,
over hoe fouten bij de Blade-template komen, en over `old()` — de functie die het verschil maakt tussen
een formulier dat je opnieuw invult en een formulier dat je gebruikers laat haten.

De kortste vorm staat in de controller:

```php
$validated = $request->validate([
    'title' => ['required', 'string', 'max:120'],
    'slug' => ['required', 'string', 'alpha_dash', 'max:120', 'unique:courses,slug'],
    'estimated_minutes' => ['nullable', 'integer', 'min:5', 'max:2400'],
]);

$course = Course::create($validated);
```

Twee dingen zijn belangrijk. `validate()` geeft alleen de velden terug die je hebt gevalideerd — dus
`Course::create($validated)` is veilig, ook met `$fillable` ruim. En bij een fout gooit Laravel een
`ValidationException` die de exception-handler omzet: een redirect terug met de fouten in de sessie
voor een HTML-request, of een `422` met JSON voor een request met `Accept: application/json`.

De regels die je het vaakst nodig hebt: `required`, `nullable`, `sometimes`, `string`, `integer`,
`numeric`, `boolean`, `email`, `url`, `alpha_dash`, `min`, `max`, `between`, `in`, `not_in`, `date`,
`after`, `before`, `confirmed`, `exists:tabel,kolom`, `unique:tabel,kolom`, `array`, `image`,
`mimes`, `dimensions`. Nesten gaat met puntnotatie: `'modules.*.title' => ['required', 'string']`.

**Form requests** zijn de plek waar validatie hoort als er meer dan drie regels zijn, of als je
`authorize()` wilt scheiden van validatie:

```bash
php artisan make:request StoreCourseRequest
```

```php
<?php
// app/Http/Requests/StoreCourseRequest.php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCourseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', \App\Models\Course::class) ?? false;
    }

    public function rules(): array
    {
        $courseId = $this->route('course')?->id;

        return [
            'title' => ['required', 'string', 'max:120'],
            'slug' => [
                'required', 'string', 'alpha_dash', 'max:120',
                Rule::unique('courses', 'slug')->ignore($courseId),
            ],
            'description' => ['nullable', 'string', 'max:5000'],
            'is_published' => ['sometimes', 'boolean'],
            'estimated_minutes' => ['required', 'integer', 'between:5,2400'],
            'modules' => ['sometimes', 'array', 'max:50'],
            'modules.*.title' => ['required', 'string', 'max:120'],
            'modules.*.position' => ['required', 'integer', 'min:1', 'distinct'],
        ];
    }

    public function attributes(): array
    {
        return [
            'title' => 'titel',
            'estimated_minutes' => 'duur in minuten',
            'modules.*.title' => 'titel van een module',
        ];
    }

    public function messages(): array
    {
        return [
            'slug.alpha_dash' => 'De slug mag alleen letters, cijfers, - en _ bevatten.',
        ];
    }
}
```

In de controller typehint je hem en gebruik je `validated()`:

```php
public function store(StoreCourseRequest $request): RedirectResponse
{
    $course = Course::create($request->validated());

    return redirect()->route('courses.show', $course)->with('status', 'Cursus aangemaakt.');
}
```

Let op: `authorize()` moet `true` teruggeven, anders krijg je een 403 en denk je dat je validatie stuk
is. Dit is de meest voorkomende beginnersfout met form requests.

**Custom rules.** Voor domeinvalidatie die geen standaardregel is, maak je een `Rule`:

```bash
php artisan make:rule ModuloVijf
```

```php
<?php
// app/Rules/ValidCourseSlug.php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ValidCourseSlug implements ValidationRule
{
    public function __construct(private readonly array $reserved = ['nieuw', 'export'])
    {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (in_array($value, $this->reserved, true)) {
            $fail('De slug :input is gereserveerd.');
        }
    }
}
```

Gebruik: `'slug' => ['required', new ValidCourseSlug()]`. De oude `Rule`-interface met `passes()`
werkt ook nog; `ValidationRule` is de moderne vorm.

**Fouten in Blade.** Na een mislukte POST staat `$errors` (een `ViewErrorBag`) in de view, en de
oude input in de sessie. Zo ziet een veld eruit dat je netjes terugvult:

```blade
<form method="POST" action="{{ route('courses.store') }}">
    @csrf

    <label for="title">Titel</label>
    <input id="title" name="title" value="{{ old('title') }}" required
           @error('title') aria-invalid="true" aria-describedby="title-error" @enderror>
    @error('title')
        <p id="title-error" class="error">{{ $message }}</p>
    @enderror

    <label for="estimated_minutes">Duur in minuten</label>
    <input id="estimated_minutes" name="estimated_minutes"
           value="{{ old('estimated_minutes', 45) }}" type="number">

    <button type="submit">Opslaan</button>
</form>
```

`old('estimated_minutes', 45)` laat de default staan als er geen oude input is. Voor meerdere
formulieren op één pagina gebruik je error bags: `$request->validateWithBag('course', [...])` en in
Blade `$errors->course->first('title')`.

Twee hooks die het verschil maken bij niet-triviale formulieren. `prepareForValidation()` draait vóór de
regels: daar normaliseer je input (slug leeg? maak hem van de titel) zonder de regels te vervuilen.
`withValidator()` — of `after()` in Laravel 11+ — draait ná de regels en geeft je de validator: daar zet
je controles over meerdere velden, zoals "`completed_at` mag niet gezet zijn als `status` nog `active` is".

De derde vorm die je moet kennen is `Validator::make($data, $rules)`, voor data die niet uit een request
komt. Een CSV-import, een payload uit een queue-job, een command met argumenten: dezelfde regels, maar
zonder `$request`. Het resultaat heeft `fails()`, `errors()` en `validated()`, dus je code blijft gelijk.
Dat is het stuk dat in Symfony je `ValidatorInterface` is, en de reden dat Laravel-validatie ook buiten
HTTP bruikbaar is.

**API-clients.** Zonder `Accept: application/json` krijg je een redirect; met die header krijg je
`422` en een JSON-body:

```json
{
  "message": "The title field is required. (and 1 more error)",
  "errors": { "title": ["The title field is required."] }
}
```

Wil je Nederlandse teksten, publiceer dan de taalbestanden met `php artisan lang:publish`, zet
`APP_LOCALE=nl` en vertaal `lang/nl/validation.php`. De structuur is hetzelfde als Symfony's
`validators.nl.xlf`, maar het zijn PHP-arrays.

Ten slotte de grens: Laravel's validatie is *input*-validatie, geen domeinvalidatie. "Een cursus mag
niet gepubliceerd worden zonder minstens één module" is een invariant, geen veldregel. Die zet je in een
action of in het model, met een `DomainException` — niet in `rules()`.

## Klaar als

- [ ] `curl -s -o /dev/null -w '%{http_code}' -X POST localhost:8000/cursussen -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{}'` print `422`.
- [ ] `curl -s -X POST localhost:8000/cursussen -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"slug":"nieuw","title":"X","estimated_minutes":30}' | grep -c 'gereserveerd'` print `1`.
- [ ] `curl -s -X POST localhost:8000/cursussen -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"slug":"nieuw","title":"X","estimated_minutes":30}' | grep -c '422'` print `0` — de status zit in de header, niet in de body.
- [ ] `grep -n 'old(' resources/views/courses/create.blade.php` print minimaal één regel.
- [ ] `grep -c 'validate(' app/Http/Controllers/CourseController.php` print `0`.
- [ ] `php artisan lang:publish` is gedraaid en `lang/en/validation.php` bestaat.
- [ ] `php artisan test` blijft groen.
