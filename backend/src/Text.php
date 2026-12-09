<?php
declare(strict_types=1);

namespace Bbs;

final class Text
{
    /** URL slug: lowercase ASCII, German umlauts transliterated. */
    public static function slug(string $text): string
    {
        $text = strtr(mb_strtolower(trim($text), 'UTF-8'), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
        $text = (string) preg_replace('/[^a-z0-9]+/', '-', $text);
        return trim($text, '-');
    }

    /** Plain-text excerpt of HTML, e.g. for meta descriptions. */
    public static function excerpt(string $html, int $length = 160): string
    {
        // Block ends and line breaks become spaces, so "…2020</p><p>Gewinner" doesn't glue words together.
        $html = (string) preg_replace('~<br\s*/?>|</(?:p|h[1-6]|li|td|th|div|blockquote)>~i', ' ', $html);
        $text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        if (mb_strlen($text) <= $length) {
            return $text;
        }
        return rtrim(mb_substr($text, 0, $length - 1)) . '…';
    }

    /** 2026-12-09 -> 09.12.2026 */
    public static function date(string $iso): string
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $iso);
        return $d === false ? $iso : $d->format('d.m.Y');
    }

    /** Date range for events: 09.–11.12.2026, 30.11.–02.12.2026, or a single date. */
    public static function dateRange(string $start, ?string $end): string
    {
        if ($end === null || $end === '' || $end === $start) {
            return self::date($start);
        }
        $s = \DateTimeImmutable::createFromFormat('!Y-m-d', $start);
        $e = \DateTimeImmutable::createFromFormat('!Y-m-d', $end);
        if ($s === false || $e === false) {
            return self::date($start) . ' – ' . self::date($end);
        }
        if ($s->format('Y-m') === $e->format('Y-m')) {
            return $s->format('d.') . '–' . $e->format('d.m.Y');
        }
        if ($s->format('Y') === $e->format('Y')) {
            return $s->format('d.m.') . '–' . $e->format('d.m.Y');
        }
        return $s->format('d.m.Y') . ' – ' . $e->format('d.m.Y');
    }
}
