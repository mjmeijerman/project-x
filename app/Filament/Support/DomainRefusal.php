<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Filament\Notifications\Notification;
use Vakproef\Shared\Application\Exception\DomainErrorPresenter;
use Vakproef\Shared\Domain\Exception\DomainRuleViolation;

/**
 * Turns a refused write into a danger notification, and only a refused write.
 *
 * The panel hides an action the aggregate would refuse (see CourseRules), so this is
 * the answer to what hiding cannot cover: two operators, a page rendered before the
 * other one changed the course. The catch names one interface, never Throwable, so a
 * bug still surfaces as the 500 it is.
 *
 * A refusal is presented by one mapping (DomainErrorPresenter), so the panel and the API
 * answer one sentence per code. An action that can say something more specific - "this
 * course has no title in English, here is the field" - decorates the notification
 * instead of replacing this path or inventing a second one.
 */
final class DomainRefusal
{
    /**
     * @param  callable(): void  $write
     * @param  (callable(Notification, DomainRuleViolation): Notification)|null  $decorate
     */
    public static function guard(callable $write, ?callable $decorate = null): void
    {
        try {
            $write();
        } catch (DomainRuleViolation $refusal) {
            // A violation is always presentable, so the sentence and the code are the
            // ones HTTP answers with: one mapping, two places it is read.
            $error = app(DomainErrorPresenter::class)->refusal($refusal);

            $notification = Notification::make()
                ->danger()
                ->title($error->message)
                ->body($error->code);

            if ($decorate !== null) {
                $notification = $decorate($notification, $refusal);
            }

            $notification->send();
        }
    }
}
