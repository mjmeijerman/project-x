<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }}</title>
    {{-- Deliberately self-contained: the landing page must render on a fresh
         checkout, before "make assets" has produced a Vite manifest. --}}
    <style>
        :root { color-scheme: dark; }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            background: #020617;
            color: #e2e8f0;
            font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif;
            -webkit-font-smoothing: antialiased;
        }
        main { width: 100%; max-width: 40rem; margin: 0 auto; padding: 2rem 1.5rem; }
        .eyebrow { color: #38bdf8; font-size: .8rem; font-weight: 600; letter-spacing: .15em; text-transform: uppercase; }
        h1 { margin: .75rem 0 0; font-size: 2.5rem; letter-spacing: -.02em; }
        p.lead { margin: 1rem 0 0; font-size: 1.1rem; line-height: 1.6; color: #cbd5e1; }
        footer { margin-top: 2.5rem; font-size: .9rem; color: #64748b; }
        a { color: inherit; text-decoration-color: #38bdf8; text-underline-offset: 4px; }
    </style>
</head>
<body>
    <main>
        <p class="eyebrow">Credentia</p>
        <h1>{{ config('app.name') }}</h1>
        <p class="lead">
            Trainings- en certificeringsplatform. Dit is het skelet: de drie bounded contexts
            (Catalog, Enrollment, Certification) staan klaar en de kwaliteitspoort is groen.
        </p>
        <footer>
            <a href="/up">/up</a> &middot; health check
        </footer>
    </main>
</body>
</html>
