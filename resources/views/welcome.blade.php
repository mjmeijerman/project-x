<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-slate-950 text-slate-100 antialiased">
    <main class="mx-auto flex min-h-screen max-w-2xl flex-col justify-center px-6">
        <p class="text-sm font-medium uppercase tracking-widest text-sky-400">Credentia</p>
        <h1 class="mt-4 text-4xl font-semibold tracking-tight">{{ config('app.name') }}</h1>
        <p class="mt-4 text-lg text-slate-300">
            Trainings- en certificeringsplatform. Dit is het skelet: de drie bounded contexts
            (Catalog, Enrollment, Certification) staan klaar, de kwaliteitspoort is groen.
        </p>
        <p class="mt-8 text-sm text-slate-500">
            <a class="underline decoration-sky-500 underline-offset-4" href="/up">/up</a>
            &middot; health check
        </p>
    </main>
</body>
</html>
