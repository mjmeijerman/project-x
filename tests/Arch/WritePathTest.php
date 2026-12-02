<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\SplFileInfo;

/*
 * The write path, enforced: one event per controller action, a command only from a
 * listener, and a listener for every intent event. These rules are the difference
 * between "event-first" as an architecture and as a wish.
 */

/**
 * @return list<string>
 */
function sourceFiles(string $directory): array
{
    $paths = [];

    foreach (File::allFiles(base_path($directory)) as $file) {
        if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
            $paths[] = $file->getPathname();
        }
    }

    return $paths;
}

it('dispatches exactly one event per controller action', function (): void {
    $controllers = File::glob(base_path('src/*/Infrastructure/Http/*Controller.php'));

    expect($controllers)->not->toBeEmpty();

    foreach ($controllers as $path) {
        $source = (string) file_get_contents($path);

        preg_match_all('/public function (?!__construct)(\w+)\(/', $source, $methods);
        $dispatches = substr_count($source, '->dispatch(new ');

        expect($dispatches)->toBe(count($methods[1]), sprintf('%s dispatches %d events in %d action(s)', $path, $dispatches, count($methods[1])));
    }
});

it('gives every intent event at least one listener', function (): void {
    $listeners = '';

    foreach (File::glob(base_path('src/*/Application/Listener/*.php')) as $path) {
        $listeners .= (string) file_get_contents($path);
    }

    $intents = File::glob(base_path('src/*/Domain/Event/*Requested.php'));

    expect($intents)->not->toBeEmpty();

    foreach ($intents as $path) {
        $event = basename($path, '.php');

        expect(str_contains($listeners, $event))->toBeTrue(sprintf('%s has no listener', $event));
    }
});

it('names a command only where it is dispatched and handled', function (): void {
    $commands = [];

    foreach (File::glob(base_path('src/*/Application/Command/*.php')) as $path) {
        $commands[] = basename($path, '.php');
    }

    expect($commands)->not->toBeEmpty();

    foreach (sourceFiles('src') as $path) {
        $contents = (string) file_get_contents($path);

        $isAllowed = str_contains($path, '/Application/Listener/')
            || str_contains($path, '/Application/Command/')
            || str_ends_with($path, 'ServiceProvider.php');

        if ($isAllowed) {
            continue;
        }

        foreach ($commands as $command) {
            // A comment may name a command; code may not. Only a real reference counts:
            // `new EnrollLearner(` or `EnrollLearner::class`.
            $named = preg_match(sprintf('/\b%s\b\s*(?:\(|::)/', preg_quote($command, '/')), $contents) === 1;

            expect($named)->toBeFalse(sprintf('%s references the command %s outside a listener', $path, $command));
        }
    }
});
