<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Vakproef\Catalog\Domain\Content\ContentFields;
use Vakproef\Catalog\Domain\Event\ContentTranslationRequested;
use Vakproef\Catalog\Domain\Event\CourseCreationRequested;
use Vakproef\Catalog\Domain\Event\CoursePublicationRequested;
use Vakproef\Catalog\Domain\Event\ExamConfiguredRequested;
use Vakproef\Catalog\Domain\Event\LessonAdditionRequested;
use Vakproef\Catalog\Domain\Event\QuestionAuthoredRequested;
use Vakproef\Catalog\Domain\Quiz\SetOwner;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Account\TwoFactorMethod;
use Vakproef\Shared\Domain\Event\AppearanceChangeRequested;
use Vakproef\Shared\Domain\Id;
use Vakproef\Shared\Domain\Instance\Instance;
use Vakproef\Shared\Domain\Theme\ThemeTokens;
use Vakproef\Shared\Infrastructure\Account\DemoTwoFactor;
use Vakproef\Trainee\Domain\Event\TraineeInvitationRequested;
use Vakproef\Trainee\Domain\Event\TraineeTwoFactorEnrolmentRequested;

/**
 * The state a browser journey needs before it can be about the trainee.
 *
 * Three published courses and four invitations: Anna to the first course, Bram to the
 * second, Carlijn to nothing at all (the shell has to say something sensible to a trainee
 * who has no course yet), and Daan to a third course whose last lesson carries a task
 * list, because the checklist needs lessons a trainee can actually reach. Everything else
 * the journey does happens in the browser. It seeds through the intent events, the same
 * door the panel uses, so the fixture cannot describe a state the application cannot
 * reach on its own.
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

    public const CHECKLIST_EMAIL = 'daan@example.com';

    public const COURSE = 'EHBO voor de praktijk';

    public const OTHER_COURSE = 'Bedrijfshulpverlening op de werkvloer';

    /** The course Anna is invited to. */
    public const COURSE_ID = '00000000-0000-4000-8000-00000000c001';

    /** The course Bram is invited to. */
    public const OTHER_COURSE_ID = '00000000-0000-4000-8000-00000000c002';

    public const CHECKLIST_COURSE = 'Veiligheid op de werkvloer';

    /** The course Daan is invited to: three lessons, and a checklist on the last one. */
    public const CHECKLIST_COURSE_ID = '00000000-0000-4000-8000-00000000c003';

    /** @var list<string> */
    public const CHECKLIST_LESSONS = ['De eerste stappen', 'De tweede stap', 'Opdrachten voor de dienst'];

    /**
     * The tasks of the last lesson, in the order the browser journey ticks two of them.
     *
     * @var list<string>
     */
    public const CHECKLIST_TASKS = ['Handschoenen aantrekken', 'De plek veilig stellen', '112 bellen'];

    /** @var list<string> */
    public const LESSONS = ['De hulpverleningsketen', 'Reanimatie bij een volwassene'];

    /**
     * The one question every set in the journey asks, in both locales. The first option is
     * the right one, so the browser test answers the way a trainee would: by reading labels.
     *
     * @var array{prompt: array<string, string>, explanation: array<string, string>, options: list<array<string, string>>}
     */
    public const LESSON_QUESTION = [
        'prompt' => [
            'nl' => 'Wat doe je eerst bij een slachtoffer?',
            'en' => 'What do you do first with a casualty?',
        ],
        'explanation' => [
            'nl' => 'Eerst kijk je of de plek veilig is, dan pas help je.',
            'en' => 'You check that the place is safe first, and only then help.',
        ],
        'options' => [
            ['nl' => 'De plek veilig maken.', 'en' => 'Make the place safe.'],
            ['nl' => 'Direct beginnen met reanimeren.', 'en' => 'Start compressions straight away.'],
        ],
    ];

    public function run(EventDispatcher $events): void
    {
        if (! in_array(app()->environment(), ['local', 'testing'], true)) {
            $this->command?->error(sprintf('Refusing: the journey seeder is for local and testing only, not %s.', app()->environment()));

            return;
        }

        $this->emptyCatcher();

        $now = new \DateTimeImmutable('now');

        $this->brand($events, $now);

        $this->publishedCourse($events, $now, self::course(self::COURSE_ID), 'EHBO-E2E', self::COURSE);
        $this->publishedCourse($events, $now, self::course(self::OTHER_COURSE_ID), 'BHV-E2E', self::OTHER_COURSE);
        $this->checklistCourse($events, $now);

        $this->invite($events, $now, 1, 'Anna de Vries', self::EMAIL, self::COURSE_ID);
        $this->invite($events, $now, 2, 'Bram Jansen', self::OTHER_EMAIL, self::OTHER_COURSE_ID);
        // No course: an invitation alone, so the journey can see the empty state.
        $this->invite($events, $now, 3, 'Carlijn Visser', self::THIRD_EMAIL, null);
        // The checklist journey: a course whose lessons can all be reached.
        $this->invite($events, $now, 4, 'Daan de Wit', self::CHECKLIST_EMAIL, self::CHECKLIST_COURSE_ID);

        $this->enrolSecondFactor($events, $now, 1, self::EMAIL);
        $this->enrolSecondFactor($events, $now, 2, self::OTHER_EMAIL);
        $this->enrolSecondFactor($events, $now, 3, self::THIRD_EMAIL);

        $this->command?->info(sprintf(
            'Seeded an appearance with a logo, three published courses and invitations for %s, %s, %s and %s.',
            self::EMAIL,
            self::OTHER_EMAIL,
            self::THIRD_EMAIL,
            self::CHECKLIST_EMAIL,
        ));
    }

    /**
     * An instance with a brand mark, saved through the same intent event the panel's
     * Save button dispatches.
     *
     * The journey reads the logo out of the header, so the fixture has to put one there:
     * a deployment without a logo is a supported state, and a screenshot of it proves
     * nothing about the logo. The mark is drawn in the instance's own primary colour, so
     * the picture follows the tokens it is meant to illustrate.
     */
    private function brand(EventDispatcher $events, \DateTimeImmutable $now): void
    {
        $instance = app(Instance::class);
        $path = sprintf('brand/%s/logo-128.png', $instance->slug);

        // The favicon renditions come from the same mark, so the panel's tab icon and
        // the header show one brand instead of two.
        foreach ([32, 96, 128, 180] as $height) {
            Storage::disk('public')->put(sprintf('brand/%s/logo-%d.png', $instance->slug, $height), $this->brandMark());
        }

        $events->dispatch(new AppearanceChangeRequested(
            Id::generate(),
            $now,
            $instance->slug,
            ThemeTokens::fromArray(array_merge(config('theme'), ['logo' => $path])),
        ));
    }

    private function brandMark(): string
    {
        $width = 512;
        $height = 128;
        $image = imagecreatetruecolor($width, $height);

        [$red, $green, $blue] = array_map(
            static fn (string $piece): int => (int) hexdec($piece),
            str_split(ltrim((string) config('theme.primary'), '#'), 2),
        );

        $background = (int) imagecolorallocate($image, $red, $green, $blue);
        $mark = (int) imagecolorallocate($image, 255, 255, 255);

        imagefilledrectangle($image, 0, 0, $width, $height, $background);
        imagefilledrectangle($image, 24, 40, 136, 88, $mark);

        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        imagedestroy($image);

        return $png;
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

        foreach (['nl', 'en'] as $locale) {
            $events->dispatch(new ContentTranslationRequested(Id::generate(), $now, $courseId, ContentFields::COURSE, $courseId, 'title', $locale, $title));
            $events->dispatch(new ContentTranslationRequested(Id::generate(), $now, $courseId, ContentFields::COURSE, $courseId, 'summary', $locale, sprintf('%s — %s', $title, $locale === 'nl' ? 'een korte cursus voor de journey.' : 'a short course for the journey.')));
        }

        foreach (self::LESSONS as $lesson) {
            $id = Id::generate();

            $events->dispatch(new LessonAdditionRequested(Id::generate(), $now, $courseId, $id, $lesson));

            foreach (['nl', 'en'] as $locale) {
                $events->dispatch(new ContentTranslationRequested(Id::generate(), $now, $courseId, ContentFields::LESSON, $id, 'title', $locale, $lesson));
                $events->dispatch(new ContentTranslationRequested(Id::generate(), $now, $courseId, ContentFields::LESSON, $id, 'body', $locale, $locale === 'nl' ? 'Korte uitleg voor de journey.' : 'A short explanation for the journey.'));
            }

            $this->question($events, $now, $courseId, SetOwner::LESSON, $id, self::LESSON_QUESTION, 'lesson');
        }

        // The exam asks the same question twice with its own ids, so two answers are
        // needed to pass and one right answer alone is not enough.
        foreach ([1, 2] as $number) {
            $this->question($events, $now, $courseId, SetOwner::COURSE, $courseId, self::LESSON_QUESTION, 'exam '.$number);
        }

        $events->dispatch(new ExamConfiguredRequested(Id::generate(), $now, $courseId, 70));

        $events->dispatch(new CoursePublicationRequested(Id::generate(), $now, $courseId));
    }

    /**
     * A third course, for the checklist: two plain lessons and one that carries a task list.
     *
     * It is a course of its own and not a third lesson on Anna's, because the other journeys
     * count Anna's lessons down from two, and a fixture that a rule of thumb can break is
     * not a fixture. The first two lessons have no quiz on purpose: the button that marks a
     * lesson done is then the only way on, and that is what gets the browser to lesson three
     * without answering anything.
     */
    private function checklistCourse(EventDispatcher $events, \DateTimeImmutable $now): void
    {
        $courseId = self::course(self::CHECKLIST_COURSE_ID);

        $events->dispatch(new CourseCreationRequested(Id::generate(), $now, $courseId, 'CHECK-E2E', self::CHECKLIST_COURSE));

        foreach (['nl', 'en'] as $locale) {
            $events->dispatch(new ContentTranslationRequested(Id::generate(), $now, $courseId, ContentFields::COURSE, $courseId, 'title', $locale, self::CHECKLIST_COURSE));
            $events->dispatch(new ContentTranslationRequested(Id::generate(), $now, $courseId, ContentFields::COURSE, $courseId, 'summary', $locale, sprintf('%s — %s', self::CHECKLIST_COURSE, $locale === 'nl' ? 'een korte cursus met een afvinklijst.' : 'a short course with a checklist.')));
        }

        foreach (self::CHECKLIST_LESSONS as $position => $title) {
            $lessonId = self::deterministic('e2e-checklist-lesson:'.$position);

            $events->dispatch(new LessonAdditionRequested(Id::generate(), $now, $courseId, $lessonId, $title));

            foreach (['nl', 'en'] as $locale) {
                $events->dispatch(new ContentTranslationRequested(Id::generate(), $now, $courseId, ContentFields::LESSON, $lessonId, 'title', $locale, $title));
                $events->dispatch(new ContentTranslationRequested(Id::generate(), $now, $courseId, ContentFields::LESSON, $lessonId, 'body', $locale, $this->checklistBody($position, $locale)));
            }
        }

        foreach ([1, 2] as $number) {
            $this->question($events, $now, $courseId, SetOwner::COURSE, $courseId, self::LESSON_QUESTION, 'checklist exam '.$number);
        }

        $events->dispatch(new ExamConfiguredRequested(Id::generate(), $now, $courseId, 70));

        $events->dispatch(new CoursePublicationRequested(Id::generate(), $now, $courseId));
    }

    /**
     * The body of one lesson of the checklist course: the last one is a task list.
     */
    private function checklistBody(int $position, string $locale): string
    {
        if ($position !== 2) {
            return $locale === 'nl' ? 'Korte uitleg voor de journey.' : 'A short explanation for the journey.';
        }

        $tasks = $locale === 'nl'
            ? self::CHECKLIST_TASKS
            : ['Put on gloves', 'Make the place safe', 'Call 112'];

        return $locale === 'nl'
            ? "## Opdrachten\n\nWerk deze stappen af voordat je verder gaat.\n\n- [ ] ".implode("\n- [ ] ", $tasks)
            : "## Assignments\n\nWork through these steps before you continue.\n\n- [ ] ".implode("\n- [ ] ", $tasks);
    }

    /**
     * One question, two options, one of them right: enough for a journey that has to answer
     * it, and small enough that a wrong answer is visible in the score.
     *
     * @param  array{prompt: array<string, string>, explanation: array<string, string>, options: list<array<string, string>>}  $question
     */
    private function question(EventDispatcher $events, \DateTimeImmutable $now, Id $courseId, string $ownerType, Id $ownerId, array $question, string $suffix): void
    {
        $options = [];

        foreach ($question['options'] as $index => $labels) {
            $options[] = [
                'option_id' => self::deterministic(sprintf('e2e-option:%s:%s:%d', $ownerId->toString(), $suffix, $index))->toString(),
                'label' => $labels,
                'correct' => $index === 0,
            ];
        }

        $events->dispatch(new QuestionAuthoredRequested(
            Id::generate(),
            $now,
            $courseId,
            $ownerType,
            $ownerId,
            self::deterministic(sprintf('e2e-question:%s:%s', $ownerId->toString(), $suffix)),
            $question['prompt'],
            $question['explanation'],
            $options,
        ));
    }

    private static function deterministic(string $seed): Id
    {
        $hex = substr(sha1(self::class.'|'.$seed), 0, 32);
        // Version 4 and the RFC 4122 variant, because Id accepts only that shape; the rest
        // of the id is derived from the seed, so a reseed produces the same ids.
        $hex[12] = '4';
        $hex[16] = '8';

        return Id::fromString(vsprintf('%s-%s-%s-%s-%s', [
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12),
        ]));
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
            // The title travels with the id: the seat notice names the course, and the
            // trainee context may not read this one's catalogue to find it out.
            $courseId === null ? null : match ($courseId) {
                self::COURSE_ID => self::COURSE,
                self::OTHER_COURSE_ID => self::OTHER_COURSE,
                self::CHECKLIST_COURSE_ID => self::CHECKLIST_COURSE,
                default => throw new RuntimeException('no title for the course this invitee is given'),
            },
        ));
    }

    /**
     * The three invitees already have their second factor, through the same intent event
     * the enrolment page dispatches, with the key DemoTwoFactor derives from the address.
     *
     * Without it the journey would have to enrol first and then sign in, and the thing it
     * exists to prove - that a person who is invited reaches her course - would be buried
     * under a fixture step. The printed key is what the browser test types; a code is
     * never printed, because a code in a log line is a code somebody else can use.
     */
    private function enrolSecondFactor(EventDispatcher $events, \DateTimeImmutable $now, int $number, string $email): void
    {
        $key = DemoTwoFactor::keyFor($email);

        $events->dispatch(new TraineeTwoFactorEnrolmentRequested(
            Id::generate(),
            $now,
            sprintf('00000000-0000-4000-8000-0000000b00%02d', $number),
            TwoFactorMethod::App,
            $key,
            $now,
            DemoTwoFactor::recoveryCodeHashes(),
        ));

        $this->command?->line(sprintf('Second factor for %s: key %s, %s', $email, $key, DemoTwoFactor::uri($email)));
    }

    private static function course(string $id): Id
    {
        return Id::fromString($id);
    }
}
