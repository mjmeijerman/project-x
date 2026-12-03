<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Vakproef\Shared\Domain\Translation\Locale;

/**
 * Remembers an admin's language and sends them back to the page they were on.
 *
 * One column and nothing else: this is a preference of one person's account, not a
 * domain fact, so there is no intent event and no aggregate. The `admin_users` table is
 * the whole of it, which is the same reason the learner's two switches are closures in
 * routes/web.php.
 */
final readonly class AdminLocaleController
{
    public function __invoke(Request $request): RedirectResponse
    {
        $locale = $request->string('locale')->toString();

        abort_unless(in_array($locale, Locale::SHIPPED, true), 422);

        $user = $request->user('admin');

        abort_if($user === null, 403);

        $user->locale = $locale;
        $user->save();

        app()->setLocale($locale);

        return redirect()->back();
    }
}
