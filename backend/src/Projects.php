<?php
declare(strict_types=1);

namespace Bbs;

/**
 * References ("Referenzen"). They are listed as cards on the overview page
 * chosen in the settings (projects_page) and each gets its own page at
 * <overview path>/<slug>/.
 */
final class Projects
{
    /** Id of the overview page, or null if none is set (or it was deleted). */
    public static function pageId(): ?int
    {
        $id = (int) Settings::get('projects_page');
        return $id > 0 && Db::one('SELECT id FROM pages WHERE id = ?', [$id]) !== null ? $id : null;
    }

    /** URL path of the overview page, e.g. /referenzen/ (null if not set). */
    public static function basePath(): ?string
    {
        $id = self::pageId();
        return $id === null ? null : Pages::pathOf($id);
    }

    /** @return array{base: string|null, items: list<array<string, mixed>>} */
    public static function list(): array
    {
        $base = self::basePath();
        $items = array_map(fn(array $r): array => self::cast($r, $base), Db::all(
            'SELECT id, slug, title, image, published, updated_at FROM projects ORDER BY sort, id'));
        return ['base' => $base, 'items' => $items];
    }

    public static function get(int $id): array
    {
        $row = Db::one('SELECT * FROM projects WHERE id = ?', [$id]) ?? throw HttpError::notFound();
        return self::cast($row, self::basePath());
    }

    public static function save(?int $id, array $data): array
    {
        if ($id !== null) {
            self::get($id);
        }
        $in = new Input($data);
        $row = [
            'title'            => $in->str('title', 200, true, 'Der Titel'),
            'teaser'           => $in->str('teaser', 1000),
            'image'            => $in->upload('image'),
            'body'             => $in->html('body'),
            'meta_description' => $in->str('meta_description', 300),
            'published'        => $in->bool('published') ? 1 : 0,
        ];
        $row['slug'] = $in->slug('slug', $row['title']);
        if (Db::one('SELECT id FROM projects WHERE slug = ? AND id IS NOT ?', [$row['slug'], $id]) !== null) {
            $in->error('slug', 'Eine Referenz mit dieser Adresse gibt es schon.');
        }
        $pageId = self::pageId();
        if ($pageId !== null && Db::one('SELECT id FROM pages WHERE parent_id = ? AND slug = ?', [$pageId, $row['slug']]) !== null) {
            $in->error('slug', 'Unter der Referenzen-Seite gibt es schon eine Unterseite mit dieser Adresse.');
        }
        $in->check();

        $values = [$row['slug'], $row['title'], $row['teaser'], $row['image'], $row['body'], $row['meta_description'], $row['published']];
        if ($id === null) {
            $sort = (int) Db::one('SELECT COALESCE(MAX(sort), 0) + 10 n FROM projects')['n'];
            Db::run('INSERT INTO projects (slug, title, teaser, image, body, meta_description, published, sort)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [...$values, $sort]);
            $id = (int) Db::pdo()->lastInsertId();
        } else {
            Db::run('UPDATE projects SET slug = ?, title = ?, teaser = ?, image = ?, body = ?, meta_description = ?, published = ?,
                     updated_at = CURRENT_TIMESTAMP WHERE id = ?', [...$values, $id]);
        }
        return self::get($id);
    }

    public static function delete(int $id): void
    {
        self::get($id);
        Db::run('DELETE FROM projects WHERE id = ?', [$id]);
    }

    /** True if a page directly below the overview page may not use this slug. */
    public static function slugTaken(string $slug): bool
    {
        return Db::one('SELECT id FROM projects WHERE slug = ?', [$slug]) !== null;
    }

    private static function cast(array $r, ?string $base): array
    {
        $r['id'] = (int) $r['id'];
        $r['published'] = (bool) $r['published'];
        $r['path'] = $base === null ? '' : $base . $r['slug'] . '/';
        $r['base'] = $base;
        return $r;
    }
}
