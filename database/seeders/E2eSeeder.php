<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Vakproef\Catalog\Domain\Event\CourseCreationRequested;
use Vakproef\Catalog\Domain\Event\CoursePublicationRequested;
use Vakproef\Catalog\Domain\Event\LessonAdditionRequested;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Id;
use Vakproef\Trainee\Domain\Event\TraineeInvitationRequested;

/**
 * The state a browser journey needs before it can be about the trainee.
 *
 * A course with two lessons, published, and an invitation to it: everything else the
 * journey does happens in the browser. It seeds through the intent events, the same
 * door the panel uses, so the fixture cannot describe a state the application cannot
 * reach on its own.
 *
 * It refuses outside local and testing for the same reason the demo admin does: it
 * hands out a link to a real course.
 */
final class E2eSeeder extends Seeder
{
    public const EMAIL = 'anna@example.com';

    public const COURSE = 'EHBO voor de praktijk';

    public function run(EventDispatcher $events): void
    {
        if (! in_array(app()->environment(), ['local', 'testing'], true)) {
            $this->command?->error(sprintf('Refusing: the journey seeder is for local and testing only, not %s.', app()->environment()));

            return;
        }

        $now = new \DateTimeImmutable('now');
        $courseId = Id::generate();

        $events->dispatch(new CourseCreationRequested(Id::generate(), $now, $courseId, 'EHBO-E2E', self::COURSE));

        foreach (['De hulpverleningsketen', 'Reanimatie bij een volwassene'] as $title) {
            $events->dispatch(new LessonAdditionRequested(Id::generate(), $now, $courseId, Id::generate(), $title));
        }

        $events->dispatch(new CoursePublicationRequested(Id::generate(), $now, $courseId));

        $events->dispatch(new TraineeInvitationRequested(
            Id::generate(),
            $now,
            Id::generate(),
            'Anna de Vries',
            self::EMAIL,
            $courseId,
            Id::generate(),
        ));

        $this->command?->info(sprintf('Seeded a published course and an invitation for %s.', self::EMAIL));
    }
}
