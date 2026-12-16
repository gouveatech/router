<?php

declare(strict_types=1);

namespace GouveaTech\Router;

interface MiddlewareInterface
{
    /**
     * Continue the request pipeline or return a response early.
     *
     * @param callable(Request): Response $next
     */
    public function process(Request $request, callable $next): Response;
}