# GouveaTech Router

Um roteador HTTP pequeno, sem dependências, para aplicações PHP. Oferece registro explícito de rotas, despacho de requisições, middlewares, rotas nomeadas, geração de URLs e tratamento previsível de `HEAD`, `OPTIONS`, `404` e `405`.

## Requisitos

- PHP 8.1 ou superior.
- Composer 2.
- Sem dependências em tempo de execução e sem exigir integração com framework.

## Instalação

```sh
composer require gouveatech/router:^2.0.0
```

## Início rápido

```php
<?php

declare(strict_types=1);

use GouveaTech\Router\Request;
use GouveaTech\Router\Response;
use GouveaTech\Router\Router;

require __DIR__ . '/vendor/autoload.php';

$router = new Router();

$router->get('/health', static fn (Request $request, array $parameters): Response =>
    Response::json(['status' => 'ok'])
);

$router->get('/users/{id}', static fn (Request $request, array $parameters): Response =>
    Response::json(['id' => $parameters['id']])
)->whereNumber('id')->name('users.show');

$response = $router->dispatch(Request::fromGlobals());
$response->send();
```

A aplicação continua responsável pelo front controller, regras de reescrita do servidor web, registro de erros e tratamento de exceções. Exceções de handlers e middlewares são propagadas para a aplicação.

## Rotas e parâmetros

Registre rotas `GET`, `POST`, `PUT`, `PATCH`, `DELETE`, `HEAD` e `OPTIONS` pelos métodos correspondentes de `Router` ou `RouteGroup`:

```php
$router->post('/users', $createUser);
$router->put('/users/{id}', $replaceUser)->whereNumber('id');
$router->patch('/users/{id}', $updateUser)->whereNumber('id');
$router->delete('/users/{id}', $deleteUser)->whereNumber('id');
```

Parâmetros ocupam um segmento completo do caminho e usam nomes como `{id}` ou `{slug}`. O handler recebe `Request` e um array associativo com os valores decodificados dos parâmetros. Escapes percentuais são decodificados uma única vez. Barras ou barras invertidas codificadas, segmentos `.` e `..`, escapes malformados, separadores repetidos, caracteres de controle e request-targets fora do formato origin-form são rejeitados com `400 Bad Request`.

Restrições são corpos de expressões regulares sem delimitadores. O roteador ancora cada restrição ao segmento completo e aplica limites de execução e profundidade do PCRE:

```php
$router->get('/articles/{slug}', $showArticle)
    ->whereSlug('slug')
    ->name('articles.show');

$router->get('/orders/{id}', $showOrder)->where('id', '[A-Z]{2}-[0-9]+');
```

As restrições convenientes são `whereNumber()`, `whereAlpha()` e `whereSlug()`. Um parâmetro que não atende à restrição faz a rota não corresponder. Caminho inexistente retorna `404`; caminho conhecido sem método correspondente retorna `405` com o cabeçalho `Allow`.

Rotas estáticas têm prioridade sobre rotas com parâmetros conforme a quantidade de segmentos estáticos. Se a especificidade for igual, vence a rota registrada primeiro. Não é possível cadastrar, para o mesmo método, duas rotas com o mesmo formato de segmentos estáticos e parâmetros; use uma única rota com restrição para alternativas.

Barras finais são canonizadas: `/users` e `/users/` correspondem à mesma rota. Separadores repetidos são rejeitados.

## Grupos e middlewares

Grupos combinam prefixos, middlewares e prefixos de nomes. Os middlewares executam na ordem declarada, do grupo externo para o grupo interno e então para a rota; o retorno da resposta percorre a ordem inversa.

```php
<?php

declare(strict_types=1);

use GouveaTech\Router\Request;
use GouveaTech\Router\Response;
use GouveaTech\Router\RouteGroup;
use GouveaTech\Router\Router;

require __DIR__ . '/vendor/autoload.php';

$router = new Router();

$requireApiKey = static function (Request $request, callable $next): Response {
    if ($request->header('X-Api-Key') !== 'example-key') {
        return Response::text('Unauthorized', 401);
    }

    return $next($request);
};

$showUser = static fn (Request $request, array $parameters): Response =>
    Response::json(['id' => $parameters['id']]);

$router->group('/api', static function (RouteGroup $api) use ($showUser): void {
    $api->group('/v1', static function (RouteGroup $v1) use ($showUser): void {
        $v1->get('/users/{id}', $showUser)
            ->whereNumber('id')
            ->name('users.show');
    }, namePrefix: 'v1');
}, [$requireApiKey], 'api');

$response = $router->dispatch(new Request(
    'GET',
    '/api/v1/users/42',
    ['X-Api-Key' => 'example-key'],
));
fwrite(STDOUT, $router->url('api.v1.users.show', ['id' => 42]) . PHP_EOL);
$response->send();
```

Um middleware pode ser um callable com assinatura `function (Request $request, callable $next): Response` ou uma implementação de `MiddlewareInterface`. Ele pode retornar uma resposta sem chamar `$next`. Handlers usam `function (Request $request, array $parameters): Response` e devem retornar `Response`.

Consulte o [exemplo executável de grupos aninhados e middleware](examples/groups.php).

## Rotas nomeadas e geração de URLs

```php
$url = $router->url('api.v1.users.show', ['id' => 42], ['tab' => 'profile']);
// /api/v1/users/42?tab=profile
```

A geração exige todos os parâmetros da rota, rejeita parâmetros desconhecidos, valida as restrições e codifica valores do caminho. Valores da query são codificados pelas regras RFC 3986.

## Comportamento HTTP

- `HEAD` usa uma rota `HEAD` explícita ou recorre à rota `GET`; o corpo da resposta é suprimido.
- `Response` rejeita corpos para status `1xx`, `204`, `205` e `304`.
- `OPTIONS` é despachado para uma rota explícita quando houver. Caso contrário, um caminho conhecido recebe `204 No Content` com `Allow`.
- `OPTIONS *` retorna os métodos registrados no roteador.
- Respostas `404` e `405` são texto simples. `405` inclui `Allow`.
- Sintaxe inválida no request-target retorna `400`.
- O núcleo não implementa autenticação, autorização, sessões, parsing de query ou adaptadores de resposta específicos de framework.

`Request::fromGlobals()` lê o método, URI, cabeçalhos e corpo da requisição PHP atual. Para testes ou integrações próprias, construa `Request` diretamente. `Response` inclui `text()`, `json()`, `empty()`, `redirect()` e os métodos imutáveis `withStatus()`, `withHeader()` e `withBody()`.

## Referência da API pública

### `Request`

- `new Request(string $method, string $target, array $headers = [], string $body = '')` cria um valor de requisição. `dispatch()` valida o método e o request-target.
- `Request::fromGlobals(): Request` lê as variáveis globais do PHP e `php://input`.
- `method(): string`, `target(): string`, `headers(): array` e `body(): string` retornam os valores originais da requisição.
- `header(string $name): ?string` busca um cabeçalho sem diferenciar maiúsculas de minúsculas.
- `pathSegments(): array` retorna os segmentos validados e decodificados uma vez; lança `InvalidArgumentException` se o target for inválido.
- `path(): string` retorna o caminho decodificado e normalizado, sem query string.
- `isAsteriskForm(): bool` identifica o formato de request-target `OPTIONS *`.

### `Router`, `RouteGroup` e `Route`

- `new Router()` cria um roteador vazio. `dispatch(Request): Response` realiza o matching e a execução dos middlewares.
- `get()`, `post()`, `put()`, `patch()`, `delete()`, `head()` e `options()` registram uma rota e retornam seu `Route` para configuração encadeada.
- `group(string $prefix, callable $callback, array $middlewares = [], string $namePrefix = ''): void` cria um `RouteGroup` aninhado para o callback.
- `Route::where(string $parameter, string $pattern): Route` define uma restrição do segmento. `whereNumber()`, `whereAlpha()` e `whereSlug()` são atalhos.
- `Route::name(string $name): Route` define um nome único, precedido pelos prefixos de nome dos grupos.
- `Route::middleware(callable|MiddlewareInterface ...$middlewares): Route` acrescenta middlewares à rota. `middlewares(): array` retorna os middlewares configurados.
- `Router::url(string $name, array $parameters = [], array $query = []): string` gera uma URL relativa para uma rota nomeada.

### `Response` e `MiddlewareInterface`

- `new Response(int $statusCode = 200, array $headers = [], string $body = '')` cria uma resposta e valida status e cabeçalhos.
- `Response::text(string $body, int $statusCode = 200, array $headers = []): Response`, `Response::json(mixed $data, int $statusCode = 200, array $headers = []): Response`, `Response::empty(int $statusCode = 204, array $headers = []): Response` e `Response::redirect(string $location, int $statusCode = 302): Response` criam respostas comuns. `json()` lança `JsonException` se não puder codificar os dados.
- `statusCode(): int`, `headers(): array`, `header(string $name): ?string` e `body(): string` leem os valores da resposta.
- `withStatus(int $statusCode): Response`, `withHeader(string $name, string $value): Response` e `withBody(string $body): Response` retornam novas instâncias. `withoutBody(): Response` retorna uma resposta sem corpo e calcula `Content-Length` para respostas que aceitam corpo quando o cabeçalho não foi informado. `send(): void` envia status, cabeçalhos e corpo.
- `MiddlewareInterface::process(Request $request, callable $next): Response` define middlewares em objetos. Middlewares callable usam os mesmos argumentos e tipo de retorno.

## Testes

```sh
composer install
composer test
```

O executor de testes do repositório não depende de framework de testes. O CI executa a mesma suíte em PHP 8.1 a 8.5.

## Licença

A versão `2.0.0` é distribuída sob os termos source-available de [LICENSE](LICENSE): MIT, Commons Clause 1.0 e Adendo GouveaTech de Integração Comercial e Atribuição 1.0. A versão publicada `v1.0.0` permanece sob os termos MIT originais. A licença combinada não é uma licença Open Source aprovada pela Open Source Initiative.
