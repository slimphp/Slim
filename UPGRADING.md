# How to upgrade from 4.x to 5.x

## Requirements

* PHP 8.4 or newer.
* A PSR-11 container. PHP-DI is recommended.
* `psr/http-message` 2.0, `psr/container` 2.0, and `psr/log` 3.0.

Install Slim 5 with a container and a PSR-7 implementation:

```
composer require slim/slim:5.x-dev php-di/php-di slim/psr7
```

## Application bootstrap

`AppFactory::create()` now builds the app from a container. Pass optional definitions instead of using the 4.x PSR-17 factory setters.

```php
// 4.x
$app = AppFactory::create();

// 5.x
$app = AppFactory::create();

// or with extra definitions:
$app = AppFactory::create([
    LoggerInterface::class => fn() => new MyLogger(),
]);
```

Definitions can live in another PHP file that returns the array:

```php
// config/container.php
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Log\LoggerInterface;
use Slim\Middleware\ExceptionLoggingMiddleware;
use Slim\Middleware\HtmlExceptionMiddleware;

return [
    HtmlExceptionMiddleware::class => function ($container) {
        return (new HtmlExceptionMiddleware($container->get(ResponseFactoryInterface::class)))
            ->withErrorDetails(true);
    },
    ExceptionLoggingMiddleware::class => function ($container) {
        return (new ExceptionLoggingMiddleware($container->get(LoggerInterface::class)))
            ->withLogErrorDetails(true);
    },
];
```

```php
// config/bootstrapphp
$app = AppFactory::create(require __DIR__ . '/container.php');

$app->add(HtmlExceptionMiddleware::class);
$app->add(ExceptionLoggingMiddleware::class);
$app->addRoutingMiddleware();
```

`AppFactory::setContainer()`, `AppFactory::determineResponseFactory()`, and the `Slim\Factory\Psr17\*` classes are gone. Use `AppFactory::setContainerFactory()` or `AppFactory::createFromContainer()` if you bring your own container.

## Middleware order

Middleware is FIFO. The first middleware added is the outermost.

```php
// 4.x (LIFO): last added ran first
$app->addRoutingMiddleware();
$app->addErrorMiddleware(true, true, true);

// 5.x (FIFO): first added runs first
$app->add(HtmlExceptionMiddleware::class);
$app->addRoutingMiddleware();
```

## Routing

`$app->addRoutingMiddleware()` is a shortcut for:

```php
$app->add(RoutingMiddleware::class);
$app->add(EndpointMiddleware::class);
```

You can add them yourself and put custom middleware between them. `RoutingMiddleware` matches the route. `EndpointMiddleware` runs the handler. Anything in between sees the routing result but runs before the controller.

```php
$app->add(RoutingMiddleware::class);
$app->add(AuthorizationMiddleware::class);
$app->add(EndpointMiddleware::class);
```

Route matching is stricter. `/foo` does not match `/foo/` or `/FOO` unless the pattern allows it.

`$app->query()` is available for the `QUERY` method.

## Route arguments

`Slim\Interfaces\RouteInterface` is still the type hint for a route definition. After routing, read it from the match. `RouteContext` is gone.

```php
$route = $request->getAttribute(RouteMatch::class)?->getRoute();
```

`getCallable()` is now `getHandler()`. Invocation strategy, `prepare()`, and `run()` are no longer on the route.

Custom arguments are set while defining the route. They are process-wide metadata, not request state. On a match, Slim merges them into the `RouteMatch`. A placeholder with the same name wins. The handler receives the merged map. `RoutingArgumentsMiddleware` copies that map onto the request.

```php
$app->post('/foo', FooController::class)
    ->setArgument('json_schema', __DIR__ . '/../schemas/foo.json');
```

```php
$match = $request->getAttribute(RouteMatch::class);
$schema = $match?->getArgument('json_schema');
```

Do not call `setArguments()` inside middleware to change the current request. That would change later requests in a long-lived runtime, and it would not change the match already stored on this request. Filter the match instead, between `RoutingMiddleware` and `EndpointMiddleware`:

```php
$app->add(RoutingMiddleware::class);
$app->add(function (ServerRequestInterface $request, RequestHandlerInterface $handler) {
    $match = $request->getAttribute(RouteMatch::class);

    if ($match instanceof RouteMatch && $match->isFound()) {
        $allowed = ['id' => true];
        $filtered = array_intersect_key($match->getArguments(), $allowed);
        $request = $request->withAttribute(RouteMatch::class, $match->withArguments($filtered));
    }

    return $handler->handle($request);
});
$app->add(EndpointMiddleware::class);
```

Put that filter before `RoutingArgumentsMiddleware` if you also copy arguments onto the request.

## Error handling

`$app->addErrorMiddleware()` is removed. Slim does not register an error handler unless you add middleware yourself.

`ErrorMiddleware` and `Slim\Handlers\ErrorHandler` are also gone. There is no `setDefaultErrorHandler()` / `setErrorHandler()`.

Add only the middleware you need, in FIFO order (error handling first, routing last). Configure them in the DI container, then add the class names:

```php
$app = AppFactory::create(require __DIR__ . '/container.php');

$app->add(ErrorExceptionMiddleware::class);
$app->add(HtmlExceptionMiddleware::class);
$app->add(JsonExceptionMiddleware::class);
$app->add(ExceptionLoggingMiddleware::class);
$app->addRoutingMiddleware();
```

That is the 4.x equivalent of `$app->addErrorMiddleware(true, true, true)`. See [Application bootstrap](#application-bootstrap) for a `config/container.php` example.

Do not fetch the instance from the container in the bootstrap just to call `withErrorDetails()` or `withLogErrorDetails()`.

A smaller HTML-only setup:

```php
$app->add(HtmlExceptionMiddleware::class);
$app->addRoutingMiddleware();
```

A JSON API:

```php
$app->add(JsonExceptionMiddleware::class);
$app->addRoutingMiddleware();
```

To keep your own handler, add no Slim error middleware:

```php
ErrorHandler::register();

$app = AppFactory::create();
$app->addRoutingMiddleware();
```

Available middleware:

* `ErrorExceptionMiddleware` converts PHP errors to `ErrorException` during a request
* `HtmlExceptionMiddleware`, `JsonExceptionMiddleware`, `XmlExceptionMiddleware`, `PlainTextExceptionMiddleware` render exceptions when `Accept` matches
* `ExceptionLoggingMiddleware` logs exceptions and rethrows them

Do not combine Slim error middleware with a bootstrap-level handler. `ErrorExceptionMiddleware` installs `set_error_handler()` for the request.

## Body parsing

`BodyParsingMiddleware` and `$app->addBodyParsingMiddleware()` are removed.

```php
$app->add(JsonBodyParserMiddleware::class);
$app->add(XmlBodyParserMiddleware::class);
$app->add(FormBodyParserMiddleware::class);
```

## URLs and redirects

`$app->redirect()` is removed.

`RouteParser` is replaced by `UrlGenerator`:

```php
// 4.x
$app->getRouteCollector()->getRouteParser()->urlFor('name', $data);

// 5.x
$app->getContainer()->get(UrlGeneratorInterface::class)->urlFor('name', $data);
```

`relativeUrlFor()` and `fullUrlFor()` remain on `UrlGeneratorInterface`.

## Routing internals

These 4.x types are gone:

* `RouteCollector` / `RouteCollectorInterface`
* `RouteCollectorProxy` / `RouteCollectorProxyInterface`
* `RouteParser` / `RouteParserInterface`
* `RouteRunner`
* `RouteContext`

Use `RouterInterface` and `UrlGeneratorInterface` instead.

Route cache files (`setCacheFile()`) are removed.

## Callables and strategies

`CallableResolver` and `AdvancedCallableResolver` are replaced by `ContainerResolver`.

Invocation strategies moved:

* `Slim\Handlers\Strategies\RequestResponse` → `Slim\Strategy\RequestResponse`
* `Slim\Handlers\Strategies\RequestResponseArgs` → `Slim\Strategy\RequestResponseArgs`
* `Slim\Handlers\Strategies\RequestResponseNamedArgs` → `Slim\Strategy\RequestResponseNamedArgs`
* `Slim\Handlers\Strategies\RequestHandler` → `Slim\Strategy\RequestHandler`

## Other middleware

These still exist and are still opt-in: `ContentLengthMiddleware`, `MethodOverrideMiddleware`, `OutputBufferingMiddleware`.

New opt-in middleware: `BasePathMiddleware`, `HeadMethodMiddleware`, `RoutingArgumentsMiddleware`.
