<?php
declare(strict_types=1);

namespace Bbs;

final class Events
{
    public static function list(): array
    {
        return array_map(self::cast(...), Db::all(
            'SELECT id, title, date_start, date_end, location, published, updated_at FROM events ORDER BY date_start DESC, id DESC'));
    }

    public static function get(int $id): array
    {
        return self::cast(Db::one('SELECT * FROM events WHERE id = ?', [$id]) ?? throw HttpError::notFound());
    }

    public static function save(?int $id, array $data): array
    {
        if ($id !== null) {
            self::get($id);
        }
        $in = new Input($data);
        $row = [
            'title'       => $in->str('title', 200, true, 'Der Titel'),
            'date_start'  => $in->date('date_start'),
            'date_end'    => $in->date('date_end', false),
            'location'    => $in->str('location', 200),
            'url'         => $in->link('url'),
            'description' => $in->html('description'),
            'published'   => $in->bool('published') ? 1 : 0,
        ];
        if ($row['date_start'] !== null && $row['date_end'] !== null && $row['date_end'] < $row['date_start']) {
            $in->error('date_end', 'Das Ende liegt vor dem Beginn.');
        }
        $in->check();

        $values = [$row['title'], $row['date_start'], $row['date_end'], $row['location'], $row['url'], $row['description'], $row['published']];
        if ($id === null) {
            Db::run('INSERT INTO events (title, date_start, date_end, location, url, description, published) VALUES (?, ?, ?, ?, ?, ?, ?)', $values);
            $id = (int) Db::pdo()->lastInsertId();
        } else {
            Db::run('UPDATE events SET title = ?, date_start = ?, date_end = ?, location = ?, url = ?, description = ?, published = ?,
                     updated_at = CURRENT_TIMESTAMP WHERE id = ?', [...$values, $id]);
        }
        return self::get($id);
    }

    public static function delete(int $id): void
    {
        self::get($id);
        Db::run('DELETE FROM events WHERE id = ?', [$id]);
    }

    private static function cast(array $r): array
    {
        $r['id'] = (int) $r['id'];
        $r['published'] = (bool) $r['published'];
        $r['date_end'] ??= '';
        return $r;
    }
}
