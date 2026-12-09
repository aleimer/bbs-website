<?php
declare(strict_types=1);

namespace Bbs;

use PDO;

/** SQLite connection. Applies migrations/NNN_*.sql automatically (tracked in PRAGMA user_version). */
final class Db
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }
        $pdo = new PDO('sqlite:' . Paths::data() . '/site.sqlite', null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        // No WAL: shared hosting may use network filesystems where WAL is unsafe.
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 5000');
        self::migrate($pdo);
        return self::$pdo = $pdo;
    }

    private static function migrate(PDO $pdo): void
    {
        $current = (int) $pdo->query('PRAGMA user_version')->fetchColumn();
        $files = glob(Paths::migrations() . '/*.sql') ?: [];
        sort($files);
        foreach ($files as $file) {
            $version = (int) basename($file);
            if ($version <= $current) {
                continue;
            }
            $pdo->beginTransaction();
            $pdo->exec((string) file_get_contents($file));
            $pdo->exec('PRAGMA user_version = ' . $version);
            $pdo->commit();
        }
    }

    /** @return list<array<string, mixed>> */
    public static function all(string $sql, array $params = []): array
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public static function one(string $sql, array $params = []): ?array
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function run(string $sql, array $params = []): int
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    /**
     * Saves a manual order: $ids must contain every id of the table exactly once.
     *
     * @param 'projects'|'locations' $table
     */
    public static function reorder(string $table, array $ids): void
    {
        if (!in_array($table, ['projects', 'locations'], true)) {
            throw new \InvalidArgumentException("Table $table cannot be reordered");
        }
        $ids = array_map('intval', $ids);
        $existing = array_map('intval', array_column(self::all("SELECT id FROM $table"), 'id'));
        $a = $ids;
        sort($a);
        sort($existing);
        if ($a !== $existing) {
            throw new HttpError(409, 'Die Liste hat sich zwischenzeitlich geändert. Bitte neu laden.');
        }
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            foreach ($ids as $i => $id) {
                self::run("UPDATE $table SET sort = ? WHERE id = ?", [($i + 1) * 10, $id]);
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}
