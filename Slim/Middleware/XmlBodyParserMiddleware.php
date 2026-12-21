<?php

/**
 * Slim Framework (https://slimframework.com)
 *
 * @license https://github.com/slimphp/Slim/blob/5.x/LICENSE.md (MIT License)
 */

declare(strict_types=1);

namespace Slim\Middleware;

use DOMDocument;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use SimpleXMLElement;
use Slim\Exception\HttpBadRequestException;

final class XmlBodyParserMiddleware implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $method = $request->getMethod();
        $contentType = $request->getHeaderLine('Content-Type');

        if (!in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return $handler->handle($request);
        }

        if ($this->isXmlMediaType($contentType)) {
            $body = (string)$request->getBody();

            if (!$this->isSafeToLoad($body)) {
                throw new HttpBadRequestException($request, 'Invalid XML body');
            }

            $backup = libxml_use_internal_errors(true);
            $document = new DOMDocument();
            $loaded = $document->loadXML($body, LIBXML_NONET | LIBXML_NO_XXE);

            libxml_clear_errors();
            libxml_use_internal_errors($backup);

            if (!$loaded || ($document->doctype !== null && $document->doctype->entities->length > 0)) {
                throw new HttpBadRequestException($request, 'Invalid XML body');
            }

            $xml = simplexml_import_dom($document);
            if (!$xml instanceof SimpleXMLElement) {
                throw new HttpBadRequestException($request, 'Invalid XML body');
            }

            $request = $request->withParsedBody($xml);
        }

        return $handler->handle($request);
    }

    private function isXmlMediaType(string $contentType): bool
    {
        $contentType = strtolower(trim(explode(';', $contentType)[0]));

        return $contentType === 'application/xml'
            || $contentType === 'text/xml'
            || str_ends_with($contentType, '+xml');
    }

    /**
     * Can libxml load the document without expanding entities or DTD default attributes?
     */
    private function isSafeToLoad(string $xml): bool
    {
        $markup = ltrim(str_replace("\0", '', $xml), "\xEF\xBB\xBF\xFE\xFF \t\r\n");

        if (!$this->hasAsciiMarkup($markup)) {
            return false;
        }

        $declaresDtdContent = strpos($markup, '<!ENTITY') !== false || strpos($markup, '<!ATTLIST') !== false;

        return strpos($markup, '<!DOCTYPE') === false || !$declaresDtdContent;
    }

    /**
     * Is the markup in an encoding that writes it as ASCII?
     */
    private function hasAsciiMarkup(string $markup): bool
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
}
