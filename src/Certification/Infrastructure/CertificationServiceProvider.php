<?php

declare(strict_types=1);

namespace Vakproef\Certification\Infrastructure;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Vakproef\Certification\Application\Command\IssueCertificate;
use Vakproef\Certification\Application\Command\IssueCertificateHandler;
use Vakproef\Certification\Application\Command\RevokeCertificate;
use Vakproef\Certification\Application\Command\RevokeCertificateHandler;
use Vakproef\Certification\Application\CourseTitles;
use Vakproef\Certification\Application\EventLedger;
use Vakproef\Certification\Application\Listener\IssueCertificateOnEnrollmentCompleted;
use Vakproef\Certification\Application\Listener\RevokeCertificateOnCertificateRevocationRequested;
use Vakproef\Certification\Application\Query\FindCertificate;
use Vakproef\Certification\Application\Query\FindLearnerCertificates;
use Vakproef\Certification\Domain\Certificate;
use Vakproef\Certification\Domain\CertificateReferenceBytes;
use Vakproef\Certification\Domain\CertificateReferences;
use Vakproef\Certification\Domain\CertificateRepository;
use Vakproef\Certification\Domain\Event\CertificateRevocationRequested;
use Vakproef\Certification\Infrastructure\Console\RelayOutboxCommand;
use Vakproef\Certification\Infrastructure\Http\CertificatePolicy;
use Vakproef\Certification\Infrastructure\Persistence\CertificationTransactionManager;
use Vakproef\Certification\Infrastructure\Persistence\DatabaseOutbox;
use Vakproef\Certification\Infrastructure\Persistence\EloquentCertificateRepository;
use Vakproef\Certification\Infrastructure\Persistence\GeneratedCertificateReferences;
use Vakproef\Certification\Infrastructure\Persistence\RandomCertificateReferenceBytes;
use Vakproef\Certification\Infrastructure\Persistence\RepositoryCertificateFinder;
use Vakproef\Certification\Infrastructure\Persistence\RepositoryLearnerCertificates;
use Vakproef\Certification\Infrastructure\Persistence\TableEventLedger;
use Vakproef\Certification\Infrastructure\Projection\CourseTitleProjector;
use Vakproef\Certification\Infrastructure\Projection\ProjectionCourseTitles;
use Vakproef\Shared\Application\Outbox;
use Vakproef\Shared\Application\TransactionManager;
use Vakproef\Shared\Domain\Event\RehydratedEvent;
use Vakproef\Shared\Infrastructure\CommandHandlerRegistry;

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
        $this->app->bind(CertificateReferenceBytes::class, RandomCertificateReferenceBytes::class);
        $this->app->bind(CertificateReferences::class, GeneratedCertificateReferences::class);
        $this->app->bind(FindCertificate::class, RepositoryCertificateFinder::class);
        $this->app->bind(FindLearnerCertificates::class, RepositoryLearnerCertificates::class);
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
