<?php

/**
 * Slim Framework (https://slimframework.com)
 *
 * @license https://github.com/slimphp/Slim/blob/5.x/LICENSE.md (MIT License)
 */

declare(strict_types=1);

namespace Slim\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

use function in_array;
use function is_array;
use function preg_match;
use function strtoupper;

final class MethodOverrideMiddleware implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (strtoupper($request->getMethod()) !== 'POST') {
            return $handler->handle($request);
        }

        $methodHeader = strtoupper($request->getHeaderLine('X-Http-Method-Override'));

        if (self::isValidMethod($methodHeader)) {
            $request = $request->withMethod($methodHeader);
        } else {
            $body = $request->getParsedBody();

            if (is_array($body) && isset($body['_METHOD']) && is_string($body['_METHOD'])) {
                $override = strtoupper($body['_METHOD']);
                // Safe methods skip CSRF checks, so only apply the method if it isn't one of these.
                if (
                    self::isValidMethod($override)
                    && !in_array($override, ['GET', 'HEAD', 'OPTIONS', 'QUERY', 'TRACE', 'CONNECT'], true)
                ) {
                    $request = $request->withMethod($override);
                }
            }

            if ($request->getBody()->eof()) {
                $request->getBody()->rewind();
            }
        }

        return $handler->handle($request);
    }

    /**
     * Whether the method is a valid HTTP token (RFC 9110, section 5.6.2).
     */
    private static function isValidMethod(string $method): bool
    {
        return preg_match("/^[!#$%&'*+.^_`|~0-9A-Za-z-]+$/", $method) === 1;
    }
}
