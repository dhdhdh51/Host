<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Middleware contract. Returning a Response short-circuits the request;
 * returning null lets it continue to the next middleware / controller.
 */
interface Middleware
{
    public function handle(Request $request): ?Response;
}
