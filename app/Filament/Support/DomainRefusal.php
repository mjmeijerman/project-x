<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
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
 *
 * `guard()` answers whether the write happened, and `guardOrHalt()` is the same thing for
 * a Filament action: a swallowed refusal looks exactly like a success to the action, which
 * then shows its own `successNotificationTitle` over the danger toast - "De uitnodiging is
 * verstuurd." for an invitation that was refused and mailed nothing. The guard cannot stop
 * that on its own (`Outbox::retry()` is a Livewire method, not an action, and a Halt there
 * is a 500), so an action that reports success has to say which of the two it wanted.
 */
final class DomainRefusal
{
    /**
     * @param  callable(): void  $write
     * @param  (callable(Notification, DomainRuleViolation): Notification)|null  $decorate
     */
    public static function guard(callable $write, ?callable $decorate = null): bool
    {
        try {
            $write();

            return true;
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

            return false;
        }
    }

    /**
     * The same, for a Filament action: the danger toast is the whole answer, so the action
     * is halted before it can claim the work was done.
     *
     * @param  callable(): void  $write
     * @param  (callable(Notification, DomainRuleViolation): Notification)|null  $decorate
     */
    public static function guardOrHalt(callable $write, ?callable $decorate = null): void
    {
        if (! self::guard($write, $decorate)) {
            throw new Halt;
        }
    }
}
