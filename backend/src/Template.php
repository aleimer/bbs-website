<?php
declare(strict_types=1);

namespace Bbs;

/**
 * Fills the templates built by Astro (frontend/) with content.
 *   {{name}}    -> value, HTML-escaped
 *   {{{name}}}  -> value inserted as raw HTML
 * Missing values become empty strings. Replacement is a single pass, so
 * placeholders inside inserted content are never expanded.
 */
final class Template
{
    /** @var array<string, string> */
    private static array $cache = [];

    public static function render(string $name, array $data = []): string
    {
        return (string) preg_replace_callback(
            '/\{\{\{\s*(\w+)\s*\}\}\}|\{\{\s*(\w+)\s*\}\}/',
            static function (array $m) use ($data): string {
                if ($m[1] !== '') {
                    return (string) ($data[$m[1]] ?? '');
                }
                return self::e((string) ($data[$m[2]] ?? ''));
            },
            self::load($name),
        );
    }

    /** Render a snippet once per item and concatenate. */
    public static function each(string $name, iterable $items): string
    {
        $out = '';
        foreach ($items as $item) {
            $out .= self::render($name, $item);
        }
        return $out;
    }

    public static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }

    private static function load(string $name): string
    {
        if (isset(self::$cache[$name])) {
            return self::$cache[$name];
        }
        if (!preg_match('~^[a-z0-9-]+(/[a-z0-9-]+)?$~', $name)) {
            throw new \InvalidArgumentException("Invalid template name: $name");
        }
        $file = Paths::templates() . "/$name.html";
        if (!is_file($file)) {
            throw new \RuntimeException("Template missing: $name – run the frontend build first.");
        }
        $html = (string) file_get_contents($file);
        if (str_starts_with($name, 'snippets/')) {
            // Astro prefixes every output with a doctype; snippets are fragments.
            $html = trim((string) preg_replace('/^<!DOCTYPE html>/i', '', $html));
        }
        return self::$cache[$name] = $html;
    }
}
