<?php

declare(strict_types=1);

/*
 * How an outbox failure is treated.
 *
 * The outbox exists so a fact survives; it is not a promise to retry forever. A
 * refusal - the domain said no, and waiting will not change its mind - is final on
 * the first attempt. Anything else, from a database that went away to a bug in a
 * listener, is worth another try, and after a few it is worth a person's attention
 * instead. That number is configuration, because how patient an instance should be is
 * an operational decision and not a property of this code.
 */
return [
    'max_attempts' => (int) env('OUTBOX_MAX_ATTEMPTS', 5),
];
