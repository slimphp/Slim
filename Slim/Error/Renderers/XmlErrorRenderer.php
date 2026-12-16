<?php

/**
 * Slim Framework (https://slimframework.com)
 *
 * @license https://github.com/slimphp/Slim/blob/4.x/LICENSE.md (MIT License)
 */

declare(strict_types=1);

namespace Slim\Error\Renderers;

use DOMDocument;
use DOMElement;
use Slim\Error\AbstractErrorRenderer;
use Throwable;

use function get_class;

/**
 * Default Slim application XML Error Renderer
 */
class XmlErrorRenderer extends AbstractErrorRenderer
{
    public function __invoke(Throwable $exception, bool $displayErrorDetails): string
    {
        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->xmlStandalone = true;
        $dom->formatOutput = true;

        $errorElement = $dom->createElement('error');
        $dom->appendChild($errorElement);

        $this->appendTextElement($dom, $errorElement, 'message', $this->getErrorTitle($exception));

        if ($displayErrorDetails) {
            do {
                $exceptionElement = $dom->createElement('exception');
                $this->appendTextElement($dom, $exceptionElement, 'type', get_class($exception));
                $this->appendTextElement($dom, $exceptionElement, 'code', (string) $exception->getCode());
                $this->appendTextElement($dom, $exceptionElement, 'message', $exception->getMessage());
                $this->appendTextElement($dom, $exceptionElement, 'file', $exception->getFile());
                $this->appendTextElement($dom, $exceptionElement, 'line', (string) $exception->getLine());
                $errorElement->appendChild($exceptionElement);
            } while ($exception = $exception->getPrevious());
        }

        return (string) $dom->saveXML();
    }

    /**
     * Appends a child element holding the given text. The text goes in a text node,
     * so DOMDocument escapes it (createElement()'s value argument does not escape "&").
     */
    private function appendTextElement(DOMDocument $dom, DOMElement $parent, string $name, string $text): void
    {
        $element = $dom->createElement($name);
        $element->appendChild($dom->createTextNode($text));
        $parent->appendChild($element);
    }
}
