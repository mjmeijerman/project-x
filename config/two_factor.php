<?php

declare(strict_types=1);

/*
 * Where the second factor keeps what only exists between two requests: the half-finished
 * sign-in, the half-finished enrolment, the code that went out by mail, and the TOTP step
 * that has already been spent.
 *
 * Null means the application's default cache store, and that is what production wants:
 * one Redis, one thing to look in when a person says the code does not work. The test
 * stack names the database store instead, because the browser journey's default store is
 * per request - every request starts with an empty cache, which is what keeps the
 * development stack's throttle out of a test run - while the second factor's state has to
 * survive from the POST that starts a sign-in to the GET that asks for the code.
 */
return [
    'cache_store' => env('TWO_FACTOR_CACHE_STORE'),
];
