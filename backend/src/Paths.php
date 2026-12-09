<?php
declare(strict_types=1);

namespace Bbs;

/** Central place for all filesystem locations. */
final class Paths
{
    public static function root(): string      { return dirname(__DIR__, 2); }
    public static function public(): string    { return self::root() . '/public'; }
    public static function data(): string      { return self::root() . '/data'; }
    public static function templates(): string { return dirname(__DIR__) . '/templates'; }
    public static function migrations(): string { return dirname(__DIR__) . '/migrations'; }
}
