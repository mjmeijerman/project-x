<?php

declare(strict_types=1);

/*
 * The JSON API's numbers, in one file, so a caller reading the docs and the code that
 * enforces them cannot disagree.
 */
return [

    /*
     * How long a personal access token stays valid, counted from the moment it is
     * issued. A token is a session an operator hands out, not a password: it ends, and
     * the integration asks for a new one. Ninety days is long enough that an integration
     * is not maintained weekly and short enough that a forgotten one stops working.
     */
    'token_lifetime_days' => (int) env('API_TOKEN_LIFETIME_DAYS', 90),

    /*
     * Three buckets, because they answer three different questions. A caller with a token
     * has a name to throttle, and its own budget. A caller without one only has an
     * address, so the address budget is small. But a token is also cheap to invent: a
     * well-formed string that was never issued gets a fresh token bucket and is refused
     * with a 401, which would make a flood free - so every caller, token or not, also
     * counts against a generous ceiling per address. Every answer is a 429 with a
     * Retry-After header.
     */
    'throttle' => [
        'per_token' => (int) env('API_THROTTLE_PER_TOKEN', 60),
        'per_ip' => (int) env('API_THROTTLE_PER_IP', 20),
        'per_ip_ceiling' => (int) env('API_THROTTLE_PER_IP_CEILING', 300),
    ],
];
