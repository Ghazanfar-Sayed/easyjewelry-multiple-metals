<?php

namespace App\Support;

use ArrayObject;
use Closure;

/**
 * A value worked out once per request (per application instance), for the option lists and balances
 * a form asks for many times while it renders.
 *
 * A function-level `static $cache` does the same on a web request, but outlives the application in a
 * long-running process: the test suite runs every test in one PHP process, so an option list cached
 * by one test was still served, without the rows a later test added ("The selected customer is
 * invalid"). Bound to the container, the memo goes with the application that built it.
 */
final class RequestMemo
{
    public static function remember(string $key, Closure $compute): mixed
    {
        $app = app();

        if (! $app->bound(self::class)) {
            $app->instance(self::class, new ArrayObject);
        }

        $store = $app->make(self::class);

        if (! $store->offsetExists($key)) {
            $store[$key] = $compute();
        }

        return $store[$key];
    }
}
