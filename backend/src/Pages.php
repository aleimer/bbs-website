<?php
declare(strict_types=1);

namespace Bbs;

/** Pages = the page tree = the menu. */
final class Pages
{
    private const LIST_COLUMNS = 'id, parent_id, sort, slug, title, menu_title, menu, link_url, published, updated_at';

    /** Top-level slugs pages may not use (generated sections and technical folders). */
    private const RESERVED_TOP = [...Generator::SECTION_PATHS, 'admin', 'api', 'uploads', '_astro'];

    /** Flat list with each page's URL path (also for unpublished pages). */
    public static function list(): array
    {
        $rows = Db::all('SELECT ' . self::LIST_COLUMNS . ' FROM pages ORDER BY sort, id');
        $byId = array_column($rows, null, 'id');
        $listing = self::listingPages();
        foreach ($rows as &$r) {
            $r['path'] = self::path((int) $r['id'], $byId);
            $r['listing'] = $listing[(int) $r['id']] ?? '';
            $r = self::cast($r);
        }
        return $rows;
    }

    public static function get(int $id): array
    {
        $row = Db::one('SELECT * FROM pages WHERE id = ?', [$id]) ?? throw HttpError::notFound();
        $row['path'] = self::pathOf($id);
        $row['listing'] = self::listingPages()[$id] ?? '';
        return self::cast($row);
    }

    /**
     * Pages that automatically show a list below their text.
     *
     * @return array<int, 'projects'|'contact'>
     */
    private static function listingPages(): array
    {
        return array_filter([
            (int) Projects::pageId() => 'projects',
            (int) Locations::pageId() => 'contact',
        ], static fn($v, $k) => $k > 0, ARRAY_FILTER_USE_BOTH);
    }

    /** URL path of a page, e.g. /bbs-institut/forschung/ */
    public static function pathOf(int $id): string
    {
        $byId = array_column(Db::all('SELECT id, parent_id, slug FROM pages'), null, 'id');
        return self::path($id, $byId);
    }

    public static function save(?int $id, array $data): array
    {
        if ($id !== null) {
            self::get($id); // 404 if missing
        }
        $in = new Input($data);
        $parentId = isset($data['parent_id']) && $data['parent_id'] !== null && $data['parent_id'] !== '' ? (int) $data['parent_id'] : null;
        $row = [
            'title'            => $in->str('title', 200, true, 'Der Titel'),
            'menu_title'       => $in->str('menu_title', 80),
            'menu'             => $in->str('menu', 10),
            'link_url'         => $in->link('link_url'),
            'teaser'           => $in->str('teaser', 1000),
            'body'             => $in->html('body'),
            'image'            => $in->upload('image'),
            'meta_description' => $in->str('meta_description', 300),
            'published'        => $in->bool('published') ? 1 : 0,
        ];
        $row['slug'] = $in->slug('slug', $row['title']);
        if (!in_array($row['menu'], ['main', 'footer', 'none'], true)) {
            $row['menu'] = 'main';
        }

        if ($id === null) {
            if ($parentId !== null && Db::one('SELECT id FROM pages WHERE id = ?', [$parentId]) === null) {
                $in->error('parent_id', 'Die übergeordnete Seite existiert nicht.');
            }
        } else {
            $parentId = ($p = Db::one('SELECT parent_id FROM pages WHERE id = ?', [$id])['parent_id']) === null ? null : (int) $p;
        }
        if ($parentId === null && $row['link_url'] === '' && in_array($row['slug'], self::RESERVED_TOP, true)) {
            $in->error('slug', 'Diese Adresse ist für die Website reserviert.');
        }
        if ($parentId !== null && $parentId === Projects::pageId() && Projects::slugTaken($row['slug'])) {
            $in->error('slug', 'Eine Referenz verwendet diese Adresse schon.');
        }
        $dupe = Db::one('SELECT id FROM pages WHERE slug = ? AND parent_id IS ? AND id IS NOT ?', [$row['slug'], $parentId, $id]);
        if ($dupe !== null) {
            $in->error('slug', 'Eine Seite mit dieser Adresse gibt es an dieser Stelle schon.');
        }
        $in->check();

        if ($id === null) {
            $sort = (int) Db::one('SELECT COALESCE(MAX(sort), -1) + 1 n FROM pages WHERE parent_id IS ?', [$parentId])['n'];
            Db::run('INSERT INTO pages (parent_id, sort, slug, title, menu_title, menu, link_url, teaser, body, image, meta_description, published)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$parentId, $sort, $row['slug'], $row['title'], $row['menu_title'], $row['menu'], $row['link_url'],
                 $row['teaser'], $row['body'], $row['image'], $row['meta_description'], $row['published']]);
            $id = (int) Db::pdo()->lastInsertId();
        } else {
            Db::run('UPDATE pages SET slug = ?, title = ?, menu_title = ?, menu = ?, link_url = ?, teaser = ?, body = ?, image = ?,
                     meta_description = ?, published = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?',
                [$row['slug'], $row['title'], $row['menu_title'], $row['menu'], $row['link_url'], $row['teaser'], $row['body'],
                 $row['image'], $row['meta_description'], $row['published'], $id]);
        }
        return self::get($id);
    }

    public static function delete(int $id): void
    {
        self::get($id);
        if (Db::one('SELECT id FROM pages WHERE parent_id = ? LIMIT 1', [$id]) !== null) {
            throw new HttpError(409, 'Die Seite hat Unterseiten. Bitte diese zuerst löschen oder verschieben.');
        }
        if ($id === Projects::pageId() || $id === Locations::pageId()) {
            throw new HttpError(409, 'Auf dieser Seite werden Referenzen bzw. Standorte angezeigt. Bitte zuerst in den Einstellungen eine andere Seite wählen.');
        }
        Db::run('DELETE FROM pages WHERE id = ?', [$id]);
    }

    /**
     * Saves a new tree order: list of {id, parent_id, sort} for ALL pages.
     *
     * @param list<array{id: int, parent_id: int|null, sort: int}> $items
     */
    public static function reorder(array $items): void
    {
        $existing = array_map('intval', array_column(Db::all('SELECT id FROM pages'), 'id'));
        $parent = [];
        foreach ($items as $it) {
            if (!is_array($it) || !isset($it['id'])) {
                throw new HttpError(400, 'Ungültige Daten.');
            }
            $parent[(int) $it['id']] = isset($it['parent_id']) && $it['parent_id'] !== null ? (int) $it['parent_id'] : null;
        }
        $ids = array_keys($parent);
        sort($ids);
        sort($existing);
        if ($ids !== $existing) {
            throw new HttpError(409, 'Die Seitenliste hat sich zwischenzeitlich geändert. Bitte neu laden.');
        }
        // Parents must exist and there must be no cycles.
        foreach ($parent as $id => $p) {
            $seen = [$id => true];
            while ($p !== null) {
                if (!array_key_exists($p, $parent) || isset($seen[$p])) {
                    throw new HttpError(400, 'Ungültige Seitenstruktur.');
                }
                $seen[$p] = true;
                $p = $parent[$p];
            }
        }
        // Slugs must stay unique among siblings.
        $rows = array_column(Db::all('SELECT id, slug, link_url FROM pages'), null, 'id');
        $slugs = array_column($rows, 'slug', 'id');
        $taken = [];
        $projectsPage = Projects::pageId();
        foreach ($parent as $id => $p) {
            if ($p !== null && $p === $projectsPage && Projects::slugTaken($slugs[$id])) {
                throw new HttpError(409, "Eine Referenz verwendet schon die Adresse „{$slugs[$id]}“.");
            }
            $key = ($p ?? 0) . '/' . $slugs[$id];
            if (isset($taken[$key])) {
                throw new HttpError(409, "Unter dieser Seite gibt es schon eine Seite mit der Adresse „{$slugs[$id]}“.");
            }
            if ($p === null && (string) $rows[$id]['link_url'] === '' && in_array($slugs[$id], self::RESERVED_TOP, true)) {
                throw new HttpError(409, "Die Adresse „{$slugs[$id]}“ ist auf oberster Ebene reserviert.");
            }
            $taken[$key] = true;
        }

        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            foreach ($items as $it) {
                Db::run('UPDATE pages SET parent_id = ?, sort = ? WHERE id = ?', [$parent[(int) $it['id']], (int) ($it['sort'] ?? 0), (int) $it['id']]);
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /** @param array<int|string, array<string, mixed>> $byId */
    private static function path(int $id, array $byId): string
    {
        $parts = [];
        for ($guard = 0; $id !== 0 && isset($byId[$id]) && $guard < 50; $guard++) {
            array_unshift($parts, $byId[$id]['slug']);
            $id = (int) ($byId[$id]['parent_id'] ?? 0);
        }
        return '/' . implode('/', $parts) . '/';
    }

    private static function cast(array $r): array
    {
        $r['id'] = (int) $r['id'];
        $r['parent_id'] = $r['parent_id'] === null ? null : (int) $r['parent_id'];
        $r['sort'] = (int) $r['sort'];
        $r['published'] = (bool) $r['published'];
        $r['menu_title'] ??= '';
        $r['link_url'] ??= '';
        return $r;
    }
}
