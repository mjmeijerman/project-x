<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Infrastructure;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\ServiceProvider;
use Vakproef\Shared\Application\Outbox;
use Vakproef\Shared\Application\TransactionManager;
use Vakproef\Shared\Infrastructure\CommandHandlerRegistry;
use Vakproef\Trainee\Application\Command\AcceptInvitation;
use Vakproef\Trainee\Application\Command\AcceptInvitationHandler;
use Vakproef\Trainee\Application\Command\ChangeTraineeTwoFactorMethod;
use Vakproef\Trainee\Application\Command\ChangeTraineeTwoFactorMethodHandler;
use Vakproef\Trainee\Application\Command\ClearTraineeTwoFactor;
use Vakproef\Trainee\Application\Command\ClearTraineeTwoFactorHandler;
use Vakproef\Trainee\Application\Command\EnrolTraineeTwoFactor;
use Vakproef\Trainee\Application\Command\EnrolTraineeTwoFactorHandler;
use Vakproef\Trainee\Application\Command\InviteTrainee;
use Vakproef\Trainee\Application\Command\InviteTraineeHandler;
use Vakproef\Trainee\Application\Command\RemoveTraineeAccount;
use Vakproef\Trainee\Application\Command\RemoveTraineeAccountHandler;
use Vakproef\Trainee\Application\Command\ResendInvitation;
use Vakproef\Trainee\Application\Command\ResendInvitationHandler;
use Vakproef\Trainee\Application\Command\ResetTraineePassword;
use Vakproef\Trainee\Application\Command\ResetTraineePasswordHandler;
use Vakproef\Trainee\Application\InvitationMailer;
use Vakproef\Trainee\Application\LearnerHistory;
use Vakproef\Trainee\Application\Listener\AcceptInvitationOnInvitationAcceptanceRequested;
use Vakproef\Trainee\Application\Listener\ChangeTraineeTwoFactorMethodOnTraineeTwoFactorMethodChangeRequested;
use Vakproef\Trainee\Application\Listener\ClearTraineeTwoFactorOnTraineeTwoFactorClearRequested;
use Vakproef\Trainee\Application\Listener\EnrolTraineeTwoFactorOnTraineeTwoFactorEnrolmentRequested;
use Vakproef\Trainee\Application\Listener\InviteTraineeOnTraineeInvitationRequested;
use Vakproef\Trainee\Application\Listener\RemoveTraineeAccountOnTraineeRemovalRequested;
use Vakproef\Trainee\Application\Listener\ResendInvitationOnInvitationResendRequested;
use Vakproef\Trainee\Application\Listener\ResetTraineePasswordOnTraineePasswordResetRequested;
use Vakproef\Trainee\Application\PasswordHasher;
use Vakproef\Trainee\Application\Query\FindInvitation;
use Vakproef\Trainee\Domain\Event\InvitationAcceptanceRequested;
use Vakproef\Trainee\Domain\Event\InvitationResendRequested;
use Vakproef\Trainee\Domain\Event\TraineeInvitationRequested;
use Vakproef\Trainee\Domain\Event\TraineePasswordResetRequested;
use Vakproef\Trainee\Domain\Event\TraineeRemovalRequested;
use Vakproef\Trainee\Domain\Event\TraineeTwoFactorClearRequested;
use Vakproef\Trainee\Domain\Event\TraineeTwoFactorEnrolmentRequested;
use Vakproef\Trainee\Domain\Event\TraineeTwoFactorMethodChangeRequested;
use Vakproef\Trainee\Domain\TraineeRepository;
use Vakproef\Trainee\Infrastructure\Console\RelayOutboxCommand;
use Vakproef\Trainee\Infrastructure\Mail\LaravelInvitationMailer;
use Vakproef\Trainee\Infrastructure\Mail\LaravelPasswordHasher;
use Vakproef\Trainee\Infrastructure\Persistence\DatabaseOutbox;
use Vakproef\Trainee\Infrastructure\Persistence\EloquentLearnerHistory;
use Vakproef\Trainee\Infrastructure\Persistence\EloquentTraineeRepository;
use Vakproef\Trainee\Infrastructure\Persistence\RepositoryInvitationFinder;
use Vakproef\Trainee\Infrastructure\Persistence\TraineeTransactionManager;

/**
 * The trainee context's own wiring: its handlers, its listeners, its mailer and its
 * outbox.
 *
 * Outbox and TransactionManager are bound per handler, not globally: the container
 * already resolves them to Enrollment's schema, and a global rebind here would move
 * another context's writes onto this one.
 */
final class TraineeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->afterResolving(CommandHandlerRegistry::class, function (CommandHandlerRegistry $registry): void {
            $registry->register(InviteTrainee::class, InviteTraineeHandler::class);
            $registry->register(AcceptInvitation::class, AcceptInvitationHandler::class);
            $registry->register(ResendInvitation::class, ResendInvitationHandler::class);
            $registry->register(ResetTraineePassword::class, ResetTraineePasswordHandler::class);
            $registry->register(RemoveTraineeAccount::class, RemoveTraineeAccountHandler::class);
            $registry->register(EnrolTraineeTwoFactor::class, EnrolTraineeTwoFactorHandler::class);
            $registry->register(ChangeTraineeTwoFactorMethod::class, ChangeTraineeTwoFactorMethodHandler::class);
            $registry->register(ClearTraineeTwoFactor::class, ClearTraineeTwoFactorHandler::class);
        });

        $this->app->when(InviteTraineeHandler::class)->needs(Outbox::class)->give(DatabaseOutbox::class);
        $this->app->when(InviteTraineeHandler::class)->needs(TransactionManager::class)->give(TraineeTransactionManager::class);
        $this->app->when(AcceptInvitationHandler::class)->needs(Outbox::class)->give(DatabaseOutbox::class);
        $this->app->when(AcceptInvitationHandler::class)->needs(TransactionManager::class)->give(TraineeTransactionManager::class);
        $this->app->when(ResendInvitationHandler::class)->needs(Outbox::class)->give(DatabaseOutbox::class);
        $this->app->when(ResendInvitationHandler::class)->needs(TransactionManager::class)->give(TraineeTransactionManager::class);
        $this->app->when(ResetTraineePasswordHandler::class)->needs(Outbox::class)->give(DatabaseOutbox::class);
        $this->app->when(ResetTraineePasswordHandler::class)->needs(TransactionManager::class)->give(TraineeTransactionManager::class);
        $this->app->when(RemoveTraineeAccountHandler::class)->needs(Outbox::class)->give(DatabaseOutbox::class);
        $this->app->when(RemoveTraineeAccountHandler::class)->needs(TransactionManager::class)->give(TraineeTransactionManager::class);

        // The second factor on a learner's row: same three writes, this context's
        // transaction and outbox. The factor itself is a Shared port, because both
        // doors must read a secret the same way.
        $this->app->when(EnrolTraineeTwoFactorHandler::class)->needs(Outbox::class)->give(DatabaseOutbox::class);
        $this->app->when(EnrolTraineeTwoFactorHandler::class)->needs(TransactionManager::class)->give(TraineeTransactionManager::class);
        $this->app->when(ChangeTraineeTwoFactorMethodHandler::class)->needs(Outbox::class)->give(DatabaseOutbox::class);
        $this->app->when(ChangeTraineeTwoFactorMethodHandler::class)->needs(TransactionManager::class)->give(TraineeTransactionManager::class);
        $this->app->when(ClearTraineeTwoFactorHandler::class)->needs(Outbox::class)->give(DatabaseOutbox::class);
        $this->app->when(ClearTraineeTwoFactorHandler::class)->needs(TransactionManager::class)->give(TraineeTransactionManager::class);

        $this->app->bind(TraineeRepository::class, EloquentTraineeRepository::class);
        $this->app->bind(FindInvitation::class, RepositoryInvitationFinder::class);
        $this->app->bind(InvitationMailer::class, LaravelInvitationMailer::class);
        $this->app->bind(PasswordHasher::class, LaravelPasswordHasher::class);
        $this->app->bind(LearnerHistory::class, EloquentLearnerHistory::class);
    }

    public function boot(): void
    {
        $dispatcher = $this->app->make(Dispatcher::class);

        $dispatcher->listen(TraineeInvitationRequested::class, InviteTraineeOnTraineeInvitationRequested::class);
        $dispatcher->listen(InvitationAcceptanceRequested::class, AcceptInvitationOnInvitationAcceptanceRequested::class);
        $dispatcher->listen(InvitationResendRequested::class, ResendInvitationOnInvitationResendRequested::class);
        $dispatcher->listen(TraineePasswordResetRequested::class, ResetTraineePasswordOnTraineePasswordResetRequested::class);
        $dispatcher->listen(TraineeRemovalRequested::class, RemoveTraineeAccountOnTraineeRemovalRequested::class);
        $dispatcher->listen(TraineeTwoFactorEnrolmentRequested::class, EnrolTraineeTwoFactorOnTraineeTwoFactorEnrolmentRequested::class);
        $dispatcher->listen(TraineeTwoFactorMethodChangeRequested::class, ChangeTraineeTwoFactorMethodOnTraineeTwoFactorMethodChangeRequested::class);
        $dispatcher->listen(TraineeTwoFactorClearRequested::class, ClearTraineeTwoFactorOnTraineeTwoFactorClearRequested::class);

        if ($this->app->runningInConsole()) {
            $this->commands([RelayOutboxCommand::class]);
        }
    }
}
