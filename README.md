# Slim Framework

[![Build Status](https://github.com/slimphp/Slim/actions/workflows/tests.yml/badge.svg?branch=5.x)](https://github.com/slimphp/Slim/actions/workflows/tests.yml?query=branch:5.x)
[![Coverage Status](https://coveralls.io/repos/github/slimphp/Slim/badge.svg?branch=5.x)](https://coveralls.io/github/slimphp/Slim?branch=5.x)
[![Total Downloads](https://poser.pugx.org/slim/slim/downloads)](https://packagist.org/packages/slim/slim)
[![License](https://poser.pugx.org/slim/slim/license)](https://packagist.org/packages/slim/slim)

Slim is a PHP micro-framework that helps you quickly write simple yet powerful web applications and APIs.

## Requirements

* PHP 8.2 or newer
* A [PSR-11](https://www.php-fig.org/psr/psr-11/) container
* A [PSR-7](https://www.php-fig.org/psr/psr-7/) and [PSR-17](https://www.php-fig.org/psr/psr-17/) implementation

## Installation

It's recommended that you use [Composer](https://getcomposer.org/) to install Slim.

To install the Slim 5 microframework package, run:

```
composer require slim/slim 5.x-dev
```

Then install a DI container (PSR-11) package for dependency injection, e.g. PHP-DI:

```
composer require php-di/php-di
```

PHP-DI is the recommended DI container implementation.
Of course, you can install any other [PSR-11](https://packagist.org/search/?tags=PSR-11) compatible package.

## Choose a PSR-7 HTTP Implementation

Before you can get up and running with Slim you will need to choose a 
PSR-7 implementation that best fits your application. 

A few notable ones:

- [Slim-Psr7](https://github.com/slimphp/Slim-Psr7) - This is the Slim Framework PSR-7 implementation.
- [Nyholm/psr7](https://github.com/Nyholm/psr7) & [Nyholm/psr7-server](https://github.com/Nyholm/psr7-server) - A super lightweight and strict PSR-7 implementation.
- [httpsoft/http-message](https://github.com/httpsoft/http-message) & [httpsoft/http-server-request](https://github.com/httpsoft/http-server-request) - Also a strict and very fast implementation of PSR-7 and PSR-17.
- [Guzzle/psr7](https://github.com/guzzle/psr7) - This is the implementation used by the Guzzle Client, featuring extra functionality for stream and file handling.
- [laminas-diactoros](https://github.com/laminas/laminas-diactoros) - This is the Laminas (Zend) PSR-7 implementation.

**Example:** To install the Slim PSR-7 package, run:

```
composer require slim/psr7
```

Then create file `public/index.php`.

```php
<?php

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Factory\AppFactory;
use Slim\Middleware\EndpointMiddleware;
use Slim\Middleware\ExceptionHandlingMiddleware;
use Slim\Middleware\RoutingMiddleware;

require __DIR__ . '/../vendor/autoload.php';

// Instantiate the App
$app = AppFactory::create();

// Add middleware
$app->add(ExceptionHandlingMiddleware::class);
$app->add(RoutingMiddleware::class);
$app->add(EndpointMiddleware::class);

$app->get('/', function (Request $request, Response $response) {
    $response->getBody()->write('Hello, World!');

    return $response;
});

$app->run();
```

You may quickly test this using the built-in PHP server:
```bash
php -S localhost:8000 -t public
```

Going to http://localhost:8000/ will now display "Hello, World".

For more information on how to configure your web server, 
see the [Documentation](https://www.slimframework.com/docs/v5/start/web-servers.html).

## Tests

To execute the test suite, you'll need to install all development dependencies.

```bash
git clone https://github.com/slimphp/Slim
composer install
composer test
```

## Contributing

Please see [CONTRIBUTING](CONTRIBUTING.md) for details.

## Learn More

Learn more at these links:

- [Website](https://www.slimframework.com)
- [Documentation](https://www.slimframework.com/docs/v5/start/installation.html)
- [Slack](https://slimphp.slack.com)
- [Support Forum](https://discourse.slimframework.com)
- [Twitter](https://twitter.com/slimphp)

## Security

If you discover security related issues, please email security@slimframework.com instead 
of using the issue tracker.

## For enterprise

Available as part of the Tidelift Subscription.

The maintainers of `Slim` and thousands of other packages are working with Tidelift 
to deliver commercial support and maintenance for the open source dependencies 
you use to build your applications. Save time, reduce risk, and improve code health, 
while paying the maintainers of the exact dependencies you use. 

[Learn more.](https://tidelift.com/subscription/pkg/packagist-slim-slim?utm_source=packagist-slim-slim&utm_medium=referral&utm_campaign=enterprise&utm_term=repo)

## Contributors

### Code Contributors

This project exists thanks to all the people who contribute. [Contribute](CONTRIBUTING.md).
<a href="https://github.com/slimphp/Slim/graphs/contributors">
    <img src="https://opencollective.com/slimphp/contributors.svg?width=890&button=false" />
</a>

### Financial Contributors

Become a financial contributor and help us sustain our community. [Contribute](https://opencollective.com/slimphp/contribute)

#### Individuals

<a href="https://opencollective.com/slimphp"><img src="https://opencollective.com/slimphp/individuals.svg?width=890"></a>

#### Organizations

Support this project with your organization. Your logo will show up here with a link to your website. [Contribute](https://opencollective.com/slimphp/contribute)

<a href="https://opencollective.com/slimphp/organization/0/website"><img src="https://opencollective.com/slimphp/organization/0/avatar.svg"></a>
<a href="https://opencollective.com/slimphp/organization/1/website"><img src="https://opencollective.com/slimphp/organization/1/avatar.svg"></a>
<a href="https://opencollective.com/slimphp/organization/2/website"><img src="https://opencollective.com/slimphp/organization/2/avatar.svg"></a>
<a href="https://opencollective.com/slimphp/organization/3/website"><img src="https://opencollective.com/slimphp/organization/3/avatar.svg"></a>
<a href="https://opencollective.com/slimphp/organization/4/website"><img src="https://opencollective.com/slimphp/organization/4/avatar.svg"></a>
<a href="https://opencollective.com/slimphp/organization/5/website"><img src="https://opencollective.com/slimphp/organization/5/avatar.svg"></a>
<a href="https://opencollective.com/slimphp/organization/6/website"><img src="https://opencollective.com/slimphp/organization/6/avatar.svg"></a>
<a href="https://opencollective.com/slimphp/organization/7/website"><img src="https://opencollective.com/slimphp/organization/7/avatar.svg"></a>
<a href="https://opencollective.com/slimphp/organization/8/website"><img src="https://opencollective.com/slimphp/organization/8/avatar.svg"></a>
<a href="https://opencollective.com/slimphp/organization/9/website"><img src="https://opencollective.com/slimphp/organization/9/avatar.svg"></a>

## License

The Slim Framework is licensed under the MIT license. See [License File](LICENSE.md) for more information.
