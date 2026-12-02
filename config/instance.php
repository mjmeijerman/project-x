<?php

declare(strict_types=1);

use Credentia\Shared\Domain\Instance\Instance;

/*
|--------------------------------------------------------------------------
| Which instance this deployment is
|--------------------------------------------------------------------------
|
| One codebase, one deploy per customer, one database each (ADR-0004). TENANT
| decides the brand name, the default locale and the theme and translations an
| instance is seeded with. An unknown value stops the boot here, with the valid
| values in the message, instead of serving the wrong customer's brand.
|
| Everything below is data: no branch in the code reads TENANT.
|
*/

/** @var array<string, array{brand: string, locale: string, theme: array{primary: string, accent: string}, overrides: array<string, string>}> $known */
$known = [
    'demo' => [
        'brand' => 'Credentia',
        'locale' => 'nl',
        'theme' => ['primary' => '#0a7c4a', 'accent' => '#38bdf8'],
        'overrides' => [],
    ],
    'huisarts' => [
        'brand' => 'Credentia Huisartsen',
        'locale' => 'nl',
        'theme' => ['primary' => '#1d4ed8', 'accent' => '#0ea5e9'],
        'overrides' => [
            'enrollment.title' => 'Cursisten',
            'app.tagline' => 'Bij- en nascholing voor de huisartsenpraktijk.',
        ],
    ],
    'slingeland' => [
        'brand' => 'Credentia Slingeland',
        'locale' => 'nl',
        'theme' => ['primary' => '#7c2d12', 'accent' => '#f59e0b'],
        'overrides' => [
            'enrollment.title' => 'Deelnemers Slingeland',
        ],
    ],
];

$tenant = env('TENANT');

$instance = Instance::fromName(is_string($tenant) ? $tenant : null, array_map(
    static fn (array $candidate): array => ['brand' => $candidate['brand'], 'locale' => $candidate['locale']],
    $known,
));

$active = $known[$instance->slug];

return [
    'name' => $instance->slug,
    'brand' => $instance->brand,
    'locale' => $instance->locale,
    'tenants' => array_keys($known),
    'theme' => $active['theme'],
    'seeded_overrides' => $active['overrides'],
];
