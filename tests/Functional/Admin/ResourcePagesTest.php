<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Filament\Resources\Pages\ViewRecord;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;

/*
 * A resource that registers a `view` page promises a screen, and Filament fills that
 * screen with the resource's infolist. A resource without one registers a page with
 * nothing on it - on the certificates screen the eye in the row and the row click both
 * opened a blank page, and the operator had no way to know that the emptiness was the
 * whole page. One test over every resource, so the next one that registers `view`
 * without a schema is caught here instead of by an operator.
 */

beforeEach(function (): void {
    app()->setLocale('nl');
    Filament::setCurrentPanel('admin');
});

it('registers a view page only for a resource that has an infolist', function (): void {
    $offenders = [];

    foreach (glob(app_path('Filament/Resources/*.php')) ?: [] as $file) {
        $class = 'App\\Filament\\Resources\\'.basename($file, '.php');

        if (! is_subclass_of($class, Resource::class)) {
            continue;
        }

        $pages = $class::getPages();

        if (! array_key_exists('view', $pages)) {
            continue;
        }

        $page = $pages['view']->getPage();

        // A page that brings its own schema is a screen too, and the resource then has
        // nothing to declare.
        if ((new ReflectionMethod($page, 'infolist'))->getDeclaringClass()->getName() !== ViewRecord::class) {
            continue;
        }

        if ($class::infolist(new Schema)->getComponents() !== []) {
            continue;
        }

        $offenders[] = $class.' -> '.$page;
    }

    expect($offenders)->toBe([]);
});
