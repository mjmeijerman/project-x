---
title: Vue 3 en TypeScript in Blade-eilanden
order: 17
slug: vue-typescript
minutes: 55
---

# Vue 3 en TypeScript in Blade-eilanden

## Wat je hier leert

- Vite opzetten met Vue en TypeScript (`vite.config.ts`, `tsconfig.json`), en wat de `@vite`-directive doet.
- Een component met getypeerde props en emits, en waarom `defineProps<T>()` beter is dan een object.
- Een composable: state en afgeleide waarden uit je component halen zodat ze testbaar zijn.
- Mounten per element met `data-`attributen, en de JSON van Blade naar TypeScript krijgen.
- Sass toevoegen (`sass`-package), en de types uit je PHP-DTO laten spiegelen in TypeScript.

## Uitleg

Je hoeft niet te kiezen tussen Blade en Vue. De vorm die in de praktijk het beste werkt: Blade rendert de
pagina, en een paar plekken waar interactie nodig is worden een **Vue-eiland** — een component die je op
één DOM-element mount, met de data die Blade er als JSON in zet. Geen SPA, geen router aan de
clientkant, geen dubbele authenticatie.

Deze module bouwt dat eiland met Vite, TypeScript en Sass, en houdt de types in één lijn met je
PHP-kant.

**Wat Vite doet.** Laravel 13 levert Vite zonder Vue. Drie dingen toevoegen:

```bash
npm install vue @vitejs/plugin-vue typescript vue-tsc --save
npm install -D sass
```

Dan `vite.config.ts` (let op de extensie: met het Vue-plugin wil je TypeScript, en `vite.config.js` mag
weg):

```ts
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';

export default defineConfig({
    plugins: [
        laravel({ input: ['resources/css/app.css', 'resources/js/app.ts'], refresh: true }),
        vue(),
    ],
    resolve: { alias: { '@': '/resources/js' } },
});
```

De `input`-lijst is wat Vite bouwt. In je Blade-template zet je `@vite(['resources/css/app.css', 'resources/js/app.ts'])`,
en Laravel zet de juiste `<script>`- en `<link>`-tags neer: in development naar de Vite-server op poort
5173 (met HMR), in productie naar de gehashte bestanden uit `public/build/manifest.json`. Dat manifest is
de reden dat je nooit handmatig een pad hoeft te schrijven, en ook de reden dat een build moet draaien
voordat je productie test: zonder manifest gooit `@vite` een exception.

**Een eiland, geen SPA.** Blade bepaalt welke eilanden er zijn en met welke data:

```blade
<div
    data-vue="enrollment-list"
    data-title="{{ $course->title }}"
    data-enrollments='@json($enrollments)'
></div>
```

`@json` escapet voor HTML-attributen (het gebruikt `htmlspecialchars` met `JSON_HEX_APOS`), dus een
naam met een apostrof breekt je attribuut niet. Dat is precies waarom je `@json` gebruikt en niet
`{{ json_encode(...) }}`.

In `app.ts` mount je per element:

```ts
const mounts = document.querySelectorAll<HTMLElement>('[data-vue="enrollment-list"]');

mounts.forEach((element) => {
    const initial = JSON.parse(element.dataset.enrollments ?? '[]');
    createApp(EnrollmentList, {
        initial,
        courseTitle: element.dataset.title ?? 'Deelnemers',
    }).mount(element);
});
```

Twee dingen om te weten. Elke mount is een eigen Vue-app, dus state deel je niet tussen eilanden tenzij
je een store toevoegt (dan wordt het een SPA en verlies je het voordeel). En `JSON.parse` op een
`data-`attribuut is de enige plek waar je `any` echt niet kunt vermijden; cast meteen naar je type en
valideer niet in de browser — je server heeft het al gevalideerd.

**Props en emits met types.** In `<script setup lang="ts">`:

```ts
const props = defineProps<{
    initial: Enrollment[];
    courseTitle: string;
}>();

const emit = defineEmits<{
    (event: 'selected', enrollment: Enrollment): void;
}>();
```

Dit is de belangrijkste TypeScript-winst: je compiler kent de vorm van je props, en een verkeerde prop
is een build-fout in plaats van een `undefined` in de browser. `defineProps<T>()` levert ook runtime-props
op (Vue genereert ze uit de types), dus je verliest geen validatie.

**Een composable.** State en afgeleide waarden horen niet in het component als je ze wilt testen:

```ts
export function useEnrollments(initial: Enrollment[] = []) {
    const enrollments = ref<Enrollment[]>(initial);
    const filter = ref<EnrollmentFilter>('all');
    const query = ref('');

    const visible = computed<Enrollment[]>(() => /* filteren */);
    const averageProgress = computed<number>(() => /* gemiddelde */);

    return { enrollments, filter, query, visible, averageProgress, setFilter };
}
```

De composable is een gewone functie met `ref`s; je test hem met Vitest zonder DOM. Dat is dezelfde
scheiding als een service in je domeinlaag: het component is de bedrading, de composable is de regel.

**Sass.** Vite bouwt `.scss` als de `sass`-package geïnstalleerd is — zonder die package krijg je
`Preprocessor dependency "sass" not found`. Importeer je stylesheet in je entrypoint:

```ts
import '../css/app.css';
import '../scss/enrollments.scss';
```

Tailwind 4 (de standaard in Laravel 13) gaat via `@tailwindcss/vite` en `@import 'tailwindcss'` in je
CSS. Sass en Tailwind naast elkaar werkt, maar kies er één als huisstijl-bron: twee systemen die
dezelfde kleuren definiëren lopen uit elkaar.

**Types uit je DTO's.** De regel die je aanhoudt: elk veld dat je via JSON naar de client stuurt, staat
in een TypeScript-type dat dezelfde naam en vorm heeft als je PHP-DTO. In PHP:

```php
final class EnrollmentView
{
    public function __construct(
        public readonly int $id,
        public readonly string $participant,
        public readonly int $progress,
        public readonly ?string $completedAt,
    ) {}
}
```

In TypeScript:

```ts
export interface Enrollment {
    id: number;
    participant: string;
    progress: number;
    completedAt: string | null;
}
```

Er is geen generator in de standaardstack, en dat is te overleven: vier velden intypen is sneller dan
een code-generator onderhouden. Wat je wel doet is de twee naast elkaar zetten in dezelfde module, zodat
een lezer ze samen ziet. Verandert `completedAt` in `completed_at`, dan is dat één grep.

**Typechecken in CI.** `npx vue-tsc --noEmit` is je typecheck; `npm run build` je build. Beide in CI, in
die volgorde — de typecheck is sneller dan de build en geeft betere fouten.

## Klaar als

- [ ] `npm run build` eindigt met `built in` en schrijft `public/build/manifest.json`.
- [ ] `npx vue-tsc --noEmit` geeft geen fouten (exitcode 0).
- [ ] `./vendor/bin/pest tests/Feature/EnrollmentIslandTest.php` is groen.
- [ ] `grep -c 'data-vue="enrollment-list"' resources/views/courses/enrollments.blade.php` print `1`.
- [ ] `ls public/build/assets | grep '\.js$'` toont minstens één gehasht bestand.
- [ ] `npm run dev` start Vite en `@vite` levert in de browser een script van poort 5173.
- [ ] `./vendor/bin/pest` blijft groen.
