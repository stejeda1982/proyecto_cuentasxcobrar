<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Laravel Sanctum State Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may configure the cookie that is used to keep track of which
    | authenticated session is currently active for each user. If you are
    | scaling your application horizontally, you will need to have every
    | server in your fleet use the same cookie name.
    |
    */

    'session_name' => config('session.cookie'),

    /*
    |--------------------------------------------------------------------------
    | Expiration of the auth cookie
    |--------------------------------------------------------------------------
    |
    | Here you may configure the number of minutes until the user's
    | authentication cookie should expire. If you want the cookie to
    | persist across browser sessions, configure the expiration time.
    |
    */

    'expiration' => null,

    /*
    |--------------------------------------------------------------------------
    | Whitelisted Domains / Origins
    |--------------------------------------------------------------------------
    |
    | These are the origins that may use Sanctum for authentication.
    | If you are using API tokens with a single page application
    | (Vue, React, etc.), you should list all of your application's
    | domains here so that the tokens can be sent to them.
    |
    * Domains: https://example.com
    * Origins: https://example.com
    *
    * Wildcards: *.example.com
    *
    * Note: When using sanctum with SPAs, you should also list the
    * origin as a wildcard, e.g., https://*.example.com
    */

    'supports_strict_cors' => false,

    'httponly' => true,

    'same_site' => 'lax',

    'secure' => false,

];
