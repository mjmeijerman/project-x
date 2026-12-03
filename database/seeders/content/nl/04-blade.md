---
title: Blade
order: 4
slug: blade
minutes: 45
---

# Blade

## Wat je hier leert

- Blade-syntax: `{{ }}`, `{!! !!}`, directives, en wanneer je welke gebruikt.
- Layouts met `@extends`/`@section` versus components met slots — en waarom Laravel richting
  components beweegt.
- `@foreach`, `@forelse` en `@can` zonder logicasoep te maken.
- Escaping: waarom `{{ }}` veilig is en `{!! !!}` een bewuste keuze moet zijn.
- `vite()` met Sass, en wat je doet als er geen Node-build is.

## Uitleg

Blade is Laravel's template-engine en de eerlijkste vergelijking met Twig: dezelfde rol, bijna dezelfde
syntax, andere filosofie. Twig compileert naar PHP en dwingt je via een sandbox en een strikte
expressietaal af dat je geen logica in je template stopt. Blade compileert naar PHP en laat je
gewoon PHP schrijven als je dat wilt — `@php ... @endphp` bestaat. Blade vertrouwt op jou.

Wat je wel moet weten: Blade compileert naar gewone PHP-bestanden in `storage/framework/views` en
cachet die. Een Blade-fout is dus vaak een PHP-fout met een regelnummer in een gecompileerd bestand;
`php artisan view:clear` ruimt de cache op en `php artisan view:cache` compileert alles vooraf, wat je
in CI wilt draaien.

De basis is klein. `{{ $course->title }}` print en escapet; `{!! $html !!}` print ruw. Een directive
begint met `@`:

```blade
<h1>{{ $course->title }}</h1>

@if ($course->modules->isEmpty())
    <p>Nog geen modules.</p>
@else
    <ul>
        @foreach ($course->modules as $module)
            <li>{{ $module->title }}</li>
        @endforeach
    </ul>
@endif
```

`@foreach` heeft een broertje dat je in Symfony met een `if` moet opvangen: `@forelse`, met `@empty`:

```blade
@forelse ($courses as $course)
    <li>{{ $course->title }}</li>
@empty
    <li>Geen cursussen gevonden.</li>
@endforelse
```

**Escaping.** `{{ }}` gebruikt `htmlspecialchars` met `ENT_QUOTES`, dus `<script>` wordt tekst. Dat is
de default en die moet je niet uitzetten. `{!! !!}` is voor HTML die je zelf hebt gemaakt, zoals het
resultaat van een markdown-renderer — en dan nog alleen als de bron vertrouwd is. In de omgeving van deze cursus
komt daar een tweede laag bij: Vue 3 interpoleert ook, dus Blade-escaped output in een
`<script type="application/json">`-blok is een aparte gewoonte (`@json()`).

**Layouts.** De klassieke vorm ken je uit Twig: een layout met `@yield` en een child met
`@extends` + `@section`.

```blade
{{-- resources/views/layouts/app.blade.php --}}
<!doctype html>
<html lang="nl">
<head>
    <meta charset="utf-8">
    <title>@yield('title', 'Mentor')</title>
    @vite(['resources/css/app.scss', 'resources/js/app.ts'])
</head>
<body>
    <main>
        @yield('content')
    </main>
    @stack('scripts')
</body>
</html>
```

```blade
{{-- resources/views/courses/index.blade.php --}}
@extends('layouts.app')

@section('title', 'Cursussen')

@section('content')
    <h1>Cursussen</h1>
    {{-- ... --}}
@endsection
```

**Components.** De moderne vorm, en wat Laravel zelf aanraadt:

```blade
{{-- resources/views/components/layout.blade.php --}}
@props(['title' => 'Mentor'])

<!doctype html>
<html lang="nl">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    @vite(['resources/css/app.scss', 'resources/js/app.ts'])
</head>
<body>
    {{ $slot }}
</body>
</html>
```

```blade
{{-- resources/views/courses/index.blade.php --}}
<x-layout title="Cursussen">
    <h1>Cursussen</h1>

    @foreach ($courses as $course)
        <x-course-card :course="$course" />
    @endforeach
</x-layout>
```

```blade
{{-- resources/views/components/course-card.blade.php --}}
@props(['course'])

<article class="course-card">
    <h2>
        <a href="{{ route('courses.show', $course) }}">{{ $course->title }}</a>
    </h2>
    <p>{{ $course->modules_count }} modules</p>

    @can('update', $course)
        <a href="{{ route('courses.edit', $course) }}">Cursus bewerken</a>
    @endcan

    {{ $slot }}
</article>
```

Vier dingen die je hier ziet en die je moet onthouden. `@props` declareert welke attributen het
component accepteert, met defaults; alles wat je niet declareert komt in `$attributes` en kun je met
`{{ $attributes->merge(['class' => 'card']) }}` doorgeven. De `:`-prefix betekent "dit is een PHP-
expressie", zonder `:` is het een string. `$slot` is de inhoud tussen de tags; wil je meerdere slots,
gebruik dan `<x-slot:header>`. En `@can` roept de Gate aan met een policy — in fase 1 werkt dat alleen
als je een policy hebt; tot module 10 gebruik je `@auth` of `@if (auth()->user()?->isAdmin())`.

Drie dingen die Blade anders doet dan Twig en die je snel nodig hebt. `@include('partial')` erft alle
variabelen van de parent — handig, en de reden dat een include stilletjes stukgaat als je een variabele
hernoemt; een component met `@props` is dan beter. `@once` zorgt dat een blok maar één keer draait, ook
als je een component tien keer rendert — precies wat je wilt voor een `@push('scripts')` in een
component. En `@class([...])` bouwt een class-attribuut uit een array:
`<div @class(['card', 'card--wide' => $wide])>`.

Voor data die elke pagina nodig heeft (het aantal openstaande certificaten in de navigatie) zet je geen
query in de layout maar een view composer:

```php
// app/Providers/AppServiceProvider.php, in boot()
View::composer('components.layout', function ($view): void {
    $view->with('openCertificates', Certificate::query()->whereNull('issued_at')->count());
});
```

Dat is Symfony's Twig-extensie of je `kernel.controller`-listener, maar dan in vier regels en op de plek
waar je hem zoekt.

Blade compileert naar gewone PHP in `storage/framework/views`. Dat betekent twee dingen: een syntax-fout
in een view verschijnt pas bij het renderen (niet bij het opslaan), en `php artisan view:cache` vóór een
deploy vangt die fouten in je pipeline in plaats van bij de eerste bezoeker. Ruim oude compilaties op met
`php artisan view:clear` als je een wijziging niet ziet.

Foutmeldingen lees je met `$errors`, een `ViewErrorBag` die Laravel bij elk request meestuurt:
`@error('title') <p class="error">{{ $message }}</p> @enderror` en `old('title', $course->title ?? '')` om
de invoer te herstellen. Dat is Symfony's `form_errors()` plus je Form-object, maar dan zonder Form-type:
de regels staan in de controller of een Form Request (module 07), de weergave in Blade.

**Sass en `vite()`.** Laravel heeft geen eigen asset-pipeline meer: Vite doet het, met
`resources/css/app.scss` en `resources/js/app.ts`, en in je Blade gebruik je `@vite([...])`. Ontwikkelen
gaat met een dev-server, produceren met een build:

```bash
npm install
npm run dev      # dev-server met HMR
npm run build    # resources/build/* met hashes
```

`@vite` leest `public/build/manifest.json`. Ontbreekt die, dan gooit Blade een exception — dat is de
bekendste Laravel-fout bij een verse clone: eerst `npm run build` of `npm run dev`. Is er in jouw
omgeving geen Node (of wil je zoals deze cursus-site zonder build werken), zet dan een gewone
`<link rel="stylesheet" href="/css/app.css">` in je layout en compileer Sass met de `sass`-binary. De
`@vite`-directive is gemak, geen verplichting.

Twee hulpjes die je vaak nodig hebt: `@csrf` in elk formulier met method `POST` (anders 419), en
`@method('PUT')` voor een update via een formulier. En stacks: `@push('scripts')` in een child,
`@stack('scripts')` in de layout.

## Klaar als

- [ ] `php artisan view:cache` slaagt zonder exception (alle Blade compileert).
- [ ] `curl -s localhost:8000/cursussen | grep -c 'course-card'` print minimaal `1`.
- [ ] `curl -s localhost:8000/cursussen | grep -c 'Cursus bewerken'` print `0` als gast.
- [ ] `curl -s localhost:8000/cursussen | grep -c '&lt;script&gt;'` print minimaal `1` (escaping werkt).
- [ ] `curl -s localhost:8000/cursussen | grep -c '<script>alert'` print `0` (geen raw injection).
- [ ] `php artisan view:clear` en daarna opnieuw curl geeft hetzelfde resultaat.
