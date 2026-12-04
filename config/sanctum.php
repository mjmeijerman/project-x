<?php

declare(strict_types=1);
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;

return [

    /*
     * No session guards: the JSON API is reached with a token and nothing else. A browser
     * session that happens to be open is not evidence for anything here, so a cookie
     * cannot stand in for a token.
     */
    'guard' => [],

    /*
     * Null, because the lifetime is config/api.php's to state: an expiry read from two
     * places is an expiry that disagrees with itself. The issuing command sets the date
     * on the row; nothing else needs to know how long a token lives.
     */
    'expiration' => null,

    'token_prefix' => env('SANCTUM_TOKEN_PREFIX', ''),

    /*
     * The middleware Sanctum puts in front of a request that carries a browser cookie.
     * Nothing here is stateful, so it is declared and unused: an empty list would make
     * Sanctum fall back to its own defaults, which is the same thing spelled differently.
     */
    'middleware' => [
        'authenticate_session' => AuthenticateSession::class,
        'encrypt_cookies' => EncryptCookies::class,
        'validate_csrf_token' => ValidateCsrfToken::class,
    ],

];
