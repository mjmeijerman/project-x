<?php

declare(strict_types=1);

use Vakproef\Shared\Domain\Instance\Instance;

/*
|--------------------------------------------------------------------------
| Which instance this deployment is
|--------------------------------------------------------------------------
|
| One codebase, one deploy per customer, one database each (ADR-0004). TENANT (or
| INSTANCE) is the deployment's name, and a name is data: any slug is an instance,
| so a new customer is an environment file and nothing else. There is deliberately
| no list of customers here - a list is the one thing a new customer cannot satisfy
| without a pull request, which is what stopped the first real deploy
| (TENANT="vakproef1" is not a known instance).
|
| What the name does not say is what the instance looks like, and that is what this
| file adds: a brand, a default locale, and the translation overrides an instance is
| seeded with. All three come from the environment, so two deployments of one image
| differ by their configuration and nothing else. A name that is missing or malformed
| stops the boot instead, with a sentence that says which value is wrong.
|
*/

$configured = env('TENANT') ?: env('INSTANCE');

$instance = Instance::fromSlug(
    is_string($configured) ? $configured : null,
    (string) (env('INSTANCE_BRAND') ?: 'Vakproef'),
    (string) (env('INSTANCE_LOCALE') ?: 'nl'),
);

/*
 * A customer's own wording, seeded once instead of typed into the panel: a JSON object
 * of a shipped translation key to its text, for instance
 *
 *   INSTANCE_TRANSLATION_OVERRIDES={"enrollment.title":"Cursisten"}
 *
 * Empty is the normal case, and the only case this repository ships. A key the lang
 * files do not carry is refused by the writer (ADR-0005), and a typo in the JSON stops
 * the boot here rather than seeding half of it.
 */
$raw = env('INSTANCE_TRANSLATION_OVERRIDES');
$seeded = [];

if (is_string($raw) && trim($raw) !== '') {
    $decoded = json_decode($raw, true);

    if (! is_array($decoded)) {
        throw new RuntimeException(sprintf(
            'INSTANCE_TRANSLATION_OVERRIDES is not a JSON object of translation key to text (%s): %s',
            json_last_error_msg(),
            $raw,
        ));
    }

    foreach ($decoded as $key => $value) {
        if (! is_string($key) || ! is_string($value)) {
            throw new RuntimeException(sprintf(
                'INSTANCE_TRANSLATION_OVERRIDES must map a translation key to a text, and its "%s" entry does not',
                (string) $key,
            ));
        }

        $seeded[$key] = $value;
    }
}

return [
    'name' => $instance->slug,
    'brand' => $instance->brand,
    'locale' => $instance->locale,
    'seeded_overrides' => $seeded,
];
