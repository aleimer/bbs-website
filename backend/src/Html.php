<?php
declare(strict_types=1);

namespace Bbs;

use Dom;

/**
 * Reduces rich-text HTML from the admin editor to a fixed set of safe tags.
 *
 * Everything else (scripts, styles, event handlers, iframes, classes, inline
 * styles) is removed, so even a manipulated request cannot put active content
 * on the public site. Matches what the editor toolbar can produce.
 */
final class Html
{
    private const KEEP = [
        'p', 'h1', 'h2', 'h3', 'h4', 'strong', 'em', 's', 'u', 'sub', 'sup', 'code',
        'ul', 'ol', 'li', 'blockquote', 'hr', 'br',
        'table', 'thead', 'tbody', 'tr', 'th', 'td',
        'a', 'img',
    ];
    private const MAP = ['b' => 'strong', 'i' => 'em', 'h1' => 'h2', 'h5' => 'h4', 'h6' => 'h4', 'strike' => 's', 'del' => 's'];
    private const DROP = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'select', 'textarea', 'svg', 'math', 'template', 'noscript'];
    private const VOID = ['br', 'hr', 'img'];

    public static function clean(string $html, bool $allowH1 = false): string
    {
        if (trim($html) === '') {
            return '';
        }
        $doc = Dom\HTMLDocument::createFromString('<!DOCTYPE html><body>' . $html, LIBXML_NOERROR, 'UTF-8');
        $out = self::node($doc->body, $allowH1);
        $out = (string) preg_replace('~<p>(?:\s|&nbsp;|\x{00A0}|<br>)*</p>~u', '', $out);
        return trim($out);
    }

    /** Allowed link targets: site-relative paths, anchors, http(s), mailto, tel. */
    public static function safeUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        if (preg_match('~^(?:/(?!/)|#|https?://|mailto:|tel:)~i', $url)) {
            return $url;
        }
        return '';
    }

    private static function node(Dom\Node $node, bool $allowH1 = false): string
    {
        $out = '';
        foreach ($node->childNodes as $c) {
            if ($c instanceof Dom\Text) {
                $out .= htmlspecialchars($c->textContent, ENT_NOQUOTES | ENT_HTML5, 'UTF-8');
                continue;
            }
            if (!$c instanceof Dom\Element) {
                continue;
            }
            $tag = ($allowH1 && $c->localName === 'h1') ? 'h1' : (self::MAP[$c->localName] ?? $c->localName);
            if (in_array($tag, self::DROP, true)) {
                continue;
            }
            if (!in_array($tag, self::KEEP, true)) {
                $out .= self::node($c, $allowH1); // unknown wrapper (div, span, ...): keep the content only
                continue;
            }
            $attrs = self::attrs($tag, $c);
            if ($attrs === null) {
                $out .= self::node($c, $allowH1); // e.g. link with an unsafe URL: keep the text
                continue;
            }
            $out .= in_array($tag, self::VOID, true)
                ? "<$tag$attrs>"
                : "<$tag$attrs>" . self::node($c, $allowH1) . "</$tag>";
        }
        return $out;
    }

    /** @return string|null attribute string, or null if the element must be unwrapped */
    private static function attrs(string $tag, Dom\Element $el): ?string
    {
        $q = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        switch ($tag) {
            case 'a':
                $href = self::safeUrl((string) $el->getAttribute('href'));
                if ($href === '') {
                    return null;
                }
                $a = ' href="' . $q($href) . '"';
                if (preg_match('~^https?://~i', $href)) {
                    $a .= ' rel="noopener"';
                }
                return $a;
            case 'img':
                $src = self::safeUrl((string) $el->getAttribute('src'));
                if ($src === '' || str_starts_with($src, '#') || preg_match('~^(mailto|tel):~i', $src)) {
                    return null;
                }
                return ' src="' . $q($src) . '" alt="' . $q((string) $el->getAttribute('alt')) . '"';
            case 'td':
            case 'th':
                $a = '';
                foreach (['colspan', 'rowspan'] as $name) {
                    $v = (string) $el->getAttribute($name);
                    if (ctype_digit($v) && (int) $v > 1 && (int) $v < 100) {
                        $a .= " $name=\"$v\"";
                    }
                }
                return $a;
            default:
                return '';
        }
    }
}
