<?php

/**
 * Slim Framework (https://slimframework.com)
 *
 * @license https://github.com/slimphp/Slim/blob/5.x/LICENSE.md (MIT License)
 */

declare(strict_types=1);

namespace Slim\Tests\Middleware;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Middleware\FormBodyParserMiddleware;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;
use Slim\Psr7\Response;

final class FormBodyParserMiddlewareTest extends TestCase
{
    #[DataProvider('formDataProvider')]
    public function testParsesFormData(string $body, string $expected): void
    {
        $stream = (new StreamFactory())->createStream($body);

        $request = (new ServerRequestFactory())
            ->createServerRequest('POST', '/')
            ->withHeader('Content-Type', 'application/x-www-form-urlencoded')
            ->withBody($stream);

        $middleware = new FormBodyParserMiddleware();
        $response = $middleware->process(
            $request,
            new class implements RequestHandlerInterface {
                public function handle(ServerRequestInterface $request): ResponseInterface
                {
                    $parsed = $request->getParsedBody();
                    $response = new Response();
                    $response->getBody()->write(json_encode($parsed, JSON_THROW_ON_ERROR));

                    return $response;
                }
            },
        );

        $this->assertSame($expected, (string)$response->getBody());
    }

    /** @return array<string, array{string, string}> */
    public static function formDataProvider(): array
    {
        return [
            'regular form data' => ['foo=bar&baz=qux', '{"foo":"bar","baz":"qux"}'],
            'empty form data' => ['', '[]'],
            'embedded raw NUL' => ["foo=bar\0&baz=qux", '{"foo":"bar"}'],
            'leading raw NUL' => ["\0foo=bar", '[]'],
            'encoded NUL' => ['foo=bar%00qux&baz=quux', '{"foo":"bar\u0000qux","baz":"quux"}'],
        ];
    }

    public function testSkipsParsingForNonFormContentType(): void
    {
        $stream = (new StreamFactory())->createStream('foo=bar&baz=qux');

        $request = (new ServerRequestFactory())
            ->createServerRequest('POST', '/')
            ->withHeader('Content-Type', 'text/plain')
            ->withBody($stream);

        $middleware = new FormBodyParserMiddleware();
        $response = $middleware->process(
            $request,
            new class implements RequestHandlerInterface {
                public function handle(
                    ServerRequestInterface $request,
                ): ResponseInterface {
                    $parsed = $request->getParsedBody();
                    $response = new Response();
                    $response->getBody()->write($parsed === null ? 'no-parse' : 'parsed');

                    return $response;
                }
            },
        );

        $this->assertSame('no-parse', (string)$response->getBody());
    }
}
