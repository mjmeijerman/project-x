<?php

declare(strict_types=1);

use Vakproef\Catalog\Application\Command\AddLesson;
use Vakproef\Catalog\Application\Command\CreateCourse;
use Vakproef\Catalog\Application\Command\PublishCourse;
use Vakproef\Shared\Application\CommandBus;

beforeEach(function (): void {
    emptyCatalogSchema();
    emptyEnrollmentSchema();
    emptyTraineeSchema();
});

/**
 * One published course and one still in draft: the front door offers the first and not
 * the second, because "what we offer" and "what we are writing" are different questions.
 */
function landingCourses(): void
{
    $commands = app(CommandBus::class);

    $commands->dispatch(new CreateCourse(uuid(1), 'EHBO-2026', 'EHBO voor de praktijk', at('2026-01-01 09:00:00')));
    $commands->dispatch(new AddLesson(uuid(1), uuid(10), 'De hulpverleningsketen'));
    seedCourseContent(uuid(1)->toString());
    $commands->dispatch(new PublishCourse(uuid(1)));

    $commands->dispatch(new CreateCourse(uuid(2), 'BHV-2027', 'Nog in de maak', at('2026-01-02 09:00:00')));
}

it('offers the two doors, the published courses and the three steps to a visitor', function (): void {
    landingCourses();

    $response = $this->get('/');

    $response->assertOk()
        ->assertSee(__('app.door_courses'))
        ->assertSee(__('app.door_login'))
        ->assertSee('EHBO voor de praktijk')
        ->assertDontSee('Nog in de maak')
        ->assertSee(__('app.steps.invitation'))
        ->assertSee(__('app.steps.learn'))
        ->assertSee(__('app.steps.certificate'));

    // One h1, and two doors a keyboard can reach: a href, not a click handler.
    expect(substr_count((string) $response->getContent(), '<h1'))->toBe(1);
    $response->assertSee('href="'.route('learner.courses.index').'"', false)
        ->assertSee('href="'.route('login').'"', false);
});

it('sends a signed-in trainee to their own courses instead of the front door', function (): void {
    $trainee = aTrainee('anna@example.com', 'een-heel-lang-wachtwoord');

    $this->actingAs($trainee, 'trainee')
        ->get('/')
        ->assertRedirect(route('learner.courses.index'));
});
