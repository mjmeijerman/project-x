<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Vakproef\Catalog\Domain\Content\ContentFields;
use Vakproef\Catalog\Domain\Event\ContentTranslationRequested;
use Vakproef\Catalog\Domain\Event\CourseCreationRequested;
use Vakproef\Catalog\Domain\Event\CoursePublicationRequested;
use Vakproef\Catalog\Domain\Event\ExamConfiguredRequested;
use Vakproef\Catalog\Domain\Event\LessonAdditionRequested;
use Vakproef\Catalog\Domain\Event\LessonDetailRequested;
use Vakproef\Catalog\Domain\Event\QuestionAuthoredRequested;
use Vakproef\Catalog\Domain\Quiz\SetOwner;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Id;

/**
 * The demo course: the whole Laravel crash course, bilingual, with a quiz per lesson and
 * a final exam.
 *
 * The content is files, not code - `database/seeders/content/{nl,en}/<order>-<slug>.md`
 * and `.../questions/<locale>/<order>-<slug>.json` - so a translator edits a lesson
 * without opening an editor, and the seeder is the thing that has to be clever.
 *
 * It seeds through the intent events, the same door the panel uses: a course that arrives
 * this way cannot be in a state the application itself could not have written. The ids are
 * derived from the code and the position, so a second run rewrites the same rows instead
 * of making a second course, which is what makes `make from-scratch` repeatable and what a
 * test asserts.
 */
final class DemoCourseSeeder extends Seeder
{
    /** The pass mark of this course's final exam, in percent. */
    private const PASS_MARK = 70;

    private const CONTENT = __DIR__.'/content';

    /** A fixed namespace, so the same code always produces the same uuids. */
    private const NAMESPACE = '6f1c9a55-58a2-5c4b-9e0f-7c2b1d3a4e60';

    /**
     * The three headings a lesson carries, per locale.
     *
     * A lesson file is written in the language it teaches, headings included: an English
     * lesson that says "## Uitleg" is the translation defect this map exists to keep out.
     * Adding a locale means adding its three heading names here - and the content lint
     * test fails first, because it reads the same files.
     *
     * @var array<string, array{objectives: string, body: string, done_when: string}>
     */
    private const SECTION_HEADINGS = [
        'nl' => ['objectives' => 'Wat je hier leert', 'body' => 'Uitleg', 'done_when' => 'Klaar als'],
        'en' => ['objectives' => 'What you learn here', 'body' => 'Explanation', 'done_when' => 'When you are done'],
    ];

    public function run(EventDispatcher $events): void
    {
        $course = $this->course();
        $code = (string) $course['code'];
        $courseId = self::id('course:'.$code);
        $now = new \DateTimeImmutable('now');

        if (! $this->exists($courseId)) {
            $events->dispatch(new CourseCreationRequested(
                Id::generate(),
                $now,
                $courseId,
                $code,
                (string) $course['title']['nl'],
            ));

            foreach ($this->lessons('nl') as $file => $lesson) {
                $events->dispatch(new LessonAdditionRequested(
                    Id::generate(),
                    $now,
                    $courseId,
                    self::lessonId($courseId, (int) $lesson['order']),
                    $lesson['title'],
                ));
            }
        }

        foreach (['nl', 'en'] as $locale) {
            foreach (['title', 'summary'] as $field) {
                $this->translate($events, $now, $courseId, ContentFields::COURSE, $courseId, $field, $locale, (string) $course[$field][$locale]);
            }

            foreach ($this->lessons($locale) as $lesson) {
                $lessonId = self::lessonId($courseId, (int) $lesson['order']);

                $this->translate($events, $now, $courseId, ContentFields::LESSON, $lessonId, 'title', $locale, $lesson['title']);
                $this->translate($events, $now, $courseId, ContentFields::LESSON, $lessonId, 'body', $locale, $lesson['body']);
                $this->translate($events, $now, $courseId, ContentFields::LESSON, $lessonId, 'objectives', $locale, $lesson['objectives']);
                $this->translate($events, $now, $courseId, ContentFields::LESSON, $lessonId, 'done_when', $locale, $lesson['done_when']);
            }
        }

        foreach ($this->lessons('nl') as $lesson) {
            $lessonId = self::lessonId($courseId, (int) $lesson['order']);

            if ((int) DB::connection('catalog')->table('course_lessons')->where('id', $lessonId->toString())->value('minutes') === (int) $lesson['minutes']) {
                continue;
            }

            $events->dispatch(new LessonDetailRequested(
                Id::generate(),
                $now,
                $courseId,
                $lessonId,
                (int) $lesson['minutes'],
            ));
        }

        $this->quizzes($events, $now, $courseId);
        $this->exam($events, $now, $courseId, (int) $course['pass_mark']);
        $this->publish($events, $now, $courseId);

        $this->command?->info(sprintf('Demo course "%s" seeded: %d lessons, a quiz per lesson and a %d-question final exam.', $course['title']['nl'], count($this->lessons('nl')), count($this->examQuestions('nl'))));
    }

    /**
     * One question set per lesson: the same three questions in both locales.
     */
    private function quizzes(EventDispatcher $events, \DateTimeImmutable $now, Id $courseId): void
    {
        foreach (array_keys($this->lessons('nl')) as $file) {
            $order = (int) basename($file);
            $lessonId = self::lessonId($courseId, $order);
            $translations = [];

            foreach (['nl', 'en'] as $locale) {
                $translations[$locale] = $this->questions($locale, $file);
            }

            foreach ($translations['nl'] as $position => $dutch) {
                $this->author(
                    $events,
                    $now,
                    $courseId,
                    SetOwner::LESSON,
                    $lessonId,
                    self::id(sprintf('question:%s:%d', $lessonId->toString(), $position)),
                    $dutch,
                    $translations['en'][$position] ?? $dutch,
                );
            }
        }
    }

    private function exam(EventDispatcher $events, \DateTimeImmutable $now, Id $courseId, int $passMark): void
    {
        $translations = [];

        foreach (['nl', 'en'] as $locale) {
            $translations[$locale] = $this->examQuestions($locale);
        }

        foreach ($translations['nl'] as $position => $dutch) {
            $this->author(
                $events,
                $now,
                $courseId,
                SetOwner::COURSE,
                $courseId,
                self::id(sprintf('exam:%s:%d', $courseId->toString(), $position)),
                $dutch,
                $translations['en'][$position] ?? $dutch,
            );
        }

        $stored = DB::connection('catalog')->table('catalog_question_sets')
            ->where('owner_type', SetOwner::COURSE)
            ->where('owner_id', $courseId->toString())
            ->value('pass_mark');

        if ($stored === null) {
            $events->dispatch(new ExamConfiguredRequested(Id::generate(), $now, $courseId, $passMark));
        }
    }

    /**
     * @param  array{prompt: string, options: list<string>, correct: int, explanation: string}  $dutch
     * @param  array{prompt: string, options: list<string>, correct: int, explanation: string}  $english
     */
    private function author(EventDispatcher $events, \DateTimeImmutable $now, Id $courseId, string $ownerType, Id $ownerId, Id $questionId, array $dutch, array $english): void
    {
        $options = [];

        foreach ($dutch['options'] as $index => $label) {
            $options[] = [
                'option_id' => self::id(sprintf('option:%s:%d', $questionId->toString(), $index))->toString(),
                'label' => [
                    'nl' => $label,
                    'en' => $english['options'][$index] ?? $label,
                ],
                'correct' => $index === $dutch['correct'],
            ];
        }

        $exists = DB::connection('catalog')->table('catalog_questions')->where('id', $questionId->toString())->exists();

        if ($exists) {
            return;
        }

        $events->dispatch(new QuestionAuthoredRequested(
            Id::generate(),
            $now,
            $courseId,
            $ownerType,
            $ownerId,
            $questionId,
            ['nl' => $dutch['prompt'], 'en' => $english['prompt']],
            ['nl' => $dutch['explanation'], 'en' => $english['explanation']],
            $options,
        ));
    }

    private function translate(EventDispatcher $events, \DateTimeImmutable $now, Id $courseId, string $type, Id $entityId, string $field, string $locale, string $value): void
    {
        if (trim($value) === '') {
            return;
        }

        // A value that is already there is not written again: a second run of the seeder
        // must leave the outbox, and the events the other contexts consume, untouched.
        $stored = DB::connection('catalog')->table('catalog_translations')
            ->where('entity_type', $type)
            ->where('entity_id', $entityId->toString())
            ->where('field', $field)
            ->where('locale', $locale)
            ->value('value');

        if (is_string($stored) && $stored === $value) {
            return;
        }

        $events->dispatch(new ContentTranslationRequested(Id::generate(), $now, $courseId, $type, $entityId, $field, $locale, $value));
    }

    /**
     * A course that is already published is left alone: publishing twice is a refusal, and
     * a seeder run is not the place to argue with the aggregate.
     */
    private function publish(EventDispatcher $events, \DateTimeImmutable $now, Id $courseId): void
    {
        $status = DB::connection('catalog')->table('courses')->where('id', $courseId->toString())->value('status');

        if ($status === 'published') {
            return;
        }

        $events->dispatch(new CoursePublicationRequested(Id::generate(), $now, $courseId));
    }

    private function exists(Id $courseId): bool
    {
        return DB::connection('catalog')->table('courses')->where('id', $courseId->toString())->exists();
    }

    /**
     * @return array<string, mixed>
     */
    private function course(): array
    {
        /** @var array<string, mixed> $course */
        $course = json_decode((string) file_get_contents(self::CONTENT.'/course.json'), true, 512, JSON_THROW_ON_ERROR);

        return $course;
    }

    /**
     * @return array<string, array{title: string, order: int, minutes: int, body: string, objectives: string, done_when: string}>
     */
    private function lessons(string $locale): array
    {
        $lessons = [];

        foreach (glob(sprintf('%s/%s/*.md', self::CONTENT, $locale)) ?: [] as $path) {
            $lessons[$path] = $this->lesson($path);
        }

        ksort($lessons);

        return $lessons;
    }

    /**
     * One lesson file: a small frontmatter for the numbers, three fixed sections for the text.
     *
     * The format is the one the source course already used, kept on purpose: a translator
     * gets a file they have seen before, and the parser stays a page of string handling
     * instead of a dependency.
     *
     * @return array{title: string, order: int, minutes: int, body: string, objectives: string, done_when: string}
     */
    private function lesson(string $path): array
    {
        $text = (string) file_get_contents($path);

        if (preg_match('/^---\n(.*?)\n---\n(.*)$/s', $text, $matches) !== 1) {
            throw new \RuntimeException(sprintf('%s has no frontmatter.', $path));
        }

        $meta = [];

        foreach (explode("\n", $matches[1]) as $line) {
            if (str_contains($line, ':')) {
                [$key, $value] = explode(':', $line, 2);
                $meta[trim($key)] = trim($value, " \t\"");
            }
        }

        $sections = $this->sections($matches[2]);
        $headings = self::SECTION_HEADINGS[$this->localeOf($path)] ?? self::SECTION_HEADINGS['nl'];

        return [
            'title' => (string) ($meta['title'] ?? ''),
            'order' => (int) ($meta['order'] ?? 0),
            'minutes' => max(1, (int) ($meta['minutes'] ?? 30)),
            'body' => (string) ($sections[$headings['body']] ?? ''),
            'objectives' => (string) ($sections[$headings['objectives']] ?? ''),
            'done_when' => (string) ($sections[$headings['done_when']] ?? ''),
        ];
    }

    /** The locale a content path is written in: the directory under the content root. */
    private function localeOf(string $path): string
    {
        return basename(dirname($path));
    }

    /**
     * @return array<string, string>
     */
    private function sections(string $body): array
    {
        $sections = [];
        $current = null;
        $buffer = [];

        foreach (preg_split('/\R/', $body) ?: [] as $line) {
            if (preg_match('/^##\s+(.+?)\s*$/', $line, $matches) === 1) {
                if ($current !== null) {
                    $sections[$current] = trim(implode("\n", $buffer));
                }

                $current = trim($matches[1]);
                $buffer = [];

                continue;
            }

            $buffer[] = $line;
        }

        if ($current !== null) {
            $sections[$current] = trim(implode("\n", $buffer));
        }

        return $sections;
    }

    /**
     * @return list<array{prompt: string, options: list<string>, correct: int, explanation: string}>
     */
    private function questions(string $locale, string $lessonPath): array
    {
        $path = sprintf('%s/questions/%s/%s.json', self::CONTENT, $locale, basename($lessonPath, '.md'));

        if (! is_file($path)) {
            return [];
        }

        /** @var list<array{prompt: string, options: list<string>, correct: int, explanation: string}> $questions */
        $questions = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        return $questions;
    }

    /**
     * @return list<array{prompt: string, options: list<string>, correct: int, explanation: string}>
     */
    private function examQuestions(string $locale): array
    {
        $path = sprintf('%s/exam/%s.json', self::CONTENT, $locale);

        /** @var list<array{prompt: string, options: list<string>, correct: int, explanation: string}> $questions */
        $questions = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        return $questions;
    }

    private static function lessonId(Id $courseId, int $order): Id
    {
        return self::id(sprintf('lesson:%s:%d', $courseId->toString(), $order));
    }

    /**
     * A uuid derived from its name, so a rerun lands on the same row.
     *
     * SHA-1 over a fixed namespace, which is how RFC 4122 names a uuid5 - except the
     * version nibble is set to 4, because that is the only shape `Id` accepts and a
     * second id type for one seeder would be a second identity in the domain.
     */
    private static function id(string $name): Id
    {
        $hex = substr(sha1(self::NAMESPACE.'|'.$name), 0, 32);
        $hex[12] = '4';
        $hex[16] = dechex((int) hexdec($hex[16]) & 0x3 | 0x8);

        return Id::fromString(vsprintf('%s-%s-%s-%s-%s', [
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12),
        ]));
    }
}
