<?php
declare(strict_types=1);

namespace Bbs;

final class News
{
    public static function list(): array
    {
        return array_map(self::cast(...), Db::all(
            'SELECT id, slug, title, date, image, published, updated_at FROM news ORDER BY date DESC, id DESC'));
    }

    public static function get(int $id): array
    {
        return self::cast(Db::one('SELECT * FROM news WHERE id = ?', [$id]) ?? throw HttpError::notFound());
    }

    public static function save(?int $id, array $data): array
    {
        if ($id !== null) {
            self::get($id);
        }
        $in = new Input($data);
        $row = [
            'title'     => $in->str('title', 200, true, 'Der Titel'),
            'date'      => $in->date('date'),
            'teaser'    => $in->str('teaser', 1000),
            'image'     => $in->upload('image'),
            'body'      => $in->html('body'),
            'published' => $in->bool('published') ? 1 : 0,
        ];
        $row['slug'] = $in->slug('slug', $row['title']);
        if (Db::one('SELECT id FROM news WHERE slug = ? AND id IS NOT ?', [$row['slug'], $id]) !== null) {
            $in->error('slug', 'Eine Meldung mit dieser Adresse gibt es schon.');
        }
        $in->check();

        if ($id === null) {
            Db::run('INSERT INTO news (slug, title, date, teaser, image, body, published) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$row['slug'], $row['title'], $row['date'], $row['teaser'], $row['image'], $row['body'], $row['published']]);
            $id = (int) Db::pdo()->lastInsertId();
        } else {
            Db::run('UPDATE news SET slug = ?, title = ?, date = ?, teaser = ?, image = ?, body = ?, published = ?,
                     updated_at = CURRENT_TIMESTAMP WHERE id = ?',
                [$row['slug'], $row['title'], $row['date'], $row['teaser'], $row['image'], $row['body'], $row['published'], $id]);
        }
        return self::get($id);
    }

    public static function delete(int $id): void
    {
        self::get($id);
        Db::run('DELETE FROM news WHERE id = ?', [$id]);
    }

    private static function cast(array $r): array
    {
        $r['id'] = (int) $r['id'];
        $r['published'] = (bool) $r['published'];
        $r['path'] = '/aktuelles/' . $r['slug'] . '/';
        return $r;
    }
}
