# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- A PSR-11 container is required. `AppFactory::create()` builds the application from it. PHP-DI is the recommended implementation.
- FIFO middleware order. The first middleware added is the outermost.
- Routing is split into `RoutingMiddleware` and `EndpointMiddleware`. `App::addRoutingMiddleware()` adds both.
- Optional error handling, split by concern (#3287):
  - `ErrorExceptionMiddleware` converts PHP errors into `ErrorException` during a request.
  - `HtmlExceptionMiddleware`, `JsonExceptionMiddleware`, `XmlExceptionMiddleware`, and `PlainTextExceptionMiddleware` render exceptions when `Accept` matches.
  - `ExceptionLoggingMiddleware` logs exceptions and rethrows them.
  - Slim does not register an error handler unless you add one of these middleware with `$app->add(...)`.
- Body parsing is split into `JsonBodyParserMiddleware`, `XmlBodyParserMiddleware`, and `FormBodyParserMiddleware`.
- `BasePathMiddleware` for applications served from a subdirectory.
- `HeadMethodMiddleware` empties the response body for HEAD requests.
- `RoutingArgumentsMiddleware` keeps route arguments on the request (#3280).
- Route definition arguments via `RouteInterface::setArgument()` and `setArguments()`. Defined arguments are merged into the `RouteMatch`; placeholder values override them. Per-request changes use `RouteMatch::withArguments()` (#3427).
- `ResponseFactoryMiddleware` for building a middleware pipeline without `App`.
- `$app->query()` for the `QUERY` HTTP method.
- `UrlGenerator` / `UrlGeneratorInterface` replace `RouteParser`.
- `ContainerFactoryInterface` and `DiContainerFactory`.
- `RequestResponseNamedArgs` invocation strategy.

### Changed

- PHP 8.2 through 8.6 is required.
- Require `psr/http-message` 2.0, `psr/container` 2.0, and `psr/log` 3.0.
- The DI container is a first-class citizen. Factory logic that lived on `AppFactory` and the PSR-17 factory classes now lives in container definitions.
- `CallableResolver` and `AdvancedCallableResolver` are unified in `ContainerResolver` (#3073).
- Route matching is stricter: trailing-slash and case mismatches no longer match unless the route pattern allows them.
- Invocation strategies live in `Slim\Strategy` instead of `Slim\Handlers\Strategies`.

### Removed

- LIFO middleware order. Use FIFO instead.
- Router cache files.
- `$app->redirect()`. Use `UrlGenerator` instead.
- `ErrorMiddleware`, `Handlers\ErrorHandler`, and `$app->addErrorMiddleware()`. Add the format-specific exception middleware with `$app->add(...)` instead.
- `BodyParsingMiddleware`. Use the format-specific body parsers instead.
- `RouteCollector`, `RouteCollectorProxy`, `RouteParser`, `RouteRunner`, and `RouteContext`.
- `AppFactory` PSR-17 detection (`Psr17Factory`, `ServerRequestCreatorFactory`). Provide a container definition or a supported PSR-7 package instead.

### Fixed

- Form body parsing stops at the first raw NUL byte instead of throwing a `ValueError` on PHP 8.6.
- Resolving middleware no longer breaks when the resolver throws an unexpected exception type (#3071).
- Exception logging is handled by `ExceptionLoggingMiddleware` instead of forwarding a logger into error middleware (#2943).
