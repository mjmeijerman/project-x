<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\Auth;
use Vakproef\Catalog\Application\Query\PublishedCourses;

/**
 * The front door.
 *
 * A trainee who is already signed in is sent to their own courses: a landing page whose
 * first door is "log in" is a dead end for somebody who is logged in, and the demo's
 * whole point is that the loop closes without a second click.
 *
 * A visitor reads what this instance is, the two doors, the courses it offers and how
 * it works. Everything on it is a link - no javascript, no hover-only affordance - and
 * the courses are the same published rows the panel lists.
 */
final readonly class LandingController
{
    public function __construct(
        private PublishedCourses $courses,
        private Redirector $redirects,
    ) {}

    public function __invoke(): View|RedirectResponse
    {
        if (Auth::guard('trainee')->check()) {
            return $this->redirects->route('learner.courses.index');
        }

        return view('app', ['courses' => $this->courses->all()]);
    }
}
