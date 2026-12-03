<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use Vakproef\Shared\Application\Feature\EnabledFeatures;
use Vakproef\Shared\Domain\Feature\Feature;

/**
 * A page or list that only exists while its feature is on.
 *
 * Livewire calls mount{Trait}() before the component renders, so the refusal happens
 * before anything is read: a disabled feature is a 404, not an empty page and not a
 * greyed-out button. Hiding the navigation entry is the class's own job, with the
 * signature its base class asks for (a panel page takes no arguments, a resource page
 * takes parameters); both ask this trait's feature().
 *
 * Not a Blade @if: a hidden link is a hint, and this is the rule.
 */
trait GuardedByFeature
{
    public function mountGuardedByFeature(): void
    {
        abort_unless(app(EnabledFeatures::class)->isEnabled(static::feature()), 404);
    }

    abstract protected static function feature(): Feature;
}
