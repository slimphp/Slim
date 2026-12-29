<?php

/**
 * Slim Framework (https://slimframework.com)
 *
 * @license https://github.com/slimphp/Slim/blob/4.x/LICENSE.md (MIT License)
 */

declare(strict_types=1);

namespace Slim\Tests\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RuntimeException;
use Slim\Middleware\BodyParsingMiddleware;
use Slim\Tests\TestCase;

use function is_string;
use function preg_replace;
use function simplexml_load_string;

class BodyParsingMiddlewareTest extends TestCase
{
    /**
     * Create a request handler that simply assigns the $request that it receives to a public property
     * of the returned response, so that we can then inspect that request.
     */
    protected function createRequestHandler(): RequestHandlerInterface
    {
        $response = $this->createResponse();
        return new class ($response) implements RequestHandlerInterface {
            private $response;
            public $request;

            public function __construct(ResponseInterface $response)
            {
                $this->response = $response;
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->request = $request;
                return $this->response;
            }
        };
    }

    /**
     * @param string $contentType
     * @param string $body
     * @return ServerRequestInterface
     */
    protected function createRequestWithBody($contentType, $body)
    {
        $request = $this->createServerRequest('/', 'POST');
        if (is_string($contentType)) {
            $request = $request->withHeader('Content-Type', $contentType);
        }
        if (is_string($body)) {
            $request = $request->withBody($this->createStream($body));
        }
        return $request;
    }


    public static function parsingProvider()
    {
        return [
            'form' => [
                'application/x-www-form-urlencoded;charset=utf8',
                'foo=bar',
                ['foo' => 'bar'],
            ],
            'form-with-nul-byte' => [
                'application/x-www-form-urlencoded',
                "foo=bar\0&baz=qux",
                ['foo' => 'bar'],
            ],
            'form-starting-with-nul-byte' => [
                'application/x-www-form-urlencoded',
                "\0foo=bar",
                [],
            ],
            'json' => [
                "application/json",
                '{"foo":"bar"}',
                ['foo' => 'bar'],
            ],
            'json-with-charset' => [
                "application/json\t ; charset=utf8",
                '{"foo":"bar"}',
                ['foo' => 'bar'],
            ],
            'json-suffix' => [
                'application/vnd.api+json;charset=utf8',
                '{"foo":"bar"}',
                ['foo' => 'bar'],
            ],
            'xml' => [
                'application/xml',
                '<person><name>John</name></person>',
                simplexml_load_string('<person><name>John</name></person>'),
            ],
            'xml-suffix' => [
                'application/hal+xml;charset=utf8',
                '<person><name>John</name></person>',
                simplexml_load_string('<person><name>John</name></person>'),
            ],
            'text-xml' => [
                'text/xml',
                '<person><name>John</name></person>',
                simplexml_load_string('<person><name>John</name></person>'),
            ],
            'invalid-json' => [
                'application/json;charset=utf8',
                '{"foo"}/bar',
                null,
            ],
            'valid-json-but-not-an-array' => [
                'application/json;charset=utf8',
                '"foo bar"',
                null,
            ],
            'unknown-contenttype' => [
                'text/foo+bar',
                '"foo bar"',
                null,
            ],
            'empty-contenttype' => [
                '',
                '"foo bar"',
                null,
            ],
            'no-contenttype' => [
                null,
                '"foo bar"',
                null,
            ],
            'invalid-contenttype' => [
                'foo',
                '"foo bar"',
                null,
            ],
            'invalid-xml' => [
                'application/xml',
                '<person><name>John</name></invalid>',
                null,
            ],
            'invalid-textxml' => [
                'text/xml',
                '<person><name>John</name></invalid>',
                null,
            ],
            'empty-xml' => [
                'application/xml',
                '',
                null,
            ],
            'whitespace-xml' => [
                'application/xml',
                " \n ",
                null,
            ],
            'xml-internal-entity' => [
                'application/xml',
                '<!DOCTYPE x [<!ENTITY a "expanded">]><root>&a;&a;</root>',
                null,
            ],
            'textxml-internal-entity' => [
                'text/xml',
                '<!DOCTYPE x [<!ENTITY a "expanded">]><root>&a;&a;</root>',
                null,
            ],
            'suffix-xml-internal-entity' => [
                'application/atom+xml',
                '<!DOCTYPE x [<!ENTITY a "expanded">]><root>&a;&a;</root>',
                null,
            ],
            'xml-entity-declared-by-parameter-entity' => [
                'application/xml',
                '<!DOCTYPE x [<!ENTITY % p "<!ENTITY a \'expanded\'>"> %p;]><root>&a;</root>',
                null,
            ],
            'xml-utf16le-internal-entity' => [
                'application/xml',
                "\xFF\xFE" . preg_replace(
                    '/(.)/s',
                    "$1\x00",
                    '<?xml version="1.0" encoding="UTF-16"?><!DOCTYPE x [<!ENTITY a "expanded">]><root>&a;</root>'
                ),
                null,
            ],
            'xml-doctype-without-entities' => [
                'application/xml',
                '<!DOCTYPE html><html><body>John</body></html>',
                simplexml_load_string('<!DOCTYPE html><html><body>John</body></html>'),
            ],
            'xml-external-dtd' => [
                'application/rss+xml',
                '<!DOCTYPE rss SYSTEM "http://example.invalid/rss.dtd"><rss><title>John</title></rss>',
                simplexml_load_string(
                    '<!DOCTYPE rss SYSTEM "http://example.invalid/rss.dtd"><rss><title>John</title></rss>'
                ),
            ],
            'xml-default-namespace' => [
                'application/xml',
                '<!DOCTYPE r [<!ATTLIST i xmlns CDATA "urn:x">]><r><i/><i/></r>',
                null,
            ],
            'xml-prefixed-default-namespace' => [
                'application/xml',
                '<!DOCTYPE r [<!ATTLIST i xmlns:p CDATA "urn:x">]><r><i/><i/></r>',
                null,
            ],
            'xml-default-attribute' => [
                'application/xml',
                '<!DOCTYPE r [<!ATTLIST i b CDATA "x">]><r><i/><i/></r>',
                null,
            ],
            'xml-utf16le-default-namespace' => [
                'application/xml',
                "\xFF\xFE" . preg_replace(
                    '/(.)/s',
                    "$1\x00",
                    '<!DOCTYPE r [<!ATTLIST i xmlns CDATA "urn:x">]><r><i/><i/></r>'
                ),
                null,
            ],
            'xml-utf32be-default-namespace' => [
                'application/xml',
                preg_replace(
                    '/(.)/s',
                    "\x00\x00\x00$1",
                    '<!DOCTYPE r [<!ATTLIST i xmlns CDATA "urn:x">]><r><i/><i/></r>'
                ),
                null,
            ],
            'xml-utf7-default-namespace' => [
                'application/xml',
                '<?xml version="1.0" encoding="UTF-7"?>'
                    . '+ADwAIQ-DOCTYPE r [+ADwAIQ-ATTLIST i xmlns CDATA "urn:x">]><r><i/><i/></r>',
                null,
            ],
            'xml-ebcdic-default-namespace' => [
                'application/xml',
                hex2bin(
                    '4c6fa7949340a58599a28996957e7ff14bf07f4085958396848995877e7fc9c2d4f0f3f77f6f6e4c5ac4d6c3e3e8d7c540'
                    . '9940ba4c5ac1e3e3d3c9e2e3408940a7949395a240c3c4c1e3c1407fa499957aa77f6ebb6e4c996e4c89616e4c89616e'
                    . '4c61996e'
                ),
                null,
            ],
            'xml-unlisted-encoding' => [
                'application/xml',
                '<?xml version="1.0" encoding="UTF-7"?><r><i>1</i></r>',
                null,
            ],
            'xml-listed-encoding' => [
                'application/xml',
                '<?xml version="1.0" encoding="ISO-8859-1" standalone="yes"?><r><i>1</i></r>',
                simplexml_load_string('<r><i>1</i></r>'),
            ],
            'xml-declaration-single-quotes-lower-case' => [
                'application/xml',
                "<?xml version='1.0' encoding='utf-8'?><r><i>1</i></r>",
                simplexml_load_string('<r><i>1</i></r>'),
            ],
            'xml-leading-processing-instruction' => [
                'application/xml',
                '<?xml-stylesheet href="r.xsl"?><r><i>1</i></r>',
                simplexml_load_string('<?xml-stylesheet href="r.xsl"?><r><i>1</i></r>'),
            ],
            'xml-element-declarations-only' => [
                'application/xml',
                '<!DOCTYPE r [<!ELEMENT r ANY>]><r><i>1</i></r>',
                simplexml_load_string('<!DOCTYPE r [<!ELEMENT r ANY>]><r><i>1</i></r>'),
            ],
        ];
    }

    /**
     * @dataProvider parsingProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('parsingProvider')]
    public function testParsing($contentType, $body, $expected)
    {
        $request = $this->createRequestWithBody($contentType, $body);

        $middleware = new BodyParsingMiddleware();
        $requestHandler = $this->createRequestHandler();
        $middleware->process($request, $requestHandler);

        $this->assertEquals($expected, $requestHandler->request->getParsedBody());
    }

    public function testParsingWithARegisteredParser()
    {
        $request = $this->createRequestWithBody('application/vnd.api+json', '{"foo":"bar"}');

        $parsers = [
            'application/vnd.api+json' => function ($input) {
                return ['data' => $input];
            },
        ];
        $middleware = new BodyParsingMiddleware($parsers);
        $requestHandler = $this->createRequestHandler();
        $middleware->process($request, $requestHandler);

        $this->assertSame(['data' => '{"foo":"bar"}'], $requestHandler->request->getParsedBody());
    }

    public function testParsingFailsWhenAnInvalidTypeIsReturned()
    {
        $request = $this->createRequestWithBody('application/json;charset=utf8', '{"foo":"bar"}');

        $parsers = [
            'application/json' => function ($input) {
                return 10; // invalid - should return null, array or object
            },
        ];
        $middleware = new BodyParsingMiddleware($parsers);

        $this->expectException(RuntimeException::class);
        $middleware->process($request, $this->createRequestHandler());
    }

    public function testSettingAndGettingAParser()
    {
        $middleware = new BodyParsingMiddleware();
        $parser = function ($input) {
            return ['data' => $input];
        };

        $this->assertFalse($middleware->hasBodyParser('text/foo'));

        $middleware->registerBodyParser('text/foo', $parser);
        $this->assertTrue($middleware->hasBodyParser('text/foo'));

        $this->assertSame($parser, $middleware->getBodyParser('text/foo'));
    }

    public function testMediaTypeIsCaseInsensitive()
    {
        $middleware = new BodyParsingMiddleware();
        $parser = function ($input) {
            return ['custom' => $input];
        };

        $middleware->registerBodyParser('Application/Vnd.Custom+JSON', $parser);
        $this->assertTrue($middleware->hasBodyParser('application/vnd.custom+json'));
        $this->assertSame($parser, $middleware->getBodyParser('APPLICATION/VND.CUSTOM+JSON'));

        $request = $this->createRequestWithBody('application/vnd.custom+json', '{"a":1}');
        $handler = $this->createRequestHandler();
        $middleware->process($request, $handler);
        $this->assertSame(['custom' => '{"a":1}'], $handler->request->getParsedBody());
    }

    public function testGettingUnknownParser()
    {
        $middleware = new BodyParsingMiddleware();

        $this->expectException(RuntimeException::class);
        $middleware->getBodyParser('text/foo');
    }
}
