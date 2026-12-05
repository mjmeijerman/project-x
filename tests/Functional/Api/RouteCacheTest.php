<?php

declare(strict_types=1);

use App\Http\Middleware\ForceJsonResponse;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use RuntimeException;

/*
 * PW-05: the JSON API answers in JSON on the image that ships, and the image boots from a
 * cached route table (docker/entrypoint.sh runs `php artisan route:cache`).
 *
 * That is the whole point of this file, and it is why it does not use `$this->post()` on
 * the application the suite already booted: the suite runs uncached, routes/api.php is
 * executed, and anything it sets up at load time is in place. A test written that way
 * passed for months while the image answered 302. So the assertion here boots a second
 * application the way php-fpm does - a route cache on disk, and nothing but
 * bootstrap/app.php to say which middleware the `api` group carries.
 */

/**
 * The route cache file `php artisan route:cache` would write, without writing it over the
 * one a parallel worker might boot from: a throwaway application builds the routes and the
 * file lands in this test's own directory.
 */
function cachedRoutesFile(string $directory): string
{
    $fresh = require base_path('bootstrap/app.php');
    $fresh->make(Kernel::class)->bootstrap();

    $routes = $fresh['router']->getRoutes();

    foreach ($routes as $route) {
        $route->prepareForSerialization();
    }

    $stub = file_get_contents(base_path('vendor/laravel/framework/src/Illuminate/Foundation/Console/stubs/routes.stub'));
    $path = $directory.'/cache/routes-v7.php';

    mkdir($directory.'/cache', 0777, true);
    file_put_contents($path, str_replace('{{routes}}', var_export($routes->compile(), true), (string) $stub));

    // An empty .env beside it: the image is booted from these two files and nothing else,
    // and an environment file that is not there is a warning the suite reads as an error.
    // Empty, not copied - phpunit.xml has already put the suite's own values in the
    // environment, and Dotenv does not overwrite what is there.
    touch($directory.'/.env');

    return $path;
}

/**
 * A second application booted exactly like the image: the cached route table is the only
 * thing it knows about routes, and the middleware groups come from bootstrap/app.php.
 */
function applicationBootedFromRouteCache(Application $app): Application
{
    $directory = storage_path('framework/testing/route-cache-'.getmypid());
    $app['files']->deleteDirectory($directory);

    cachedRoutesFile($directory);

    $image = require base_path('bootstrap/app.php');
    $image->useBootstrapPath($directory);
    $image->useEnvironmentPath($directory);
    $image->make(Kernel::class)->bootstrap();

    return $image;
}

afterEach(function (): void {
    $this->app['files']->deleteDirectory(storage_path('framework/testing/route-cache-'.getmypid()));
});

it('boots from a route cache at all, so the assertions below are about the cached image', function (): void {
    $image = applicationBootedFromRouteCache($this->app);

    expect($image->routesAreCached())->toBeTrue();
    expect($image['router']->getRoutes()->getByName('enrollments.store'))->not->toBeNull();
});

it('answers 401, not a redirect, to an anonymous caller with no Accept header (PW-05)', function (): void {
    $image = applicationBootedFromRouteCache($this->app);

    $route = $image['router']->getRoutes()->getByName('enrollments.store');

    if (! $route instanceof Route) {
        throw new RuntimeException('the cached route table has no enrollments.store');
    }

    // The stack the router hands the request: ForceJsonResponse has to be in it, from
    // bootstrap/app.php, because routes/api.php never runs on a cached image.
    expect($image['router']->gatherRouteMiddleware($route))->toContain(ForceJsonResponse::class);

    $response = $image->make(HttpKernel::class)->handle(
        Request::create('http://localhost/enrollments', 'POST'),
    );

    // A script that follows the redirect lands on an HTML login form and concludes the
    // endpoint moved. The API has no login page, so it says who it is talking to: nobody.
    expect($response->getStatusCode())->toBe(401);
    expect($response->headers->get('Content-Type'))->toContain('application/json');
});
