<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Credentia\Shared\Application\Exception\DomainErrorPresenter;
use Credentia\Shared\Domain\Exception\DomainRuleViolation;
use Filament\Notifications\Notification;

/**
 * Turns a refused write into a danger notification, and only a refused write.
 *
 * The panel hides an action the aggregate would refuse (see CourseRules), so this is
 * the answer to what hiding cannot cover: two operators, a page rendered before the
 * other one changed the course. The catch names one interface, never Throwable, so a
 * bug still surfaces as the 500 it is.
 */
final class DomainRefusal
{
    /**
     * @param  callable(): void  $write
     */
    public static function guard(callable $write): void
    {
        try {
            $write();
        } catch (DomainRuleViolation $refusal) {
            // A violation is always presentable, so the sentence and the code are the
            // ones HTTP answers with: one mapping, two places it is read.
            $error = app(DomainErrorPresenter::class)->refusal($refusal);

            Notification::make()
                ->danger()
                ->title($error->message)
                ->body($error->code)
                ->send();
        }
    }
}
