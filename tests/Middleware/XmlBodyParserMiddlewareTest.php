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
use RuntimeException;
use Slim\Middleware\XmlBodyParserMiddleware;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;
use Slim\Psr7\Response;

final class XmlBodyParserMiddlewareTest extends TestCase
{
    public function testParsesValidApplicationXml(): void
    {
        $xml = '<root><foo>bar</foo></root>';
        $stream = (new StreamFactory())->createStream($xml);

        $request = (new ServerRequestFactory())
            ->createServerRequest('POST', '/')
            ->withHeader('Content-Type', 'application/xml')
            ->withBody($stream);

        $middleware = new XmlBodyParserMiddleware();

        $response = $middleware->process($request, new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $parsed = $request->getParsedBody();
                $response = new Response();
                $response->getBody()->write((string)$parsed->foo);

                return $response;
            }
        });

        $this->assertSame('bar', (string)$response->getBody());
    }

    public function testParsesValidTextXml(): void
    {
        $xml = '<root><name>Test</name></root>';
        $stream = (new StreamFactory())->createStream($xml);

        $request = (new ServerRequestFactory())
            ->createServerRequest('POST', '/')
            ->withHeader('Content-Type', 'text/xml')
            ->withBody($stream);

        $middleware = new XmlBodyParserMiddleware();

        $response = $middleware->process($request, new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $parsed = $request->getParsedBody();
                $response = new Response();
                $response->getBody()->write((string)$parsed->name);

                return $response;
            }
        });

        $this->assertSame('Test', (string)$response->getBody());
    }

    public function testSkipsParsingForNonXmlContentType(): void
    {
        $stream = (new StreamFactory())->createStream('<root><x>y</x></root>');

        $request = (new ServerRequestFactory())
            ->createServerRequest('POST', '/')
            ->withHeader('Content-Type', 'application/json')
            ->withBody($stream);

        $middleware = new XmlBodyParserMiddleware();

        $response = $middleware->process($request, new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $parsed = $request->getParsedBody();
                $response = new Response();
                $response->getBody()->write($parsed === null ? 'no-parse' : 'parsed');

                return $response;
            }
        });

        $this->assertSame('no-parse', (string)$response->getBody());
    }

    public function testThrowsExceptionOnInvalidXml(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid XML body');

        $stream = (new StreamFactory())->createStream('<root><unclosed></root>');

        $request = (new ServerRequestFactory())
            ->createServerRequest('POST', '/')
            ->withHeader('Content-Type', 'application/xml')
            ->withBody($stream);

        $middleware = new XmlBodyParserMiddleware();

        $middleware->process($request, new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response();
            }
        });
    }

    public function testRejectsXmlWithEntityDeclaration(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid XML body');

        $stream = (new StreamFactory())->createStream(
            '<!DOCTYPE root [<!ENTITY secret "expanded">]><root>&secret;</root>'
        );

        $request = (new ServerRequestFactory())
            ->createServerRequest('POST', '/')
            ->withHeader('Content-Type', 'application/xml')
            ->withBody($stream);

        $middleware = new XmlBodyParserMiddleware();

        $middleware->process($request, new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response();
            }
        });
    }

    #[DataProvider('unsafeXmlProvider')]
    public function testRejectsUnsafeXml($body): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid XML body');

        $stream = (new StreamFactory())->createStream($body);

        $request = (new ServerRequestFactory())
            ->createServerRequest('POST', '/')
            ->withHeader('Content-Type', 'application/xml')
            ->withBody($stream);

        $middleware = new XmlBodyParserMiddleware();

        $middleware->process($request, new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response();
            }
        });
    }

    #[DataProvider('safeXmlProvider')]
    public function testParsesSafeXml($body, $expected): void
    {
        $stream = (new StreamFactory())->createStream($body);

        $request = (new ServerRequestFactory())
            ->createServerRequest('POST', '/')
            ->withHeader('Content-Type', 'application/xml')
            ->withBody($stream);

        $middleware = new XmlBodyParserMiddleware();
        $handler = new class implements RequestHandlerInterface {
            public ?ServerRequestInterface $request = null;

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->request = $request;

                return new Response();
            }
        };

        $middleware->process($request, $handler);

        $this->assertEquals($expected, $handler->request->getParsedBody());
    }

    public static function unsafeXmlProvider(): array
    {
        return [
            'xml-default-namespace' => [
                '<!DOCTYPE r [<!ATTLIST i xmlns CDATA "urn:x">]><r><i/><i/></r>',
            ],
            'xml-prefixed-default-namespace' => [
                '<!DOCTYPE r [<!ATTLIST i xmlns:p CDATA "urn:x">]><r><i/><i/></r>',
            ],
            'xml-default-attribute' => [
                '<!DOCTYPE r [<!ATTLIST i b CDATA "x">]><r><i/><i/></r>',
            ],
            'xml-utf16le-default-namespace' => [
                "\xFF\xFE" . preg_replace(
                    '/(.)/s',
                    "$1\x00",
                    '<!DOCTYPE r [<!ATTLIST i xmlns CDATA "urn:x">]><r><i/><i/></r>',
                ),
            ],
            'xml-utf32be-default-namespace' => [
                preg_replace(
                    '/(.)/s',
                    "\x00\x00\x00$1",
                    '<!DOCTYPE r [<!ATTLIST i xmlns CDATA "urn:x">]><r><i/><i/></r>',
                ),
            ],
            'xml-utf7-default-namespace' => [
                '<?xml version="1.0" encoding="UTF-7"?>'
                    . '+ADwAIQ-DOCTYPE r [+ADwAIQ-ATTLIST i xmlns CDATA "urn:x">]><r><i/><i/></r>',
            ],
            'xml-ebcdic-default-namespace' => [
                hex2bin(
                    '4c6fa7949340a58599a28996957e7ff14bf07f4085958396848995877e7fc9c2d4f0f3f77f6f6e4c5ac4d6c3e3e8d7c540'
                    . '9940ba4c5ac1e3e3d3c9e2e3408940a7949395a240c3c4c1e3c1407fa499957aa77f6ebb6e4c996e4c89616e4c89616e'
                    . '4c61996e',
                ),
            ],
            'xml-unlisted-encoding' => [
                '<?xml version="1.0" encoding="UTF-7"?><r><i>1</i></r>',
            ],
        ];
    }

    public static function safeXmlProvider(): array
    {
        return [
            'xml-listed-encoding' => [
                '<?xml version="1.0" encoding="ISO-8859-1" standalone="yes"?><r><i>1</i></r>',
                simplexml_load_string('<r><i>1</i></r>'),
            ],
            'xml-declaration-single-quotes-lower-case' => [
                "<?xml version='1.0' encoding='utf-8'?><r><i>1</i></r>",
                simplexml_load_string('<r><i>1</i></r>'),
            ],
            'xml-leading-processing-instruction' => [
                '<?xml-stylesheet href="r.xsl"?><r><i>1</i></r>',
                simplexml_load_string('<?xml-stylesheet href="r.xsl"?><r><i>1</i></r>'),
            ],
            'xml-element-declarations-only' => [
                '<!DOCTYPE r [<!ELEMENT r ANY>]><r><i>1</i></r>',
                simplexml_load_string('<!DOCTYPE r [<!ELEMENT r ANY>]><r><i>1</i></r>'),
            ],
        ];
    }
}
