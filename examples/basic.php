<?php

declare(strict_types=1);

use GouveaTech\Router\Request;
use GouveaTech\Router\Response;
use GouveaTech\Router\RouteGroup;
use GouveaTech\Router\Router;

require dirname(__DIR__) . '/vendor/autoload.php';

$router = new Router();

$router->get('/health', static fn (): Response => Response::json(['status' => 'ok']));

$router->get(
    '/users/{id}',
    static fn (Request $_request, array $parameters): Response => Response::json([
        'id' => $parameters['id'],
    ]),
)->whereNumber('id')->name('users.show');

$router->group(
    '/api',
    static function (RouteGroup $api): void {
        $api->get('/orders', static fn (): Response => Response::json(['orders' => []]))
            ->name('orders.index');
    },
    namePrefix: 'api',
);

$response = $router->dispatch(Request::fromGlobals());
$response->send();