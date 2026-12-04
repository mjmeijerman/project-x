<?php

declare(strict_types=1);

use App\Http\Middleware\ApiThrottle;
use App\Http\Middleware\EnsureApiAccountIsActive;
use App\Http\Support\ApiAbilities;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteRegistrar;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;

/*
 * The JSON API, enumerated.
 *
 * A route is a promise: it asks for a token, it counts against a budget, it refuses an
 * account that has been revoked, and it names the scope a token needs. Those four things
 * are decided in routes/api.php, one line at a time, and a route added without them is a
 * hole that no other test would notice - every existing test calls a route that is
 * already right.
 *
 * So the inventory below is the list, and it is checked in both directions: a route
 * missing from it fails, and an entry naming a route that no longer exists fails. The
 * entry also says which ability the route needs, because "this route is protected" is
 * not the same claim as "this route is protected by the scope that belongs to it".
 */

/**
 * Every API route, and the ability a token needs to call it.
 *
 * @return array<string, string|null>
 */
function apiInventory(): array
{
    return [
        // A read: both account kinds may look at a course, and the policy says so.
        'courses.show' => null,
        'enrollments.store' => ApiAbilities::ENROLLMENTS_WRITE,
        'enrollments.lessons.complete' => ApiAbilities::ENROLLMENTS_WRITE,
        'courses.store' => ApiAbilities::COURSES_WRITE,
        'courses.lessons.store' => ApiAbilities::COURSES_WRITE,
        'courses.publish' => ApiAbilities::COURSES_WRITE,
        'courses.archive' => ApiAbilities::COURSES_WRITE,
        'certificates.revoke' => ApiAbilities::CERTIFICATES_REVOKE,
    ];
}

/**
 * The routes in the API group, keyed by name.
 *
 * The group is named after its middleware: `api` is the only marker that does not also
 * appear on the panel or the signed-in pages.
 *
 * @return array<string, Route>
 */
function apiRoutes(): array
{
    $routes = [];

    foreach (RouteRegistrar::getRoutes()->getRoutes() as $route) {
        if (! $route instanceof Route || ! in_array('api', $route->gatherMiddleware(), true)) {
            continue;
        }

        $routes[(string) $route->getName()] = $route;
    }

    return $routes;
}

it('describes every route in the API group, and only routes that exist', function (): void {
    expect(array_keys(apiRoutes()))->toEqualCanonicalizing(array_keys(apiInventory()));
});

it('asks every route for a token, a budget and a live account', function (): void {
    foreach (apiRoutes() as $name => $route) {
        $middleware = $route->gatherMiddleware();

        // The API's own throttle, not the framework's alias: the framework's is sorted
        // behind authentication and would never count a refused request.
        $this->assertContains(ApiThrottle::class, $middleware, "Route {$name} has no budget.");
        $this->assertContains('auth:sanctum', $middleware, "Route {$name} does not ask for a token.");
        $this->assertContains(EnsureApiAccountIsActive::class, $middleware, "Route {$name} would let a revoked account call.");
    }
});

it('asks every route for the ability its inventory entry names', function (): void {
    foreach (apiRoutes() as $name => $route) {
        $middleware = $route->gatherMiddleware();
        $ability = apiInventory()[$name] ?? null;

        $granted = array_values(array_filter(
            $middleware,
            static fn (string $entry): bool => str_starts_with($entry, CheckAbilities::class.':'),
        ));

        if ($ability === null) {
            // No ability is a decision, not an omission: the policy decides who may read,
            // and a scope here would keep one of the two account kinds out of a read that
            // is meant for both.
            $this->assertSame([], $granted, "Route {$name} asks for an ability its entry does not name.");

            continue;
        }

        $this->assertSame([CheckAbilities::class.':'.$ability], $granted, "Route {$name} asks for the wrong ability.");
    }
});
