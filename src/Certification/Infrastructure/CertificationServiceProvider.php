<?php

declare(strict_types=1);

namespace Credentia\Certification\Infrastructure;

use Credentia\Certification\Application\Command\IssueCertificate;
use Credentia\Certification\Application\Command\IssueCertificateHandler;
use Credentia\Certification\Application\Command\RevokeCertificate;
use Credentia\Certification\Application\Command\RevokeCertificateHandler;
use Credentia\Certification\Application\CourseTitles;
use Credentia\Certification\Application\EventLedger;
use Credentia\Certification\Application\Listener\IssueCertificateOnEnrollmentCompleted;
use Credentia\Certification\Application\Listener\RevokeCertificateOnCertificateRevocationRequested;
use Credentia\Certification\Application\Query\FindCertificate;
use Credentia\Certification\Domain\Certificate;
use Credentia\Certification\Domain\CertificateNumbers;
use Credentia\Certification\Domain\CertificateRepository;
use Credentia\Certification\Domain\Event\CertificateRevocationRequested;
use Credentia\Certification\Infrastructure\Console\RelayOutboxCommand;
use Credentia\Certification\Infrastructure\Http\CertificatePolicy;
use Credentia\Certification\Infrastructure\Persistence\CertificationTransactionManager;
use Credentia\Certification\Infrastructure\Persistence\DatabaseOutbox;
use Credentia\Certification\Infrastructure\Persistence\EloquentCertificateRepository;
use Credentia\Certification\Infrastructure\Persistence\RepositoryCertificateFinder;
use Credentia\Certification\Infrastructure\Persistence\SequenceCertificateNumbers;
use Credentia\Certification\Infrastructure\Persistence\TableEventLedger;
use Credentia\Certification\Infrastructure\Projection\CourseTitleProjector;
use Credentia\Certification\Infrastructure\Projection\ProjectionCourseTitles;
use Credentia\Shared\Application\Outbox;
use Credentia\Shared\Application\TransactionManager;
use Credentia\Shared\Domain\Event\RehydratedEvent;
use Credentia\Shared\Infrastructure\CommandHandlerRegistry;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * The certification context's own wiring.
 *
 * Outbox and TransactionManager are bound per handler, not globally: the shared
 * container already resolves them to Enrollment's implementations, and a global rebind
 * here would quietly move another context's writes onto this schema.
 */
final class CertificationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->afterResolving(CommandHandlerRegistry::class, function (CommandHandlerRegistry $registry): void {
            $registry->register(IssueCertificate::class, IssueCertificateHandler::class);
            $registry->register(RevokeCertificate::class, RevokeCertificateHandler::class);
        });

        $this->app->when(IssueCertificateHandler::class)->needs(Outbox::class)->give(DatabaseOutbox::class);
        $this->app->when(IssueCertificateHandler::class)->needs(TransactionManager::class)->give(CertificationTransactionManager::class);
        $this->app->when(RevokeCertificateHandler::class)->needs(Outbox::class)->give(DatabaseOutbox::class);
        $this->app->when(RevokeCertificateHandler::class)->needs(TransactionManager::class)->give(CertificationTransactionManager::class);
        $this->app->when(CourseTitleProjector::class)->needs(TransactionManager::class)->give(CertificationTransactionManager::class);

        $this->app->bind(CertificateRepository::class, EloquentCertificateRepository::class);
        $this->app->bind(CertificateNumbers::class, SequenceCertificateNumbers::class);
        $this->app->bind(FindCertificate::class, RepositoryCertificateFinder::class);
        $this->app->bind(CourseTitles::class, ProjectionCourseTitles::class);
        $this->app->bind(EventLedger::class, TableEventLedger::class);
    }

    public function boot(): void
    {
        $dispatcher = $this->app->make(Dispatcher::class);

        $dispatcher->listen(RehydratedEvent::class, IssueCertificateOnEnrollmentCompleted::class);
        $dispatcher->listen(RehydratedEvent::class, CourseTitleProjector::class);
        $dispatcher->listen(CertificateRevocationRequested::class, RevokeCertificateOnCertificateRevocationRequested::class);

        Gate::policy(Certificate::class, CertificatePolicy::class);

        if ($this->app->runningInConsole()) {
            $this->commands([RelayOutboxCommand::class]);
        }
    }
}
