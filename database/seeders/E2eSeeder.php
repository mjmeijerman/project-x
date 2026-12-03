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
 * Two published courses and three invitations: Anna to the first course, Bram to the
 * second, and Carlijn to nothing at all, because the shell has to say something
 * sensible to a trainee who has no course yet. Everything else the journey does
 * happens in the browser. It seeds through the intent events, the same door the panel
 * uses, so the fixture cannot describe a state the application cannot reach on its own.
 *
 * The ids are constants and not freshly generated: the second trainee's test types the
 * first trainee's course url, and the browser test is not allowed to ask the database
 * what it is. A fixed id is also what makes a failing run reproducible.
 *
 * It refuses outside local and testing for the same reason the demo admin does: it
 * hands out a link to a real course.
 */
final class E2eSeeder extends Seeder
{
    public const EMAIL = 'anna@example.com';

    public const OTHER_EMAIL = 'bram@example.com';

    public const THIRD_EMAIL = 'carlijn@example.com';

    public const COURSE = 'EHBO voor de praktijk';

    public const OTHER_COURSE = 'Bedrijfshulpverlening op de werkvloer';

    /** The course Anna is invited to. */
    public const COURSE_ID = '00000000-0000-4000-8000-00000000c001';

    /** The course Bram is invited to. */
    public const OTHER_COURSE_ID = '00000000-0000-4000-8000-00000000c002';

    /** @var list<string> */
    public const LESSONS = ['De hulpverleningsketen', 'Reanimatie bij een volwassene'];

    public function run(EventDispatcher $events): void
    {
        if (! in_array(app()->environment(), ['local', 'testing'], true)) {
            $this->command?->error(sprintf('Refusing: the journey seeder is for local and testing only, not %s.', app()->environment()));

            return;
        }

        $this->emptyCatcher();

        $now = new \DateTimeImmutable('now');

        $this->publishedCourse($events, $now, self::course(self::COURSE_ID), 'EHBO-E2E', self::COURSE);
        $this->publishedCourse($events, $now, self::course(self::OTHER_COURSE_ID), 'BHV-E2E', self::OTHER_COURSE);

        $this->invite($events, $now, 1, 'Anna de Vries', self::EMAIL, self::COURSE_ID);
        $this->invite($events, $now, 2, 'Bram Jansen', self::OTHER_EMAIL, self::OTHER_COURSE_ID);
        // No course: an invitation alone, so the journey can see the empty state.
        $this->invite($events, $now, 3, 'Carlijn Visser', self::THIRD_EMAIL, null);

        $this->command?->info(sprintf(
            'Seeded two published courses and invitations for %s, %s and %s.',
            self::EMAIL,
            self::OTHER_EMAIL,
            self::THIRD_EMAIL,
        ));
    }

    /**
     * Mails from an earlier run address a database that has since been reseeded, so their
     * tokens are dead links and a journey that picked one would test the 404 page. Empty
     * the catcher once, here, rather than teaching the browser test to guess which mail is
     * current. A missing catcher is not an error: the invitations are still seeded.
     */
    private function emptyCatcher(): void
    {
        $context = stream_context_create(['http' => ['method' => 'DELETE', 'timeout' => 2, 'ignore_errors' => true]]);

        @file_get_contents('http://mailpit:8025/api/v1/messages', false, $context);
    }

    private function publishedCourse(EventDispatcher $events, \DateTimeImmutable $now, Id $courseId, string $code, string $title): void
    {
        $events->dispatch(new CourseCreationRequested(Id::generate(), $now, $courseId, $code, $title));

        foreach (self::LESSONS as $lesson) {
            $events->dispatch(new LessonAdditionRequested(Id::generate(), $now, $courseId, Id::generate(), $lesson));
        }

        $events->dispatch(new CoursePublicationRequested(Id::generate(), $now, $courseId));
    }

    private function invite(EventDispatcher $events, \DateTimeImmutable $now, int $number, string $name, string $email, ?string $courseId): void
    {
        $events->dispatch(new TraineeInvitationRequested(
            Id::generate(),
            $now,
            Id::fromString(sprintf('00000000-0000-4000-8000-0000000b00%02d', $number)),
            $name,
            $email,
            $courseId === null ? null : self::course($courseId),
            // The seat is reserved before the mail goes out: Enrollment learns about it
            // from the fact event and never asks for one.
            $courseId === null ? null : Id::fromString(sprintf('00000000-0000-4000-8000-0000000e00%02d', $number)),
        ));
    }

    private static function course(string $id): Id
    {
        return Id::fromString($id);
    }
}
