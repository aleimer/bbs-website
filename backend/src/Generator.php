<?php
declare(strict_types=1);

namespace Bbs;

/**
 * Writes the complete public website as static HTML files into public/.
 *
 * The site is small (a few hundred pages), so every save simply regenerates
 * everything: that takes well under a second and can never leave stale pages.
 * Files written by the previous run but not by this one (deleted or renamed
 * content) are removed, using the manifest in data/generated.json.
 */
final class Generator
{
    /** URL prefixes the generator must never write to or delete. */
    private const RESERVED = ['admin', '_astro', 'uploads', 'favicon.svg', '.htaccess'];

    /** URL paths used by generated sections; page slugs on top level must not use them. */
    public const SECTION_PATHS = ['aktuelles', 'veranstaltungen'];

    /** @var array<int, array<string, mixed>> published pages by id */
    private array $pages = [];
    /** @var array<int, list<int>> child ids by parent id (0 = top level) */
    private array $children = [];
    /** @var array<int, string> URL path by page id, e.g. /bbs-institut/forschung/ */
    private array $paths = [];
    /** @var array<string, true> files written in this run, relative to public/ */
    private array $written = [];
    /** @var list<string> URLs for the sitemap */
    private array $sitemap = [];
    private string $siteUrl = '';

    /** @return array{files: int, removed: int, ms: int} */
    public static function rebuild(): array
    {
        $lock = @fopen(Paths::data() . '/rebuild.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX)) {
            throw new \RuntimeException('Could not acquire rebuild lock');
        }
        try {
            return (new self())->run();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** @return array{files: int, removed: int, ms: int} */
    private function run(): array
    {
        $start = hrtime(true);
        $this->siteUrl = rtrim(Settings::get('site_url', 'https://www.bbs-international.com'), '/');
        $this->loadPages();

        $news = Db::all('SELECT * FROM news WHERE published = 1 ORDER BY date DESC, id DESC');
        $events = Db::all('SELECT * FROM events WHERE published = 1 ORDER BY date_start, id');

        $this->writeHome($news, $events);
        foreach ($this->paths as $id => $path) {
            if (($this->pages[$id]['link_url'] ?? '') === '') {
                $this->writePage($id);
            }
        }
        $this->writeNews($news);
        $this->writeEvents($events);
        $this->writeFile('404.html', Template::render('404', $this->common('/404', 'Seite nicht gefunden', '')));
        $this->writeSitemap();

        $removed = $this->removeStale();
        return [
            'files'   => count($this->written),
            'removed' => $removed,
            'ms'      => (int) ((hrtime(true) - $start) / 1_000_000),
        ];
    }

    // ------------------------------------------------------------------ pages

    private function loadPages(): void
    {
        $all = Db::all('SELECT * FROM pages ORDER BY sort, id');
        $byParent = [];
        foreach ($all as $row) {
            $byParent[(int) ($row['parent_id'] ?? 0)][] = $row;
        }
        // Walk the tree from the top; unpublished pages hide their whole subtree.
        $walk = function (int $parentId, string $basePath) use (&$walk, $byParent): void {
            foreach ($byParent[$parentId] ?? [] as $row) {
                if ((int) $row['published'] !== 1) {
                    continue;
                }
                $id = (int) $row['id'];
                $this->pages[$id] = $row;
                $this->children[$parentId][] = $id;
                $this->paths[$id] = $basePath . $row['slug'] . '/';
                $walk($id, $this->paths[$id]);
            }
        };
        $walk(0, '/');
    }

    private function url(int $id): string
    {
        $link = (string) ($this->pages[$id]['link_url'] ?? '');
        return $link !== '' ? $link : $this->paths[$id];
    }

    private function label(int $id): string
    {
        $p = $this->pages[$id];
        return ($p['menu_title'] ?? '') !== '' ? (string) $p['menu_title'] : (string) $p['title'];
    }

    /** @return list<int> page id and its ancestors, top level first */
    private function ancestry(int $id): array
    {
        $chain = [];
        while ($id !== 0 && isset($this->pages[$id])) {
            array_unshift($chain, $id);
            $id = (int) ($this->pages[$id]['parent_id'] ?? 0);
        }
        return $chain;
    }

    private function writePage(int $id): void
    {
        $page = $this->pages[$id];
        $path = $this->paths[$id];
        $chain = $this->ancestry($id);

        $crumbs = Template::render('snippets/crumb', ['url' => '/', 'label' => 'Startseite']);
        foreach ($chain as $ancestorId) {
            $crumbs .= $ancestorId === $id
                ? Template::render('snippets/crumb-current', ['label' => $this->label($id)])
                : Template::render('snippets/crumb', ['url' => $this->url($ancestorId), 'label' => $this->label($ancestorId)]);
        }

        $data = $this->common($path, (string) $page['title'], (string) ($page['meta_description'] ?: Text::excerpt((string) $page['body'])), $id);
        $data += [
            'title'       => $page['title'],
            'body'        => $page['body'],
            'breadcrumbs' => Template::render('snippets/crumbs', ['items' => $crumbs]),
            'subnav'      => $this->sectionNav($chain[0], $id),
            'image'       => $this->image((string) $page['image'], 'page-image', (string) $page['title']),
        ];
        $this->writeFile(ltrim($path, '/') . 'index.html', Template::render('page', $data));
        $this->sitemap[] = $path;
    }

    // ------------------------------------------------------------------- menus

    /** Main menu (up to 3 levels) with the current page's branch marked active. */
    private function mainMenu(?int $currentId): string
    {
        $active = $currentId === null ? [] : array_flip($this->ancestry($currentId));
        $items = $this->menuItems(0, 1, 3, $active, $currentId, 'main');
        return $items === '' ? '' : Template::render('snippets/nav-list', ['class' => 'main-nav__list', 'items' => $items]);
    }

    private function footerMenu(): string
    {
        $items = '';
        foreach ($this->children[0] ?? [] as $id) {
            if ($this->pages[$id]['menu'] === 'footer') {
                $items .= Template::render('snippets/nav-item', ['class' => '', 'url' => $this->url($id), 'label' => $this->label($id)]);
            }
        }
        return $items === '' ? '' : Template::render('snippets/nav-list', ['class' => 'footer-nav__list', 'items' => $items]);
    }

    /** Side navigation: the subtree of the current top-level section. */
    private function sectionNav(int $topId, int $currentId): string
    {
        $active = array_flip($this->ancestry($currentId));
        $items = $this->menuItems($topId, 2, 3, $active, $currentId, 'main');
        if ($items === '') {
            return '';
        }
        $top = Template::render('snippets/nav-item', [
            'class' => 'subnav__top' . ($topId === $currentId ? ' is-active is-current' : ''),
            'url'   => $this->url($topId),
            'label' => $this->label($topId),
        ]);
        return Template::render('snippets/nav-list', ['class' => 'subnav__list', 'items' => $top . $items]);
    }

    /** @param array<int, int> $active ids on the path to the current page */
    private function menuItems(int $parentId, int $level, int $maxLevel, array $active, ?int $currentId, string $menu): string
    {
        $out = '';
        foreach ($this->children[$parentId] ?? [] as $id) {
            if ($this->pages[$id]['menu'] !== $menu) {
                continue;
            }
            $children = $level < $maxLevel ? $this->menuItems($id, $level + 1, $maxLevel, $active, $currentId, $menu) : '';
            $class = 'nav-item'
                . ($children !== '' ? ' has-children' : '')
                . (isset($active[$id]) ? ' is-active' : '')
                . ($id === $currentId ? ' is-current' : '');
            $out .= Template::render('snippets/nav-item', [
                'class'    => $class,
                'url'      => $this->url($id),
                'label'    => $this->label($id),
                'children' => $children === '' ? '' : Template::render('snippets/nav-list', ['class' => 'nav-sub', 'items' => $children]),
            ]);
        }
        return $out;
    }

    /** Values every full-page template needs. */
    private function common(string $path, string $title, string $description, ?int $pageId = null): array
    {
        $siteName = Settings::get('site_name', 'BBS');
        return [
            'page_title'       => $title === '' ? $siteName : "$title – $siteName",
            'meta_description' => $description,
            'canonical'        => $this->siteUrl . $path,
            'menu'             => $this->mainMenu($pageId),
            'footer_menu'      => $this->footerMenu(),
            'year'             => date('Y'),
        ];
    }

    // -------------------------------------------------------------------- home

    private function writeHome(array $news, array $events): void
    {
        $sections = [];
        foreach ($this->children[0] ?? [] as $id) {
            $p = $this->pages[$id];
            if ($p['menu'] === 'main' && ($p['link_url'] ?? '') === '') {
                $sections[] = [
                    'url'    => $this->paths[$id],
                    'title'  => $this->label($id),
                    'teaser' => Text::excerpt((string) $p['teaser'], 130),
                    'image'  => $this->image((string) $p['image'], 'card__image', ''),
                ];
            }
        }
        $upcoming = array_values(array_filter($events, fn(array $e): bool => $this->isUpcoming($e)));

        $data = $this->common('/', '', Settings::get('home_description'));
        $data += [
            'intro'           => Settings::get('home_intro'),
            'hero_image'      => $this->image(Settings::get('home_image'), 'hero__image', ''),
            'sections'        => Template::each('snippets/section-card', $sections),
            'latest_news'     => $this->newsCards(array_slice($news, 0, 3)) ?: $this->empty('Derzeit keine Meldungen.'),
            'upcoming_events' => $this->eventItems(array_slice($upcoming, 0, 4)) ?: $this->empty('Derzeit keine Termine.'),
        ];
        $this->writeFile('index.html', Template::render('home', $data));
        $this->sitemap[] = '/';
    }

    // -------------------------------------------------------------------- news

    private function writeNews(array $news): void
    {
        $data = $this->common('/aktuelles/', 'Aktuelles', 'Neuigkeiten und Meldungen');
        $data['items'] = $this->newsCards($news) ?: $this->empty('Derzeit keine Meldungen.');
        $this->writeFile('aktuelles/index.html', Template::render('news-list', $data));
        $this->sitemap[] = '/aktuelles/';

        foreach ($news as $n) {
            $path = '/aktuelles/' . $n['slug'] . '/';
            $data = $this->common($path, (string) $n['title'], (string) ($n['teaser'] ?: Text::excerpt((string) $n['body'])));
            $data += [
                'title'    => $n['title'],
                'date'     => Text::date((string) $n['date']),
                'date_iso' => $n['date'],
                'image'    => $n['image'] !== ''
                    ? Template::render('snippets/image', ['class' => 'news-image', 'src' => $n['image'], 'alt' => $n['title']])
                    : '',
                'body'     => $n['body'],
            ];
            $this->writeFile(ltrim($path, '/') . 'index.html', Template::render('news-detail', $data));
            $this->sitemap[] = $path;
        }
    }

    private function newsCards(array $news): string
    {
        return Template::each('snippets/news-card', array_map(static fn(array $n): array => [
            'url'      => '/aktuelles/' . $n['slug'] . '/',
            'title'    => $n['title'],
            'date'     => Text::date((string) $n['date']),
            'date_iso' => $n['date'],
            'teaser'   => $n['teaser'] !== '' ? $n['teaser'] : Text::excerpt((string) $n['body'], 180),
            'image'    => $n['image'] !== ''
                ? Template::render('snippets/image', ['class' => 'news-card__image', 'src' => $n['image'], 'alt' => ''])
                : '',
        ], $news));
    }

    // ------------------------------------------------------------------ events

    private function writeEvents(array $events): void
    {
        $upcoming = array_values(array_filter($events, fn(array $e): bool => $this->isUpcoming($e)));
        $past = array_reverse(array_values(array_filter($events, fn(array $e): bool => !$this->isUpcoming($e))));

        $data = $this->common('/veranstaltungen/', 'Veranstaltungen', 'Vorträge, Konferenzen und Termine');
        $data['upcoming'] = $this->eventItems($upcoming) ?: $this->empty('Derzeit keine kommenden Termine.');
        $data['past'] = $this->eventItems($past) ?: $this->empty('Keine vergangenen Termine.');
        $this->writeFile('veranstaltungen/index.html', Template::render('events', $data));
        $this->sitemap[] = '/veranstaltungen/';
    }

    /**
     * "Upcoming" is evaluated when the pages are generated. The generator also
     * runs daily via cron (bin/rebuild.php), so past events move automatically.
     */
    private function isUpcoming(array $e): bool
    {
        return ($e['date_end'] ?: $e['date_start']) >= date('Y-m-d');
    }

    private function eventItems(array $events): string
    {
        return Template::each('snippets/event-item', array_map(static fn(array $e): array => [
            'date'        => Text::dateRange((string) $e['date_start'], $e['date_end']),
            'date_iso'    => $e['date_start'],
            'title'       => $e['url'] !== ''
                ? Template::render('snippets/link', ['url' => $e['url'], 'label' => $e['title']])
                : Template::e((string) $e['title']),
            'location'    => $e['location'],
            'description' => $e['description'],
        ], $events));
    }

    private function image(string $src, string $class, string $alt): string
    {
        return $src === '' ? '' : Template::render('snippets/image', ['class' => $class, 'src' => $src, 'alt' => $alt]);
    }

    private function empty(string $text): string
    {
        return Template::render('snippets/empty', ['text' => $text]);
    }

    // ------------------------------------------------------------- sitemap etc.

    private function writeSitemap(): void
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($this->sitemap as $path) {
            $xml .= '  <url><loc>' . Template::e($this->siteUrl . $path) . "</loc></url>\n";
        }
        $xml .= "</urlset>\n";
        $this->writeFile('sitemap.xml', $xml);
        $this->writeFile('robots.txt', "User-agent: *\nDisallow: /admin/\n\nSitemap: {$this->siteUrl}/sitemap.xml\n");
    }

    // ------------------------------------------------------------------- files

    private function writeFile(string $relative, string $content): void
    {
        $this->guard($relative);
        $abs = Paths::public() . '/' . $relative;
        $dir = dirname($abs);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException("Cannot create directory $dir");
        }
        // Write to a temp file and rename, so visitors never see half-written pages.
        $tmp = $abs . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (file_put_contents($tmp, $content) === false || !rename($tmp, $abs)) {
            @unlink($tmp);
            throw new \RuntimeException("Cannot write $relative");
        }
        $this->written[$relative] = true;
    }

    private function removeStale(): int
    {
        $manifest = Paths::data() . '/generated.json';
        $previous = is_file($manifest) ? (json_decode((string) file_get_contents($manifest), true) ?: []) : [];
        $removed = 0;
        foreach ($previous as $relative) {
            if (!is_string($relative) || isset($this->written[$relative])) {
                continue;
            }
            $this->guard($relative);
            $abs = Paths::public() . '/' . $relative;
            if (is_file($abs) && unlink($abs)) {
                $removed++;
                // Remove now-empty directories up to public/.
                for ($dir = dirname($abs); $dir !== Paths::public() && @rmdir($dir); $dir = dirname($dir));
            }
        }
        file_put_contents($manifest, json_encode(array_keys($this->written), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        return $removed;
    }

    /** Refuse anything outside public/ or inside protected folders. */
    private function guard(string $relative): void
    {
        if ($relative === '' || str_contains($relative, '..') || str_contains($relative, '\\') || str_starts_with($relative, '/')) {
            throw new \RuntimeException("Unsafe path: $relative");
        }
        $first = explode('/', $relative)[0];
        if (in_array($first, self::RESERVED, true)) {
            throw new \RuntimeException("Protected path: $relative");
        }
    }
}
