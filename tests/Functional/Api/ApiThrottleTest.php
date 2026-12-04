<?php

declare(strict_types=1);

use App\Http\Support\ApiAbilities;

/*
 * The API's budget, and what a caller learns when it runs out.
 *
 * A token is a name and gets a minute of its own. A request without one is only an
 * address and gets a smaller budget. And a well-formed string that was never issued is
 * free to invent, so every caller also counts against a ceiling per address - otherwise
 * the 401 for an unknown token would be the cheapest flood on the instance.
 *
 * The 429 has to arrive with a Retry-After, because a client that cannot read it can only
 * guess when to come back. The numbers are lowered here rather than in config: the test is
 * about the buckets, and 300 requests would be a slow way to say 6.
 */

beforeEach(function (): void {
    emptyCatalogSchema();
});

it('counts a caller with a token against that token', function (): void {
    config(['api.throttle.per_token' => 5]);

    $token = apiToken(anAdmin(), [ApiAbilities::COURSES_WRITE]);

    // An invalid payload: the request is refused by validation, so the budget is spent
    // without writing anything, and the count is the only thing under test here.
    for ($attempt = 1; $attempt <= 5; $attempt++) {
        withApiToken($token)
            ->postJson('/courses', ['title' => 'Basic life support'])
            ->assertStatus(422);
    }

    $refused = withApiToken($token)
        ->postJson('/courses', ['title' => 'Basic life support'])
        ->assertStatus(429);

    expect($refused->headers->get('Retry-After'))->not->toBeNull()
        ->and((int) $refused->headers->get('Retry-After'))->toBeGreaterThan(0);
});

it('gives a second token its own budget', function (): void {
    config(['api.throttle.per_token' => 3]);

    $spent = apiToken(anAdmin(), [ApiAbilities::COURSES_WRITE]);

    for ($attempt = 1; $attempt <= 3; $attempt++) {
        withApiToken($spent)->postJson('/courses', ['title' => 'Basic life support']);
    }

    withApiToken($spent)->postJson('/courses', ['title' => 'Basic life support'])->assertStatus(429);

    withApiToken(apiToken(anAdmin('tweede@example.com'), [ApiAbilities::COURSES_WRITE]))
        ->postJson('/courses', ['title' => 'Basic life support'])
        ->assertStatus(422);
});

it('counts a caller without a token against its address', function (): void {
    config(['api.throttle.per_ip' => 3]);

    for ($attempt = 1; $attempt <= 3; $attempt++) {
        $this->flushHeaders();
        app('auth')->forgetGuards();

        $this->postJson('/enrollments', [])->assertStatus(401);
    }

    $this->flushHeaders();
    app('auth')->forgetGuards();

    $this->postJson('/enrollments', [])
        ->assertStatus(429)
        ->assertHeader('Retry-After');
});

it('does not make a flood of invented tokens free', function (): void {
    config(['api.throttle.per_ip_ceiling' => 3]);

    for ($attempt = 1; $attempt <= 3; $attempt++) {
        // A different string each time, each shaped like a token and none of them issued:
        // the token bucket is fresh every time, the address is not.
        withApiToken(sprintf('%d|%s', $attempt, str_repeat('b', 40)))
            ->postJson('/enrollments', [])
            ->assertStatus(401);
    }

    withApiToken('9|'.str_repeat('c', 40))
        ->postJson('/enrollments', [])
        ->assertStatus(429);
});
