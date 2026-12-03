---
title: Vue 3 en TypeScript in Blade-eilanden
order: 17
slug: vue-typescript
minutes: 55
---

# Vue 3 en TypeScript in Blade-eilanden

## What you learn here

- Set up Vite with Vue and TypeScript (`vite.config.ts`, `tsconfig.json`) and understand what the `@vite` directive does in dev and production.
- Build a component with typed props and emits, and why `defineProps<T>()` is preferable to an object literal.
- Extract state and derived values into a composable so the logic is testable without a DOM.
- Mount Vue per element using `data-` attributes and pass JSON from Blade into TypeScript safely.
- Add Sass via the `sass` package and mirror your PHP DTO types in TypeScript interfaces.

## Explanation

Instead of choosing between Blade and a full SPA, this lesson shows how to mount small Vue 3 components as "islands" on individual DOM elements that Blade renders, keeping server-side rendering, authentication, and routing entirely in Laravel. You set up Vite with the Vue plugin and TypeScript by installing the required packages and configuring `vite.config.ts`, after which the `@vite` directive in your Blade template injects the correct script and link tags. In development those tags point to the Vite dev server on port 5173 with hot-module replacement, while in production they resolve to hashed assets listed in `public/build/manifest.json`. Blade decides which islands exist and what data they receive: you mark a `<div>` with a `data-vue` attribute and pass JSON via `@json`, which safely escapes the value for an HTML attribute so apostrophes in names cannot break the markup. In your TypeScript entry point you query all matching elements and call `createApp(...).mount(element)` on each one, so every island is an independent Vue instance with no shared state unless you deliberately add a store. Using `defineProps<T>()` and `defineEmits<T>()` in `<script setup lang="ts">` gives you compile-time safety: a wrong prop name is a build error rather than a silent `undefined` at runtime, and Vue still generates runtime prop definitions from the types. You extract filtering, computed values, and other logic into a composable — a plain function returning `ref`s and `computed`s — so the business rules are testable with Vitest without a DOM, mirroring the separation between a service and its controller in your domain layer. Adding Sass is as simple as installing the `sass` package and importing your `.scss` files in the entry point; Vite picks up the preprocessor automatically, and it can coexist with Tailwind 4 as long as you pick one system as the single source of truth for design tokens. The key discipline for types is to mirror every PHP DTO field in a TypeScript interface with the same name and shape, keeping the two definitions side by side in the same module so a rename is a single grep. In CI you run `npx vue-tsc --noEmit` before `npm run build`, because the type check is faster and produces clearer error messages than a full build.

## When you are done

- [ ] `npm run build` finishes with "built in" and writes `public/build/manifest.json`.
- [ ] `npx vue-tsc --noEmit` exits with code 0 (no type errors).
- [ ] `./vendor/bin/pest tests/Feature/EnrollmentIslandTest.php` passes.
- [ ] `grep -c 'data-vue="enrollment-list"' resources/views/courses/enrollments.blade.php` prints `1`.
- [ ] `ls public/build/assets | grep '\.js$'` shows at least one hashed file.
- [ ] `npm run dev` starts Vite and `@vite` serves a script from port 5173 in the browser.
- [ ] `./vendor/bin/pest` remains green.
