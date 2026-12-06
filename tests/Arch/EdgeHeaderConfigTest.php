<?php

declare(strict_types=1);

/*
 * The edge's half of the header contract, read as text.
 *
 * Static files never reach PHP, so no functional test can ask what policy /favicon.ico or
 * a built stylesheet carries: the answer lives in deploy/nginx.conf and in nothing else.
 * This is the text-level half of the check; docker/smoke-prod-static.sh is the other half,
 * which boots the shipped stack and reads the headers off a real response.
 *
 * Three properties, all of them in the file:
 *
 *  - every path the image serves from disk matches the map and gets a file policy,
 *  - that policy is one a file can live under: nothing to load, no script at all,
 *  - no PHP path matches it, and the FastCGI location declares no policy of its own, so a
 *    page carries exactly the application's policy. Two policies on one response are
 *    enforced as their intersection, and the panel's Alpine components need 'unsafe-eval'
 *    from the one that survives - the first real login died on exactly that.
 */

/**
 * One shipped nginx config, as a string.
 */
function edgeConfig(string $file): string
{
    $contents = file_get_contents(base_path($file));

    if ($contents === false) {
        throw new RuntimeException(sprintf('%s cannot be read', $file));
    }

    return $contents;
}

/**
 * What the config's `map $uri $file_csp` answers for a path, or null when nothing matches.
 */
function edgePolicy(string $config, string $uri): ?string
{
    $default = null;
    /** @var list<array{pattern: string, value: string}> $rules */
    $rules = [];

    if (preg_match('/map\s+\$uri\s+\$file_csp\s*\{(?<body>[^}]*)\}/', $config, $map) !== 1) {
        throw new RuntimeException('the config has no map $uri $file_csp');
    }

    foreach (explode("\n", $map['body']) as $line) {
        if (preg_match('/^\s*default\s+"(?<value>[^"]*)";/', $line, $hit) === 1) {
            $default = $hit['value'];
        }

        if (preg_match('/^\s*"(?<pattern>~[^"]*)"\s+"(?<value>[^"]*)";/', $line, $hit) === 1) {
            $rules[] = ['pattern' => $hit['pattern'], 'value' => $hit['value']];
        }
    }

    if ($rules === []) {
        throw new RuntimeException('the map names no path: a file response would carry nothing');
    }

    foreach ($rules as $rule) {
        // nginx spells a regex location `~` (case-sensitive) or `~*`; PHP wants the same
        // expression between delimiters of its own, and `#` because a path has slashes.
        $pattern = substr($rule['pattern'], str_starts_with($rule['pattern'], '~*') ? 2 : 1);
        $flags = str_starts_with($rule['pattern'], '~*') ? 'i' : '';

        if (preg_match('#'.$pattern.'#'.$flags, $uri) === 1) {
            return $rule['value'];
        }
    }

    return $default;
}

it('gives every path the image serves from disk a policy a file can live under', function (): void {
    // public/ is the document root: what is in it is what nginx answers from disk. Only
    // index.php and .htaccess are not files a browser asks for by that name.
    $served = array_values(array_diff(scandir(base_path('public')) ?: [], ['.', '..', '.htaccess', 'index.php']));

    expect($served)->not->toBeEmpty();

    foreach (['deploy/nginx.conf', 'docker/nginx.conf'] as $file) {
        $config = edgeConfig($file);

        foreach ($served as $entry) {
            $uri = str_contains((string) $entry, '.') ? '/'.$entry : sprintf('/%s/app', $entry);
            $policy = edgePolicy($config, $uri);

            expect($policy)->not->toBeNull(sprintf('%s gives %s no policy: a file response with none at all', $file, $uri))
                ->and($policy)->toContain("default-src 'none'")
                ->and($policy)->toContain('sandbox');
        }
    }
});

it('leaves a page and an uploaded logo without an edge policy, so the application has the only one', function (): void {
    foreach (['deploy/nginx.conf', 'docker/nginx.conf'] as $file) {
        $config = edgeConfig($file);

        // A page: the application's own policy, 'unsafe-eval' and all, is the only header.
        foreach (['/', '/login', '/admin/login', '/up', '/twee-factor/instellen'] as $path) {
            expect(edgePolicy($config, (string) $path))->toBe('', sprintf('%s would put a second policy on %s', $file, $path));
        }

        // /brand/*: BrandLogoController sets a policy per file, an SVG a stricter one than
        // the page policy. An edge policy here would be the second header, on the one
        // response whose policy was written deliberately.
        foreach (['/brand/demo/logo-96.png', '/brand/demo/favicon.svg'] as $path) {
            expect(edgePolicy($config, (string) $path))->toBe('');
        }
    }
});

it('sends that policy from the server block and adds none in the FastCGI location', function (): void {
    foreach (['deploy/nginx.conf', 'docker/nginx.conf'] as $file) {
        $config = edgeConfig($file);

        expect($config)->toContain('add_header Content-Security-Policy $file_csp always;');

        // The PHP location is where a second policy would be added, and where an
        // add_header of its own would also drop the server block's four other headers.
        $php = strpos($config, 'location ~ \\.php$ {');
        expect($php)->not->toBeFalse();

        $body = substr($config, (int) $php, strpos($config, "\n    }", (int) $php) - (int) $php);

        expect($body)->not->toContain('add_header')
            ->and($body)->not->toContain('Content-Security-Policy');
    }

    // The development stack and the shipped one answer the same header, so a run against
    // either proves the same thing.
    expect(edgePolicy(edgeConfig('docker/nginx.conf'), '/build/app.css'))
        ->toBe(edgePolicy(edgeConfig('deploy/nginx.conf'), '/build/app.css'));
});
