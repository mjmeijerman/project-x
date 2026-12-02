<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Infrastructure;

use Vakproef\Catalog\Application\Command\AddLesson;
use Vakproef\Catalog\Application\Command\AddLessonHandler;
use Vakproef\Catalog\Application\Command\ArchiveCourse;
use Vakproef\Catalog\Application\Command\ArchiveCourseHandler;
use Vakproef\Catalog\Application\Command\CreateCourse;
use Vakproef\Catalog\Application\Command\CreateCourseHandler;
use Vakproef\Catalog\Application\Command\PublishCourse;
use Vakproef\Catalog\Application\Command\PublishCourseHandler;
use Vakproef\Catalog\Application\Listener\AddLessonOnLessonAdditionRequested;
use Vakproef\Catalog\Application\Listener\ArchiveCourseOnCourseArchivalRequested;
use Vakproef\Catalog\Application\Listener\CreateCourseOnCourseCreationRequested;
use Vakproef\Catalog\Application\Listener\PublishCourseOnCoursePublicationRequested;
use Vakproef\Catalog\Application\Query\FindCourse;
use Vakproef\Catalog\Domain\Course;
use Vakproef\Catalog\Domain\CourseRepository;
use Vakproef\Catalog\Domain\Event\CourseArchivalRequested;
use Vakproef\Catalog\Domain\Event\CourseCreationRequested;
use Vakproef\Catalog\Domain\Event\CoursePublicationRequested;
use Vakproef\Catalog\Domain\Event\LessonAdditionRequested;
use Vakproef\Catalog\Infrastructure\Console\RelayOutboxCommand;
use Vakproef\Catalog\Infrastructure\Http\CoursePolicy;
use Vakproef\Catalog\Infrastructure\Persistence\CatalogTransactionManager;
use Vakproef\Catalog\Infrastructure\Persistence\DatabaseOutbox;
use Vakproef\Catalog\Infrastructure\Persistence\EloquentCourseRepository;
use Vakproef\Catalog\Infrastructure\Persistence\RepositoryCourseFinder;
use Vakproef\Shared\Application\Outbox;
use Vakproef\Shared\Application\TransactionManager;
use Vakproef\Shared\Infrastructure\CommandHandlerRegistry;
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
