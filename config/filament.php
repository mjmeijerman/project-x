<?php

declare(strict_types=1);

/*
 * Filament's own cache store, and the reason it is named here at all.
 *
 * A panel notification is not rendered by the request that sends it: Filament keeps it in
 * a mailbox (`NotificationMailbox`) keyed by the session, and the `Notifications` component
 * pulls it on its next round trip. On the application's default store that is fine - but
 * the browser journey runs against a stack whose default store is `array`
 * (docker/compose.test.yml, on purpose: the throttle and the cropper previews must not
 * spend a session's budget), and an array store forgets the mailbox when the request ends.
 *
 * The visible symptom is not a missing toast, it is a silence: the invitation action that
 * refuses (the address is already an admin) closes its modal, writes nothing, mails
 * nothing, and the sentence explaining why never reaches the page - so the browser spec
 * that waits for the mail can only say "Mailpit holds no message ... at all", sixty
 * seconds later. Naming a store that outlives a request is the same rule the second factor
 * already follows (TWO_FACTOR_CACHE_STORE).
 *
 * Unset in production and in the suites: both use the cache they already have, and a test
 * never needs a session across requests (phpunit.xml forces the array driver anyway).
 */
return [
    'cache_store' => env('FILAMENT_CACHE_STORE'),
];
