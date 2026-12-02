<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Event chain depth
    |--------------------------------------------------------------------------
    |
    | The number of dispatches (events plus commands) one incoming request may
    | cause. Past this the dispatcher throws EventChainTooDeep instead of looping
    | or silently truncating, so a runaway chain fails loudly and in a test.
    |
    | Three covers the shipped flows: intent event (1) -> command (2) -> the fact
    | event it recorded (3). Raise it only with an ADR: a chain that needs more is
    | a flow nobody can trace.
    |
    */

    'chain_max_depth' => (int) env('EVENT_CHAIN_MAX_DEPTH', 3),

];
