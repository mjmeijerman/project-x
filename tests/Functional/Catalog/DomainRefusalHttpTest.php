<?php

declare(strict_types=1);

use App\Models\User;
use Credentia\Shared\Domain\Translation\Locale;
use Credentia\Shared\Domain\Translation\TranslationKey;
use Credentia\Shared\Infrastructure\Translation\TranslationOverrideWriter;

/*
 * The same two refusals over HTTP: 409, the domain code the API already promised, and
 * the sentence out of lang/<locale>/errors.php next to it.
 */

beforeEach(function (): void {
    emptyCatalogSchema();

    app()->setLocale('nl');
});

function courseIdForHttp(): string
{
    return (string) test()->actingAs(User::factory()->create())
        ->postJson('/courses', ['code' => 'BLS-2026', 'title' => 'Basic life support'])
        ->assertStatus(201)
        ->json('id');
}

it('answers publishing a course without lessons with 409 and the Dutch sentence', function (): void {
    $courseId = courseIdForHttp();

    $this->actingAs(User::factory()->create())
        ->postJson(sprintf('/courses/%s/publish', $courseId))
        ->assertStatus(409)
        ->assertJson([
            'error' => 'course_has_no_lessons',
            'message' => 'Deze cursus heeft nog geen lessen, dus er valt niets te publiceren.',
        ]);
});

it('answers adding a lesson to an archived course with 409 and the Dutch sentence', function (): void {
    $user = User::factory()->create();
    $courseId = (string) $this->actingAs($user)
        ->postJson('/courses', ['code' => 'BLS-2027', 'title' => 'Basic life support, advanced'])
        ->assertStatus(201)
        ->json('id');

    $this->actingAs($user)
        ->postJson(sprintf('/courses/%s/lessons', $courseId), ['title' => 'Hands only'])
        ->assertStatus(201);

    $this->actingAs($user)
        ->postJson(sprintf('/courses/%s/archive', $courseId))
        ->assertStatus(200);

    $this->actingAs($user)
        ->postJson(sprintf('/courses/%s/lessons', $courseId), ['title' => 'Too late'])
        ->assertStatus(409)
        ->assertJson([
            'error' => 'archived_course_cannot_be_edited',
            'message' => 'Deze cursus is gearchiveerd en kan niet meer worden gewijzigd.',
        ]);
});

it('answers in the language the instance is in, not in a hardcoded one', function (): void {
    $courseId = courseIdForHttp();

    app()->setLocale('en');

    $this->actingAs(User::factory()->create())
        ->postJson(sprintf('/courses/%s/publish', $courseId))
        ->assertStatus(409)
        ->assertJson([
            'error' => 'course_has_no_lessons',
            'message' => 'This course has no lessons yet, so there is nothing to publish.',
        ]);
});

it('lets the instance override the sentence, because the copy lives in the database and the lang files', function (): void {
    emptySharedSchema();

    app(TranslationOverrideWriter::class)->set(
        Locale::fromString('nl'),
        TranslationKey::fromString('errors.course_has_no_lessons'),
        'Deze cursus mist nog inhoud.',
    );

    $courseId = courseIdForHttp();

    $this->actingAs(User::factory()->create())
        ->postJson(sprintf('/courses/%s/publish', $courseId))
        ->assertStatus(409)
        ->assertJson([
            'error' => 'course_has_no_lessons',
            'message' => 'Deze cursus mist nog inhoud.',
        ]);
});
