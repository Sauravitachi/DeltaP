<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * The content of a panel page as plain text, with ids from its links and the choices in its forms.
 * Passwords and hidden fields are left out.
 */
class HtmlText
{
    private const SKIP = ['script', 'style', 'svg', 'noscript', 'template', 'head'];

    private const BLOCKS = ['div', 'p', 'li', 'ul', 'tr', 'table', 'section', 'header', 'form', 'h1', 'h2', 'h3', 'h4', 'h5', 'dt', 'dd', 'label', 'nav'];

    public static function from(string $html): string
    {
        $document = new DOMDocument;
        @$document->loadHTML('<?xml encoding="utf-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $body = (new DOMXPath($document))->query('//*[contains(concat(" ", normalize-space(@class), " "), " page-body ")]')->item(0) ?? $document->documentElement;
        $text = $body ? self::node($body) : '';

        return trim(preg_replace(['/[^\S\n]+/u', '/ ?\n[ \n|]*/u'], [' ', "\n"], $text));
    }

    private static function node(DOMNode $node): string
    {
        if (! $node instanceof DOMElement) {
            return $node->nodeType === XML_TEXT_NODE ? preg_replace('/\s+/u', ' ', $node->nodeValue) : '';
        }
        if (in_array($node->tagName, self::SKIP, true)) {
            return '';
        }

        if (in_array($node->tagName, ['input', 'textarea'], true)) {
            $type = $node->getAttribute('type');
            $value = $node->tagName === 'textarea' ? $node->textContent : $node->getAttribute('value');

            return in_array($type, ['hidden', 'password', 'submit', 'button'], true) ? '' : " [{$node->getAttribute('name')}".($value !== '' ? "=$value" : '').($node->hasAttribute('checked') ? ' checked' : '').'] ';
        }

        if ($node->tagName === 'select') {
            $options = [];
            foreach ($node->getElementsByTagName('option') as $option) {
                $options[] = $option->getAttribute('value').'='.trim(preg_replace('/\s+/u', ' ', $option->textContent)).($option->hasAttribute('selected') ? ' (selected)' : '');
            }

            return " [{$node->getAttribute('name')}: ".implode('; ', array_slice($options, 0, 60)).(count($options) > 60 ? '; more' : '').'] ';
        }

        $text = '';
        foreach ($node->childNodes as $child) {
            $text .= self::node($child);
        }

        $address = $node->tagName === 'a' ? $node->getAttribute('href') : ($node->tagName === 'form' ? $node->getAttribute('action') : '');
        if (preg_match('~/\d+(?:/|$)~', $path = (string) parse_url($address, PHP_URL_PATH))) {
            $text .= " ($path)";
        }

        return match (true) {
            in_array($node->tagName, ['td', 'th'], true) => "$text | ",
            in_array($node->tagName, self::BLOCKS, true) || $node->tagName === 'br' => "\n$text\n",
            default => $text,
        };
    }
}
