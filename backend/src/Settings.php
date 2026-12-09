<?php
declare(strict_types=1);

namespace Bbs;

final class Settings
{
    public static function get(string $key, string $default = ''): string
    {
        $row = Db::one('SELECT value FROM settings WHERE key = ?', [$key]);
        return $row === null ? $default : (string) $row['value'];
    }

    public static function set(string $key, string $value): void
    {
        Db::run('INSERT INTO settings (key, value) VALUES (?, ?)
                 ON CONFLICT(key) DO UPDATE SET value = excluded.value', [$key, $value]);
    }
}
