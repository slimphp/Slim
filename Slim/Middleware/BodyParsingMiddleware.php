<?php

/**
 * Slim Framework (https://slimframework.com)
 *
 * @license https://github.com/slimphp/Slim/blob/4.x/LICENSE.md (MIT License)
 */

declare(strict_types=1);

namespace Slim\Middleware;

use DOMDocument;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RuntimeException;
use SimpleXMLElement;

use function count;
use function explode;
use function is_array;
use function is_object;
use function is_string;
use function json_decode;
use function libxml_clear_errors;
use function libxml_disable_entity_loader;
use function libxml_use_internal_errors;
use function ltrim;
use function parse_str;
use function preg_match;
use function simplexml_import_dom;
use function str_replace;
use function strpos;
use function strstr;
use function strtolower;
use function trim;

use const LIBXML_VERSION;

/** @api */
class BodyParsingMiddleware implements MiddlewareInterface
{
    /**
     * @var callable[]
     */
    protected array $bodyParsers;

    /**
     * @param callable[] $bodyParsers list of body parsers as an associative array of mediaType => callable
     */
    public function __construct(array $bodyParsers = [])
    {
        $this->registerDefaultBodyParsers();

        foreach ($bodyParsers as $mediaType => $parser) {
            $this->registerBodyParser($mediaType, $parser);
        }
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $parsedBody = $request->getParsedBody();

        if (empty($parsedBody)) {
            $parsedBody = $this->parseBody($request);
            $request = $request->withParsedBody($parsedBody);
        }

        return $handler->handle($request);
    }

    /**
     * @param string $mediaType A HTTP media type (excluding content-type params).
     * @param callable $callable A callable that returns parsed contents for media type.
     */
    public function registerBodyParser(string $mediaType, callable $callable): self
    {
        $this->bodyParsers[strtolower(trim($mediaType))] = $callable;
        return $this;
    }

    /**
     * @param string $mediaType A HTTP media type (excluding content-type params).
     */
    public function hasBodyParser(string $mediaType): bool
    {
        return isset($this->bodyParsers[strtolower(trim($mediaType))]);
    }

    /**
     * @param string $mediaType A HTTP media type (excluding content-type params).
     * @throws RuntimeException
     */
    public function getBodyParser(string $mediaType): callable
    {
        $mediaType = strtolower(trim($mediaType));
        if (!isset($this->bodyParsers[$mediaType])) {
            throw new RuntimeException('No parser for type ' . $mediaType);
        }
        return $this->bodyParsers[$mediaType];
    }

    protected function registerDefaultBodyParsers(): void
    {
        $this->registerBodyParser('application/json', static function ($input) {
            /** @var string $input */
            $result = json_decode($input, true);

            if (!is_array($result)) {
                return null;
            }

            return $result;
        });

        $this->registerBodyParser('application/x-www-form-urlencoded', static function ($input) {
            /** @var string $input */

            // Truncate at the first NUL byte, as parse_str() throws a ValueError on them since PHP 8.6
            $beforeNulByte = strstr($input, "\0", true);
            if ($beforeNulByte !== false) {
                $input = $beforeNulByte;
            }

            parse_str($input, $data);

            return $data;
        });

        $xmlCallable = static function ($input) {
            /** @var string $input */

            if (trim($input) === '') {
                return null;
            }

            $backup = self::disableXmlEntityLoader(true);
            $backup_errors = libxml_use_internal_errors(true);

            try {
                return self::parseXml($input);
            } finally {
                self::disableXmlEntityLoader($backup);
                libxml_clear_errors();
                libxml_use_internal_errors($backup_errors);
            }
        };

        $this->registerBodyParser('application/xml', $xmlCallable);
        $this->registerBodyParser('text/xml', $xmlCallable);
    }

    /**
     * @return null|array<mixed>|object
     */
    protected function parseBody(ServerRequestInterface $request)
    {
        $mediaType = $this->getMediaType($request);
        if ($mediaType === null) {
            return null;
        }

        // Check if this specific media type has a parser registered first
        if (!isset($this->bodyParsers[$mediaType])) {
            // If not, look for a media type with a structured syntax suffix (RFC 6839)
            $parts = explode('+', $mediaType);
            if (count($parts) >= 2) {
                $mediaType = 'application/' . $parts[count($parts) - 1];
            }
        }

        if (isset($this->bodyParsers[$mediaType])) {
            $body = (string)$request->getBody();
            $parsed = $this->bodyParsers[$mediaType]($body);

            if ($parsed !== null && !is_object($parsed) && !is_array($parsed)) {
                throw new RuntimeException(
                    'Request body media type parser return value must be an array, an object, or null'
                );
            }

            return $parsed;
        }

        return null;
    }

    /**
     * @return string|null The serverRequest media type, minus content-type params
     */
    protected function getMediaType(ServerRequestInterface $request): ?string
    {
        $contentType = $request->getHeader('Content-Type')[0] ?? null;

        if (is_string($contentType) && trim($contentType) !== '') {
            $contentTypeParts = explode(';', $contentType);
            return strtolower(trim($contentTypeParts[0]));
        }

        return null;
    }

    private static function parseXml(string $input): ?SimpleXMLElement
    {
        if (!self::isSafeToLoad($input)) {
            return null;
        }

        $document = new DOMDocument();
        if (!$document->loadXML($input)) {
            return null;
        }

        if ($document->doctype !== null && $document->doctype->entities->length > 0) {
            return null;
        }

        return simplexml_import_dom($document);
    }

    /**
     * Can libxml load the document without expanding entities or DTD default attributes?
     */
    private static function isSafeToLoad(string $xml): bool
    {
        $markup = ltrim(str_replace("\0", '', $xml), "\xEF\xBB\xBF\xFE\xFF \t\r\n");

        if (!self::hasAsciiMarkup($markup)) {
            return false;
        }

        $declaresDtdContent = strpos($markup, '<!ENTITY') !== false || strpos($markup, '<!ATTLIST') !== false;

        return strpos($markup, '<!DOCTYPE') === false || !$declaresDtdContent;
    }

    /**
     * Is the markup in an encoding that writes it as ASCII?
     */
    private static function hasAsciiMarkup(string $markup): bool
    {
        if (strpos($markup, '<') !== 0) {
            // an encoding such as EBCDIC
            return false;
        }

        if (preg_match('/^<\?xml\s/', $markup) !== 1) {
            // no XML declaration
            return true;
        }

        // the document starts with an XML declaration
        $declaration = '/^<\?xml\s+version\s*=\s*(["\'])[\w.:-]+\1'
            . '(?:\s+encoding\s*=\s*(["\'])(?:UTF-?8|UTF-?16(?:LE|BE)?|US-ASCII|ISO-8859-\d{1,2}'
            . '|windows-(?:125[0-8]|874|93[26]|949|950)|KOI8-[RU]|Shift_JIS|EUC-(?:JP|KR)|GB2312|GBK|GB18030|Big5)\2)?'
            . '(?:\s+standalone\s*=\s*(["\'])(?:yes|no)\3)?\s*\?>/i';

        return preg_match($declaration, $markup) === 1;
    }

    protected static function disableXmlEntityLoader(bool $disable): bool
    {
        if (LIBXML_VERSION >= 20900) {
            // libxml >= 2.9.0 disables entity loading by default, so it is
            // safe to skip the real call (deprecated in PHP 8).
            return true;
        }

        // @codeCoverageIgnoreStart
        return libxml_disable_entity_loader($disable);
        // @codeCoverageIgnoreEnd
    }
}
