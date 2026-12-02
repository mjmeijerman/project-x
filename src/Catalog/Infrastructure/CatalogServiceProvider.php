<?php

declare(strict_types=1);

namespace Credentia\Catalog\Infrastructure;

use Credentia\Catalog\Application\Command\AddLesson;
use Credentia\Catalog\Application\Command\AddLessonHandler;
use Credentia\Catalog\Application\Command\ArchiveCourse;
use Credentia\Catalog\Application\Command\ArchiveCourseHandler;
use Credentia\Catalog\Application\Command\CreateCourse;
use Credentia\Catalog\Application\Command\CreateCourseHandler;
use Credentia\Catalog\Application\Command\PublishCourse;
use Credentia\Catalog\Application\Command\PublishCourseHandler;
use Credentia\Catalog\Application\Listener\AddLessonOnLessonAdditionRequested;
use Credentia\Catalog\Application\Listener\ArchiveCourseOnCourseArchivalRequested;
use Credentia\Catalog\Application\Listener\CreateCourseOnCourseCreationRequested;
use Credentia\Catalog\Application\Listener\PublishCourseOnCoursePublicationRequested;
use Credentia\Catalog\Application\Query\FindCourse;
use Credentia\Catalog\Domain\Course;
use Credentia\Catalog\Domain\CourseRepository;
use Credentia\Catalog\Domain\Event\CourseArchivalRequested;
use Credentia\Catalog\Domain\Event\CourseCreationRequested;
use Credentia\Catalog\Domain\Event\CoursePublicationRequested;
use Credentia\Catalog\Domain\Event\LessonAdditionRequested;
use Credentia\Catalog\Infrastructure\Console\RelayOutboxCommand;
use Credentia\Catalog\Infrastructure\Http\CoursePolicy;
use Credentia\Catalog\Infrastructure\Persistence\CatalogTransactionManager;
use Credentia\Catalog\Infrastructure\Persistence\DatabaseOutbox;
use Credentia\Catalog\Infrastructure\Persistence\EloquentCourseRepository;
use Credentia\Catalog\Infrastructure\Persistence\RepositoryCourseFinder;
use Credentia\Shared\Application\Outbox;
use Credentia\Shared\Application\TransactionManager;
use Credentia\Shared\Infrastructure\CommandHandlerRegistry;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * The catalog context's own wiring: its handlers, its listeners, its policy, and
 * the bindings that keep its outbox and its transaction on the catalog connection.
 *
 * The Outbox and TransactionManager ports are shared, so this provider binds them
 * *contextually* - only the catalog handlers get the catalog implementations.
 * A plain bind here would hand Enrollment's handlers the catalog outbox as soon as
 * a second context exists.
 */
final class CatalogServiceProvider extends ServiceProvider
{
    /**
     * @var list<class-string>
     */
    private const HANDLERS = [
        CreateCourseHandler::class,
        AddLessonHandler::class,
        PublishCourseHandler::class,
        ArchiveCourseHandler::class,
    ];

    public function register(): void
    {
        $this->app->afterResolving(CommandHandlerRegistry::class, function (CommandHandlerRegistry $registry): void {
            $registry->register(CreateCourse::class, CreateCourseHandler::class);
            $registry->register(AddLesson::class, AddLessonHandler::class);
            $registry->register(PublishCourse::class, PublishCourseHandler::class);
            $registry->register(ArchiveCourse::class, ArchiveCourseHandler::class);
        });

        $this->app->bind(CourseRepository::class, EloquentCourseRepository::class);
        $this->app->bind(FindCourse::class, RepositoryCourseFinder::class);

        foreach (self::HANDLERS as $handler) {
            $this->app->when($handler)->needs(Outbox::class)->give(DatabaseOutbox::class);
            $this->app->when($handler)->needs(TransactionManager::class)->give(CatalogTransactionManager::class);
        }
    }

    public function boot(): void
    {
        $this->app->make(Dispatcher::class)->listen(CourseCreationRequested::class, CreateCourseOnCourseCreationRequested::class);
        $this->app->make(Dispatcher::class)->listen(LessonAdditionRequested::class, AddLessonOnLessonAdditionRequested::class);
        $this->app->make(Dispatcher::class)->listen(CoursePublicationRequested::class, PublishCourseOnCoursePublicationRequested::class);
        $this->app->make(Dispatcher::class)->listen(CourseArchivalRequested::class, ArchiveCourseOnCourseArchivalRequested::class);

        Gate::policy(Course::class, CoursePolicy::class);

        if ($this->app->runningInConsole()) {
            $this->commands([RelayOutboxCommand::class]);
        }
    }
}
