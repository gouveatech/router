<?php

declare(strict_types=1);

use GouveaTech\Router\Request;
use GouveaTech\Router\Response;
use GouveaTech\Router\RouteGroup;
use GouveaTech\Router\Router;

require dirname(__DIR__) . '/vendor/autoload.php';

$router = new Router();

$demoMiddleware = static function (Request $request, callable $next): Response {
    return $next($request)->withHeader('X-Demo-Middleware', 'applied');
};

$showUser = static fn (Request $_request, array $parameters): Response =>
    Response::json(['id' => $parameters['id']]);

$router->group('/api', static function (RouteGroup $api) use ($showUser): void {
    $api->group('/v1', static function (RouteGroup $v1) use ($showUser): void {
        $v1->get('/users/{id}', $showUser)
            ->whereNumber('id')
            ->name('users.show');
    }, namePrefix: 'v1');
}, [$demoMiddleware], 'api');

$response = $router->dispatch(new Request('GET', '/api/v1/users/42'));

fwrite(STDOUT, $router->url('api.v1.users.show', ['id' => 42]) . PHP_EOL);
$response->send();
