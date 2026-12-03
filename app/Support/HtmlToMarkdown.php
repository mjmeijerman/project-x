<?php

declare(strict_types=1);

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * The way back: the visual editor's HTML becomes the markdown we store.
 *
 * Markdown is the stored format and the visual editor is a second view of it, so coming
 * back is not "take whatever the browser sends": it is a small, fixed set of tags turned
 * into the construct that renders them again. What the set does not carry - a tag nobody
 * mapped, a merged table cell, an attribute with no markdown equivalent - is refused
 * before the editor opens rather than dropped on save; MarkdownRoundTrip is the question
 * and this class is the answer.
 */
final class HtmlToMarkdown
{
    private function __construct() {}

    public static function convert(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $document = new DOMDocument;

        $previous = libxml_use_internal_errors(true);

        // The charset is declared inside the document: without it a body in Dutch loses
        // every accent the moment it passes through the editor.
        $document->loadHTML(
            '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body><div id="editor-root">'.$html.'</div></body></html>',
        );

        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $document->getElementById('editor-root');

        if (! $root instanceof DOMElement) {
            return '';
        }

        $markdown = self::blocks($root);
        $markdown = preg_replace('/[ \t]+\n/', "\n", $markdown) ?? $markdown;
        $markdown = preg_replace('/\n{3,}/', "\n\n", $markdown) ?? $markdown;

        return trim($markdown);
    }

    private static function blocks(DOMNode $parent): string
    {
        $parts = [];

        foreach (self::children($parent) as $node) {
            if ($node instanceof DOMText) {
                $text = self::escape($node->textContent);

                if ($text !== '') {
                    $parts[] = $text;
                }

                continue;
            }

            if ($node instanceof DOMElement) {
                $parts[] = self::block($node);
            }
        }

        $parts = array_values(array_filter($parts, static fn (string $part): bool => trim($part) !== ''));

        return implode("\n\n", $parts);
    }

    private static function block(DOMElement $element): string
    {
        $tag = strtolower($element->nodeName);

        if (preg_match('/^h([1-6])$/', $tag, $match) === 1) {
            return str_repeat('#', (int) $match[1]).' '.trim(self::inlineChildren($element));
        }

        return match ($tag) {
            'p' => trim(self::inlineChildren($element)),
            'pre' => self::code($element),
            'blockquote' => self::quote($element),
            'ul' => self::listing($element, false, 0),
            'ol' => self::listing($element, true, 0),
            'table' => self::table($element),
            'hr' => '---',
            'br', 'script', 'style' => '',
            default => self::blocks($element),
        };
    }

    private static function inlineChildren(DOMNode $parent): string
    {
        $text = '';

        foreach (self::children($parent) as $node) {
            $text .= self::inline($node);
        }

        return $text;
    }

    private static function inline(DOMNode $node): string
    {
        if ($node instanceof DOMText) {
            return self::escape($node->textContent);
        }

        if (! $node instanceof DOMElement) {
            return '';
        }

        $inner = static fn (DOMNode $parent): string => self::inlineChildren($parent);

        return match (strtolower($node->nodeName)) {
            'strong', 'b' => self::wrap($inner($node), '**'),
            'em', 'i' => self::wrap($inner($node), '*'),
            's', 'del', 'strike' => self::wrap($inner($node), '~~'),
            'code' => self::inlineCode($node->textContent),
            'a' => self::link($node, $inner($node)),
            'img' => self::image($node),
            'br' => "  \n",
            'input', 'ul', 'ol', 'script', 'style' => '',
            default => $inner($node),
        };
    }

    private static function listing(DOMElement $list, bool $ordered, int $depth): string
    {
        $lines = [];
        $index = 1;

        foreach (self::children($list) as $item) {
            if (! $item instanceof DOMElement || strtolower($item->nodeName) !== 'li') {
                continue;
            }

            $box = self::taskBox($item);
            $marker = $ordered ? $index.'. ' : '- ';
            $lines[] = str_repeat('   ', $depth).$marker.$box.trim(self::inlineChildren($item));
            $index++;

            foreach (self::children($item) as $child) {
                if (! $child instanceof DOMElement) {
                    continue;
                }

                $tag = strtolower($child->nodeName);

                if ($tag === 'ul' || $tag === 'ol') {
                    $lines[] = self::listing($child, $tag === 'ol', $depth + 1);
                }
            }
        }

        return implode("\n", $lines);
    }

    /**
     * A checkbox in a list item, as the notation markdown understands: `- [x] item`.
     */
    private static function taskBox(DOMElement $item): string
    {
        foreach (self::children($item) as $child) {
            if (! $child instanceof DOMElement || strtolower($child->nodeName) !== 'input') {
                continue;
            }

            if (strtolower($child->getAttribute('type')) !== 'checkbox') {
                continue;
            }

            return $child->hasAttribute('checked') ? '[x] ' : '[ ] ';
        }

        return '';
    }

    private static function code(DOMElement $element): string
    {
        $language = '';

        foreach ($element->getElementsByTagName('code') as $code) {
            if (preg_match('/language-([a-z0-9+#-]+)/i', $code->getAttribute('class'), $match) === 1) {
                $language = strtolower($match[1]);
            }
        }

        $text = rtrim($element->textContent, "\n");

        return '```'.$language."\n".$text."\n```";
    }

    private static function quote(DOMElement $element): string
    {
        $inner = self::blocks($element);
        $lines = [];

        foreach (explode("\n", $inner) as $line) {
            $lines[] = rtrim('> '.$line);
        }

        return implode("\n", $lines);
    }

    /**
     * A plain table as a pipe table. A merged cell has no markdown notation, which is why
     * the panel refuses a body that carries one instead of flattening it here.
     */
    private static function table(DOMElement $element): string
    {
        $rows = [];

        foreach ($element->getElementsByTagName('tr') as $row) {
            $cells = [];

            foreach (self::children($row) as $cell) {
                if (! $cell instanceof DOMElement) {
                    continue;
                }

                if (! in_array(strtolower($cell->nodeName), ['td', 'th'], true)) {
                    continue;
                }

                $text = trim(preg_replace('/\s+/', ' ', self::inlineChildren($cell)) ?? '');
                $cells[] = str_replace('|', '\|', $text);
            }

            if ($cells !== []) {
                $rows[] = $cells;
            }
        }

        if ($rows === []) {
            return '';
        }

        $header = array_shift($rows);
        $lines = ['| '.implode(' | ', $header).' |'];
        $lines[] = '| '.implode(' | ', array_map(static fn (string $cell): string => '---', $header)).' |';

        foreach ($rows as $row) {
            $lines[] = '| '.implode(' | ', $row).' |';
        }

        return implode("\n", $lines);
    }

    private static function link(DOMElement $element, string $text): string
    {
        $href = $element->getAttribute('href');
        $text = trim($text);

        if ($href === '') {
            return $text;
        }

        return '['.($text === '' ? $href : $text).']('.$href.')';
    }

    private static function image(DOMElement $element): string
    {
        $source = $element->getAttribute('src');

        if ($source === '') {
            return '';
        }

        return '!['.$element->getAttribute('alt').']('.$source.')';
    }

    private static function inlineCode(string $text): string
    {
        $fence = str_contains($text, '`') ? '``' : '`';

        return $fence.$text.$fence;
    }

    private static function wrap(string $text, string $mark): string
    {
        $text = trim($text);

        return $text === '' ? '' : $mark.$text.$mark;
    }

    /**
     * Text that reads as text: the characters markdown would otherwise interpret are
     * escaped, so a body about `$a * $b` does not turn into emphasis on the next render.
     */
    private static function escape(string $text): string
    {
        $text = preg_replace('/\s+/', ' ', $text) ?? $text;

        return preg_replace('/([\\\\`*_\[\]])/', '\\\\$1', $text) ?? $text;
    }

    /**
     * @return list<DOMNode>
     */
    private static function children(DOMNode $parent): array
    {
        $children = [];

        foreach ($parent->childNodes as $child) {
            $children[] = $child;
        }

        return $children;
    }
}
