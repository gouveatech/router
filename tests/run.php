<?php

declare(strict_types=1);

use GouveaTech\Router\MiddlewareInterface;
use GouveaTech\Router\Request;
use GouveaTech\Router\Response;
use GouveaTech\Router\RouteGroup;
use GouveaTech\Router\Router;

require dirname(__DIR__) . '/vendor/autoload.php';

/** @var array<string, Closure(): void> $tests */
$tests = [];

$test = static function (string $name, Closure $callback) use (&$tests): void {
    $tests[$name] = $callback;
};

$assertSame = static function (mixed $expected, mixed $actual, string $message = ''): void {
    if ($expected !== $actual) {
        throw new RuntimeException(
            ($message === '' ? 'Values differ.' : $message)
            . PHP_EOL . 'Expected: ' . var_export($expected, true)
            . PHP_EOL . 'Actual:   ' . var_export($actual, true),
        );
    }
};

$assertTrue = static function (bool $condition, string $message = 'Expected condition to be true.'): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$expectException = static function (string $class, Closure $callback) use ($assertTrue): void {
    try {
        $callback();
    } catch (Throwable $exception) {
        $assertTrue(
            $exception instanceof $class,
            'Expected ' . $class . ', got ' . $exception::class . ': ' . $exception->getMessage(),
        );

        return;
    }

    throw new RuntimeException('Expected exception ' . $class . ' was not thrown.');
};

$executePhpSource = static function (string $source): string {
    $autoload = var_export(dirname(__DIR__) . '/vendor/autoload.php', true);
    $source = str_replace(
        [
            "require __DIR__ . '/vendor/autoload.php';",
            "require dirname(__DIR__) . '/vendor/autoload.php';",
        ],
        'require ' . $autoload . ';',
        $source,
    );

    $temporaryFile = tempnam(sys_get_temp_dir(), 'gouveatech-router-example-');
    if ($temporaryFile === false) {
        throw new RuntimeException('Could not create a temporary file for the PHP documentation example.');
    }

    try {
        if (file_put_contents($temporaryFile, $source) === false) {
            throw new RuntimeException('Could not write the PHP documentation example to a temporary file.');
        }

        $process = proc_open(
            [PHP_BINARY, $temporaryFile],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            dirname(__DIR__),
        );
        if (!is_resource($process)) {
            throw new RuntimeException('Could not run the PHP documentation example.');
        }

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        if ($exitCode !== 0) {
            throw new RuntimeException('PHP example failed: ' . (is_string($stderr) ? $stderr : 'unknown error'));
        }
        if (!is_string($stdout)) {
            throw new RuntimeException('Could not read PHP example output.');
        }

        return $stdout;
    } finally {
        if (is_file($temporaryFile) && !unlink($temporaryFile)) {
            throw new RuntimeException('Could not remove the temporary PHP documentation example.');
        }
    }
};

$test('all explicitly supported HTTP methods dispatch', static function () use ($assertSame): void {
    $router = new Router();
    $register = [
        'GET' => static fn (string $path, callable $handler) => $router->get($path, $handler),
        'POST' => static fn (string $path, callable $handler) => $router->post($path, $handler),
        'PUT' => static fn (string $path, callable $handler) => $router->put($path, $handler),
        'PATCH' => static fn (string $path, callable $handler) => $router->patch($path, $handler),
        'DELETE' => static fn (string $path, callable $handler) => $router->delete($path, $handler),
    ];

    foreach ($register as $method => $addRoute) {
        $path = '/verbs/' . strtolower($method);
        $addRoute(
            $path,
            static fn (Request $request, array $_parameters): Response => Response::text($request->method()),
        );
        $response = $router->dispatch(new Request($method, $path));
        $assertSame(200, $response->statusCode());
        $assertSame($method, $response->body());
    }
});

$test('dynamic parameters decode once and obey restrictions', static function () use ($assertSame): void {
    $router = new Router();
    $router->get(
        '/users/{id}',
        static fn (Request $_request, array $parameters): Response => Response::text($parameters['id']),
    )->whereNumber('id');

    $assertSame('42', $router->dispatch(new Request('GET', '/users/42'))->body());
    $assertSame('42', $router->dispatch(new Request('GET', '/users/%34%32'))->body());
    $assertSame(404, $router->dispatch(new Request('GET', '/users/alice'))->statusCode());

    $router->get(
        '/files/{name}',
        static fn (Request $_request, array $parameters): Response => Response::text($parameters['name']),
    );
    $assertSame('%2F', $router->dispatch(new Request('GET', '/files/%252F'))->body());
});

$test('static routes win over dynamic routes', static function () use ($assertSame): void {
    $router = new Router();
    $router->get(
        '/users/{id}',
        static fn (Request $_request, array $parameters): Response => Response::text('dynamic:' . $parameters['id']),
    );
    $router->get(
        '/users/me',
        static fn (Request $_request, array $_parameters): Response => Response::text('static'),
    );

    $assertSame('static', $router->dispatch(new Request('GET', '/users/me'))->body());
    $assertSame('dynamic:12', $router->dispatch(new Request('GET', '/users/12'))->body());
});

$test('groups compose prefixes, names, and middleware in order', static function () use ($assertSame): void {
    $router = new Router();
    $events = [];

    $makeMiddleware = static function (string $name) use (&$events): Closure {
        return static function (Request $request, callable $next) use ($name, &$events): Response {
            $events[] = $name . ':before';
            $response = $next($request);
            $events[] = $name . ':after';

            return $response;
        };
    };

    $router->group(
        '/api',
        static function (RouteGroup $api) use (&$events, $makeMiddleware): void {
            $api->group(
                '/v1',
                static function (RouteGroup $v1) use (&$events, $makeMiddleware): void {
                    $v1->get(
                        '/users/{id}',
                        static function (Request $request, array $parameters) use (&$events): Response {
                            $events[] = 'handler';

                            return Response::text($request->method() . ':' . $parameters['id']);
                        },
                    )->whereNumber('id')
                        ->name('users.show')
                        ->middleware($makeMiddleware('route'));
                },
                [$makeMiddleware('nested')],
                'v1',
            );
        },
        [$makeMiddleware('outer')],
        'api',
    );

    $response = $router->dispatch(new Request('GET', '/api/v1/users/7'));
    $assertSame('GET:7', $response->body());
    $assertSame(
        [
            'outer:before',
            'nested:before',
            'route:before',
            'handler',
            'route:after',
            'nested:after',
            'outer:after',
        ],
        $events,
    );
    $assertSame(
        '/api/v1/users/7?q=hello%20world',
        $router->url('api.v1.users.show', ['id' => 7], ['q' => 'hello world']),
    );
});

$test('nested group README examples and runnable example execute', static function () use ($assertSame, $executePhpSource): void {
    $expectedOutput = '/api/v1/users/42' . PHP_EOL . '{"id":"42"}';
    $examples = [
        ['README.md', 'Groups and middleware'],
        ['README.pt-BR.md', 'Grupos e middlewares'],
    ];

    foreach ($examples as [$file, $heading]) {
        $readme = file_get_contents(dirname(__DIR__) . '/' . $file);
        if ($readme === false) {
            throw new RuntimeException('Could not read ' . $file . '.');
        }

        $sectionPattern = '~## ' . preg_quote($heading, '~') . '(.*?)(?=\R## |\z)~s';
        if (preg_match($sectionPattern, $readme, $section) !== 1) {
            throw new RuntimeException('Could not find the groups section in ' . $file . '.');
        }
        if (preg_match('~```php\R(.*?)\R```~s', $section[1], $code) !== 1) {
            throw new RuntimeException('Could not find the PHP example in ' . $file . '.');
        }

        $assertSame($expectedOutput, $executePhpSource($code[1]), 'README example from ' . $file);
    }

    $exampleFile = file_get_contents(dirname(__DIR__) . '/examples/groups.php');
    if ($exampleFile === false) {
        throw new RuntimeException('Could not read examples/groups.php.');
    }

    $assertSame($expectedOutput, $executePhpSource($exampleFile), 'examples/groups.php');
});

$test('URL generation validates parameters and applies encoding', static function () use ($assertSame, $expectException): void {
    $router = new Router();
    $router->get(
        '/articles/{slug}',
        static fn (Request $_request, array $_parameters): Response => Response::empty(),
    )->whereSlug('slug')->name('articles.show');

    $assertSame('/articles/hello-world', $router->url('articles.show', ['slug' => 'hello-world']));
    $expectException(InvalidArgumentException::class, static fn () => $router->url('articles.show'));
    $expectException(
        InvalidArgumentException::class,
        static fn () => $router->url('articles.show', ['slug' => '../secret']),
    );
    $expectException(
        InvalidArgumentException::class,
        static fn () => $router->url('articles.show', ['slug' => 'hello world']),
    );
    $expectException(
        InvalidArgumentException::class,
        static fn () => $router->url('articles.show', ['slug' => 'hello-world', 'extra' => 1]),
    );
});

$test('404, 405, and Allow header distinguish missing paths and methods', static function () use ($assertSame): void {
    $router = new Router();
    $router->get('/resource', static fn (): Response => Response::text('ok'));

    $notFound = $router->dispatch(new Request('GET', '/missing'));
    $assertSame(404, $notFound->statusCode());

    $notAllowed = $router->dispatch(new Request('TRACE', '/resource'));
    $assertSame(405, $notAllowed->statusCode());
    $assertSame('GET, HEAD, OPTIONS', $notAllowed->header('Allow'));
});

$test('HEAD uses GET when no explicit HEAD exists and suppresses its body', static function () use ($assertSame): void {
    $router = new Router();
    $router->get(
        '/head',
        static fn (Request $request): Response => Response::text($request->method(), 201),
    );

    $response = $router->dispatch(new Request('HEAD', '/head'));
    $assertSame(201, $response->statusCode());
    $assertSame('', $response->body());
    $assertSame('4', $response->header('Content-Length'));
});

$test('bodyless status responses reject bodies and HEAD does not add content length', static function () use ($assertSame, $expectException): void {
    $expectException(InvalidArgumentException::class, static fn () => Response::text('not allowed', 204));
    $expectException(InvalidArgumentException::class, static fn () => Response::text('not allowed', 304));

    $response = Response::empty(204)->withoutBody();
    $assertSame('', $response->body());
    $assertSame(null, $response->header('Content-Length'));
});

$test('explicit HEAD route takes precedence over GET', static function () use ($assertSame): void {
    $router = new Router();
    $router->get('/head', static fn (): Response => Response::text('get'));
    $router->head('/head', static fn (): Response => Response::text('head'));

    $response = $router->dispatch(new Request('HEAD', '/head'));
    $assertSame('', $response->body());
    $assertSame('4', $response->header('Content-Length'));
});

$test('OPTIONS is automatic for known paths and supports asterisk form', static function () use ($assertSame): void {
    $router = new Router();
    $router->get('/resource', static fn (): Response => Response::empty());
    $router->post('/resource', static fn (): Response => Response::empty());

    $options = $router->dispatch(new Request('OPTIONS', '/resource'));
    $assertSame(204, $options->statusCode());
    $assertSame('GET, HEAD, POST, OPTIONS', $options->header('Allow'));

    $asterisk = $router->dispatch(new Request('OPTIONS', '*'));
    $assertSame(204, $asterisk->statusCode());
    $assertSame('GET, HEAD, POST, OPTIONS', $asterisk->header('Allow'));

    $assertSame(404, $router->dispatch(new Request('OPTIONS', '/missing'))->statusCode());
});

$test('explicit OPTIONS routes are dispatched', static function () use ($assertSame): void {
    $router = new Router();
    $router->options(
        '/resource',
        static fn (): Response => Response::empty(200, ['Allow' => 'GET, OPTIONS']),
    );

    $response = $router->dispatch(new Request('OPTIONS', '/resource'));
    $assertSame(200, $response->statusCode());
    $assertSame('GET, OPTIONS', $response->header('Allow'));
});

$test('malformed methods and paths fail closed', static function () use ($assertSame): void {
    $router = new Router();
    $router->get('/resource', static fn (): Response => Response::empty());

    foreach ([
        '/a//b',
        '/%2Fadmin',
        '/%5cadmin',
        '/%2e%2e/admin',
        '/..',
        '/bad%XZ',
        '/%FF',
        '/resource?bad%XZ',
        '/raw space',
        "/resource?raw\tcontrol",
        '//host/path',
        'https://example.test/resource',
    ] as $target) {
        $assertSame(400, $router->dispatch(new Request('GET', $target))->statusCode(), $target);
    }

    $assertSame(400, $router->dispatch(new Request('G ET', '/resource'))->statusCode());
    $assertSame(405, $router->dispatch(new Request('get', '/resource'))->statusCode());
});

$test('trailing slash is canonicalized, repeated separators are rejected', static function () use ($assertSame): void {
    $router = new Router();
    $router->get('/items/', static fn (): Response => Response::text('items'));

    $assertSame('items', $router->dispatch(new Request('GET', '/items'))->body());
    $assertSame('items', $router->dispatch(new Request('GET', '/items/'))->body());
});

$test('duplicate route shapes, names, and malformed constraints are rejected', static function () use ($expectException): void {
    $router = new Router();
    $handler = static fn (): Response => Response::empty();
    $router->get('/users/{id}', $handler);

    $expectException(LogicException::class, static fn () => $router->get('/users/{slug}', $handler));
    $expectException(InvalidArgumentException::class, static fn () => $router->get('/{bad-name}', $handler));

    $named = new Router();
    $named->get('/one', $handler)->name('shared');
    $expectException(LogicException::class, static fn () => $named->get('/two', $handler)->name('shared'));

    $constrained = new Router();
    $route = $constrained->get('/users/{id}', $handler);
    $expectException(InvalidArgumentException::class, static fn () => $route->where('missing', '[0-9]+'));
    $expectException(InvalidArgumentException::class, static fn () => $route->where('id', '['));
});

$test('middleware interface and short-circuit responses work', static function () use ($assertSame): void {
    $events = [];
    $middleware = new class($events) implements MiddlewareInterface {
        private array $events;

        public function __construct(array &$events)
        {
            $this->events =& $events;
        }

        public function process(Request $request, callable $next): Response
        {
            $this->events[] = 'interface';
            return Response::text('blocked', 403);
        }
    };

    $router = new Router();
    $router->get('/private', static fn (): Response => Response::text('should not run'))
        ->middleware($middleware);

    $response = $router->dispatch(new Request('GET', '/private'));
    $assertSame(403, $response->statusCode());
    $assertSame('blocked', $response->body());
    $assertSame(['interface'], $events);
});

$test('Response JSON, redirect, and header safety helpers work', static function () use ($assertSame, $expectException): void {
    $json = Response::json(['ok' => true]);
    $assertSame('application/json; charset=utf-8', $json->header('Content-Type'));
    $assertSame('{"ok":true}', $json->body());

    $redirect = Response::redirect('/login', 303);
    $assertSame(303, $redirect->statusCode());
    $assertSame('/login', $redirect->header('Location'));

    $expectException(InvalidArgumentException::class, static fn () => Response::text('x')->withHeader('X-Test', "a\r\nb"));
    $expectException(InvalidArgumentException::class, static fn () => Response::text('x')->withHeader('X-Test', "a\0b"));
});

$passed = 0;
$failed = 0;

foreach ($tests as $name => $callback) {
    try {
        $callback();
        $passed++;
        fwrite(STDOUT, 'PASS ' . $name . PHP_EOL);
    } catch (Throwable $exception) {
        $failed++;
        fwrite(STDERR, 'FAIL ' . $name . ': ' . $exception->getMessage() . PHP_EOL);
    }
}

fwrite(STDOUT, sprintf('%d passed, %d failed' . PHP_EOL, $passed, $failed));
exit($failed === 0 ? 0 : 1);
