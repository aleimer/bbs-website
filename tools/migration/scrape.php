<?php
declare(strict_types=1);

/**
 * One-off migration: scrapes the old Drupal 7 site (German only) and imports
 * menu, pages, news, images and files into the new SQLite database.
 *
 *   docker compose exec web php tools/migration/scrape.php
 *
 * - Responses are cached in data/scrape-cache/, so re-runs are fast and polite.
 * - REPLACES all pages and news in the database (settings are kept).
 * - Images/files go to public/uploads/alt/.
 * - Writes 301 redirects for old URLs into public/.htaccess.
 * - Writes a report with warnings to data/migration-report.md.
 */

require __DIR__ . '/../../backend/vendor/autoload.php';

use Bbs\Db;
use Bbs\Generator;
use Bbs\Paths;
use Bbs\Settings;
use Bbs\Text;

const OLD_HOST = 'https://www.bbs-international.com';
const UPLOAD_DIR = 'uploads/alt';

ini_set('memory_limit', '1G'); // some old pages embed images as multi-MB base64 strings
$scraper = new Scraper();
$scraper->run();

final class Scraper
{
    /** @var array<string, string> old path key -> new URL path */
    private array $pageMap = [];
    /** @var array<string, string> old file path -> new URL */
    private array $fileMap = [];
    /** @var list<string> */
    private array $warnings = [];
    /** @var array<string, string> old path (decoded, as Apache sees it) -> new path */
    private array $redirects = [];
    /** @var array<int, string> old node id -> new path */
    private array $nodeRedirects = [];
    private int $requests = 0;
    /** @var array<string, true> old page keys that have a planned place (menu, news, footer) */
    private array $reserved = [];
    /** @var array<string, array<string, true>> used slugs per parent path */
    private array $slugs = [];
    /** @var array<string, int> new path -> page id */
    private array $pathIds = [];

    /** Header slider images of the old homepage, assigned to the sections they linked to. */
    private const SECTION_IMAGES = [
        '/de/content/bbs-ingenieurb%C3%BCro'          => '/sites/default/files/pictures/LBS11.jpg',
        '/de/content/bbs-institut'                    => '/sites/default/files/pictures/BBS%20INSTITUT_oben.jpg',
        '/de/content/bbs-consult-dr-leimer'           => '/sites/default/files/pictures/BBS_Forschung_oben.jpg',
        '/de/content/historie-bbs-prof-dr-leimer'     => '/sites/default/files/pictures/Vorlesung2.jpg',
        '/de/content/software-lowenergycertificate'   => '/sites/default/files/pictures/Lowenergy_oben_2.png',
    ];
    private const HOME_IMAGE = '/sites/default/files/pictures/BBS%20INSTITUT_oben.jpg';

    private function assignImages(): void
    {
        foreach (self::SECTION_IMAGES as $old => $image) {
            $path = $this->pageMap[$this->key($old)] ?? null;
            if ($path === null || !isset($this->pathIds[$path])) {
                $this->warn("Section image: page $old not found.");
                continue;
            }
            Db::run('UPDATE pages SET image = ? WHERE id = ?', [$this->file($image, 'section images'), $this->pathIds[$path]]);
        }
        Bbs\Settings::set('home_image', $this->file(self::HOME_IMAGE, 'home image'));
    }

    /** @var array<int, string> old node id -> new path (one node can have several old URLs) */
    private array $nodePaths = [];
    /** @var list<array> hidden top-level pages discovered via news links */
    private array $extraTop = [];

    private function reserveMenu(array $items): void
    {
        foreach ($items as $item) {
            $this->reserved[$this->key($item['href'])] = true;
            $this->reserveMenu($item['children']);
        }
    }

    /**
     * Follows links in a page body to old pages that are not in the menu
     * (e.g. single reference projects) and plans them as hidden sub pages.
     */
    private function discover(?string $body, string $basePath, int $depth = 0): array
    {
        if ($body === null || $depth > 2) {
            return [];
        }
        preg_match_all('~href="([^"]+)"~', $body, $m);
        $out = [];
        foreach (array_unique($m[1]) as $href) {
            $path = $this->oldPath(html_entity_decode($href, ENT_QUOTES | ENT_HTML5));
            if (!preg_match('~^/(?:(?:de|en)/)?(?:content|node)/~', $path)) {
                continue;
            }
            $key = $this->key($path);
            if (isset($this->reserved[$key]) || isset($this->pageMap[$key])) {
                continue;
            }
            $page = $this->fetchPage($path);
            if ($page['body'] === null) {
                continue; // reported later when the link is rewritten
            }
            if ($page['node'] !== null && isset($this->nodePaths[$page['node']])) {
                $this->pageMap[$key] = $this->nodePaths[$page['node']]; // same node, other URL
                continue;
            }
            $label = $this->niceLabel($page['title']) ?: 'Seite';
            $slug = $this->uniqueSlug(Text::slug($label), $basePath);
            $newPath = $basePath . $slug . '/';
            $this->pageMap[$key] = $newPath;
            if ($page['node'] !== null) {
                $this->nodePaths[$page['node']] = $newPath;
            }
            $item =['label' => $label, 'slug' => $slug, 'path' => $newPath, 'old' => $path,
                     'page' => $page, 'menu' => 'none', 'children' => []];
            $item['children'] = $this->discover($page['body'], $newPath, $depth + 1);
            $out[] = $item;
        }
        return $out;
    }

    /** @return list<string> */
    private function newsLinks(string $homeHtml): array
    {
        $links = [];
        foreach ($this->dom($homeHtml)->querySelectorAll('.view-news .views-row a[href]') as $a) {
            $links[] = $this->oldPath((string) $a->getAttribute('href'));
        }
        return array_values(array_unique($links));
    }

    public function run(): void
    {
        $home = $this->fetch('/de');
        $menu = $this->parseMenu($home);

        // Pages in the menu and news items get their own place; everything else
        // that is linked from them is discovered and imported as hidden sub pages.
        $this->reserveMenu($menu);
        foreach ($this->newsLinks($home) as $href) {
            $this->reserved[$this->key($href)] = true;
        }
        $this->reserved[$this->key('/de/content/impressum')] = true;
        $this->reserved[$this->key('/de/content/datenschutz')] = true;

        // Pass 1: plan the new tree and fetch every page (so links can be mapped).
        $plan = $this->planTree($menu, '/');
        $plan[] = ['label' => 'Aktuelles', 'link' => '/aktuelles/', 'children' => [], 'menu' => 'main'];
        $plan[] = $this->footerPage('Impressum', ['/de/content/impressum', '/content/impressum']);
        $plan[] = $this->footerPage('Datenschutz', ['/de/content/datenschutz']);
        $news = $this->planNews($home);
        array_push($plan, ...$this->extraTop);
        $news = $this->assignNewsSlugs($news);

        // Pass 2: clean content and write to the database.
        $pdo = Db::pdo();
        $pdo->beginTransaction();
        $pdo->exec('DELETE FROM news');
        $pdo->exec('UPDATE pages SET parent_id = NULL');
        $pdo->exec('DELETE FROM pages');
        $pdo->exec('DELETE FROM projects');
        $pdo->exec('DELETE FROM locations');
        $this->insertTree($plan, null);
        $this->insertNews($news);
        $this->assignImages();
        $this->convertTypes();
        $pdo->commit();

        $this->writeRedirects();
        $this->writeReport(count($news));
        $result = Generator::rebuild();
        printf("Done: %d requests, %d files downloaded, %d warnings, %d pages generated.\n",
            $this->requests, count($this->fileMap), count($this->warnings), $result['files']);
        echo "Report: data/migration-report.md\n";
    }

    // ------------------------------------------------------------------ menu

    /** @return list<array{label: string, href: string, children: list<mixed>}> */
    private function parseMenu(string $html): array
    {
        $doc = $this->dom($html);
        $root = $doc->querySelector('#superfish-1');
        if ($root === null) {
            throw new RuntimeException('Menu #superfish-1 not found on old homepage');
        }
        return $this->menuLevel($root);
    }

    private function menuLevel(Dom\Element $ul): array
    {
        $items = [];
        foreach ($ul->children as $li) {
            if ($li->localName !== 'li') {
                continue;
            }
            $a = null;
            $sub = null;
            foreach ($li->children as $child) {
                if ($child->localName === 'a' && $a === null) {
                    $a = $child;
                } elseif ($child->localName === 'ul') {
                    $sub = $child;
                }
            }
            if ($a === null) {
                continue;
            }
            $items[] = [
                'label'    => trim($a->textContent),
                'href'     => $this->oldPath((string) $a->getAttribute('href')),
                'children' => $sub ? $this->menuLevel($sub) : [],
            ];
        }
        return $items;
    }

    /**
     * Turns the old menu into the new page tree.
     * Old pattern "Section > Über Uns (same URL as Section) > children" is merged:
     * the section page itself becomes the overview, its "Über Uns" children move up.
     */
    private function planTree(array $items, string $basePath): array
    {
        $out = [];
        foreach ($items as $item) {
            if (mb_strtoupper($item['label']) === 'DATENSCHUTZ') {
                continue; // moved to the footer menu
            }
            $children = [];
            foreach ($item['children'] as $child) {
                if ($child['href'] === $item['href']) {
                    array_push($children, ...$child['children']);
                } else {
                    $children[] = $child;
                }
            }

            $label = $this->niceLabel($item['label']);
            $slug = $this->uniqueSlug(Text::slug($label), $basePath);
            $path = $basePath . $slug . '/';
            $key = $this->key($item['href']);

            if ($key === '' || !str_starts_with($item['href'], '/')) {
                $out[] = ['label' => $label, 'link' => $item['href'], 'children' => [], 'menu' => 'main'];
                $this->warn("Menu item \"$label\" links to {$item['href']} – kept as link.");
                continue;
            }
            if (isset($this->pageMap[$key])) {
                // Same old page appears twice in the menu: second one is just a link.
                $out[] = ['label' => $label, 'link' => $this->pageMap[$key], 'children' => [], 'menu' => 'main'];
                continue;
            }
            $this->pageMap[$key] = $path;
            $page = $this->fetchPage($item['href']);
            if ($page['node'] !== null) {
                $this->nodePaths[$page['node']] ??= $path;
            }
            $out[] = [
                'label'    => $label,
                'slug'     => $slug,
                'path'     => $path,
                'old'      => $item['href'],
                'page'     => $page,
                'menu'     => 'main',
                'children' => [...$this->planTree($children, $path), ...$this->discover($page['body'], $path)],
            ];
        }
        return $out;
    }

    private function footerPage(string $label, array $candidates): array
    {
        foreach ($candidates as $href) {
            $page = $this->fetchPage($href);
            if ($page['body'] !== null) {
                $slug = $this->uniqueSlug(Text::slug($label), '/');
                $this->pageMap[$this->key($href)] = "/$slug/";
                return ['label' => $label, 'slug' => $slug, 'path' => "/$slug/", 'old' => $href,
                        'page' => $page, 'menu' => 'footer', 'children' => []];
            }
        }
        $this->warn("$label: no content found on old site – created empty page.");
        $slug = $this->uniqueSlug(Text::slug($label), '/');
        return ['label' => $label, 'slug' => $slug, 'path' => "/$slug/", 'old' => null,
                'page' => ['title' => $label, 'body' => null, 'node' => null], 'menu' => 'footer', 'children' => []];
    }

    /** "BBS INGENIEURBÜRO" -> "BBS Ingenieurbüro", "DATENSCHUTZ" -> "Datenschutz" */
    private function niceLabel(string $label): string
    {
        $words = preg_split('/(\s+)/u', trim($label), -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        foreach ($words as &$w) {
            $letters = preg_replace('/[^\p{L}]/u', '', $w);
            if ($letters !== '' && mb_strtoupper($letters) === $letters && mb_strlen($letters) > 3) {
                $w = mb_strtoupper(mb_substr($w, 0, 1)) . mb_strtolower(mb_substr($w, 1));
            }
        }
        return implode('', $words);
    }

    /** Slug that is unique among the children of $basePath. */
    private function uniqueSlug(string $slug, string $basePath): string
    {
        $slug = $slug === '' ? 'seite' : $slug;
        if ($basePath === '/' && in_array($slug, [...Generator::SECTION_PATHS, 'admin', 'uploads', '_astro'], true)) {
            $slug .= '-seite';
        }
        $candidate = $slug;
        for ($i = 2; isset($this->slugs[$basePath][$candidate]); $i++) {
            $candidate = "$slug-$i";
        }
        $this->slugs[$basePath][$candidate] = true;
        return $candidate;
    }

    // ------------------------------------------------------------------ pages

    /** @return array{title: string, body: ?string, node: ?int} body = raw HTML of the content area */
    private function fetchPage(string $href): array
    {
        $html = $this->fetch($href);
        if ($html === '') {
            $this->warn("Could not fetch $href");
            return ['title' => '', 'body' => null, 'node' => null];
        }
        $doc = $this->dom($html);
        $title = trim((string) $doc->querySelector('#page-title')?->textContent);
        if ($title === 'Page not found' || $title === 'Seite nicht gefunden') {
            return ['title' => '', 'body' => null, 'node' => null];
        }
        $node = null;
        $bodyClass = (string) $doc->body?->getAttribute('class');
        if (preg_match('/page-node-(\d+)/', $bodyClass, $m)) {
            $node = (int) $m[1];
        }
        if (str_contains($bodyClass, 'node-type-webform')) {
            // Contact pages: a Drupal form plus the address in the right sidebar.
            // The form itself is not migrated (no form handling on the new site yet).
            $html = (string) $doc->querySelector('#content article .field-name-body .field-item')?->innerHTML;
            foreach ($doc->querySelectorAll('#sidebar-second .block') as $block) {
                $heading = trim((string) $block->querySelector('h2')?->textContent);
                $content = (string) $block->querySelector('.content')?->innerHTML;
                $html .= ($heading !== '' ? "<h2>$heading</h2>" : '') . $content;
            }
            $this->warn("$href: had a contact form – only the address text was migrated.");
            return ['title' => $title, 'body' => $html, 'node' => $node];
        }
        // Normal node: body field. Views/other pages: the whole content region.
        $content = $doc->querySelector('#content article .field-name-body .field-item')
            ?? $doc->querySelector('#content .view-content')
            ?? $doc->querySelector('#content .region-content');
        if ($content === null) {
            $this->warn("$href: no content area found.");
        }
        return ['title' => $title, 'body' => $content?->innerHTML, 'node' => $node];
    }

    private function insertTree(array $items, ?int $parentId): void
    {
        $sort = 0;
        $stmt = Db::pdo()->prepare('INSERT INTO pages (parent_id, sort, slug, title, menu_title, menu, link_url, teaser, body)
                                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($items as $item) {
            $sort += 10;
            if (isset($item['link'])) {
                $stmt->execute([$parentId, $sort, Text::slug($item['label']) ?: 'link', $item['label'], null, $item['menu'], $item['link'], '', '']);
                continue;
            }
            $page = $item['page'];
            $body = $page['body'] === null ? '' : $this->clean($page['body'], $item['old'] ?? '');
            if ($body === '' && $item['old'] !== null) {
                $this->warn("{$item['path']}: page is empty (old: {$item['old']}).");
            }
            $title = $page['title'] !== '' ? $this->niceLabel($page['title']) : $item['label'];
            $menuTitle = $item['label'] !== $title ? $item['label'] : null;
            $stmt->execute([$parentId, $sort, $item['slug'], $title, $menuTitle, $item['menu'], null,
                            Text::excerpt($body, 160), $body]);
            $id = (int) Db::pdo()->lastInsertId();
            $this->pathIds[$item['path']] = $id;

            if ($item['old'] !== null) {
                $this->redirects[rawurldecode($item['old'])] = $item['path'];
            }
            if ($page['node'] !== null) {
                $this->nodeRedirects[$page['node']] = $item['path'];
            }
            $this->insertTree($item['children'], $id);
        }
    }

    // ----------------------------------------------------- references, contact

    /**
     * On the old site references and locations were plain pages. They become
     * their own content types:
     * - hidden pages below /referenzen/ -> projects (image from the old
     *   overview table; the overview itself is generated from now on),
     * - sub pages of /kontakt/ -> locations (address lines parsed from the text).
     */
    private function convertTypes(): void
    {
        $refId = $this->pathIds['/referenzen/'] ?? null;
        if ($refId !== null) {
            $images = $this->overviewImages((string) Db::one('SELECT body FROM pages WHERE id = ?', [$refId])['body']);
            $rows = Db::all("SELECT * FROM pages WHERE parent_id = ? AND menu = 'none' ORDER BY sort", [$refId]);
            $order = array_flip(array_keys($images));
            usort($rows, static fn(array $a, array $b): int =>
                ($order['/referenzen/' . $a['slug'] . '/'] ?? 999) <=> ($order['/referenzen/' . $b['slug'] . '/'] ?? 999));
            $insert = Db::pdo()->prepare('INSERT INTO projects (sort, slug, title, teaser, image, body) VALUES (?, ?, ?, ?, ?, ?)');
            foreach ($rows as $i => $p) {
                $image = $images['/referenzen/' . $p['slug'] . '/'] ?? '';
                $insert->execute([($i + 1) * 10, $p['slug'], $p['title'], $p['teaser'], $image, $p['body']]);
                Db::run('DELETE FROM pages WHERE id = ?', [$p['id']]);
            }
            if ($rows !== []) {
                // The hand-made card table is replaced by the generated list.
                Db::run("UPDATE pages SET body = '' WHERE id = ?", [$refId]);
            }
            Settings::set('projects_page', (string) $refId);
        }

        $contactId = $this->pathIds['/kontakt/'] ?? null;
        if ($contactId !== null) {
            $rows = Db::all('SELECT * FROM pages WHERE parent_id = ? ORDER BY sort', [$contactId]);
            $insert = Db::pdo()->prepare('INSERT INTO locations (sort, name, person, address, phone, fax, note) VALUES (?, ?, ?, ?, ?, ?, ?)');
            foreach ($rows as $i => $p) {
                $l = $this->parseLocation((string) $p['body']);
                $insert->execute([($i + 1) * 10, $p['title'], $l['person'], $l['address'], $l['phone'], $l['fax'], $l['note']]);
                Db::run('DELETE FROM pages WHERE id = ?', [$p['id']]);
                $this->remapRedirects('/kontakt/' . $p['slug'] . '/', '/kontakt/');
            }
            if ($rows !== []) {
                Db::run("UPDATE pages SET title = 'Kontakt', menu_title = NULL, body = '', teaser = '' WHERE id = ?", [$contactId]);
            }
            Settings::set('contact_page', (string) $contactId);
        }
    }

    /** @return array<string, string> reference path -> image URL, in the order of the old overview */
    private function overviewImages(string $html): array
    {
        $out = [];
        foreach ($this->dom($html)->querySelectorAll('td') as $td) {
            $link = $td->querySelector('a[href^="/referenzen/"]');
            if ($link === null) {
                continue;
            }
            $img = $td->querySelector('img');
            $out[(string) $link->getAttribute('href')] = $img !== null ? (string) $img->getAttribute('src') : '';
        }
        return $out;
    }

    /** @return array{person: string, address: string, phone: string, fax: string, note: string} */
    private function parseLocation(string $html): array
    {
        $text = (string) preg_replace('~<br\s*/?>|</p>|</h\d>~i', "\n", $html);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $l = ['person' => '', 'address' => [], 'phone' => '', 'fax' => '', 'note' => []];
        $afterPhone = false;
        foreach (preg_split('/\n/', $text) as $line) {
            $line = trim((string) preg_replace('/\s+/u', ' ', $line));
            if ($line === '' || $line === 'Unser Standort') {
                continue;
            }
            if (preg_match('/^(?:Leitung|GF)\b:?\s*(.+)$/u', $line, $m)) {
                $l['person'] = $m[1];
            } elseif (preg_match('/^(?:Telefax|Fax)\b:?\s*(.+)$/iu', $line, $m)) {
                $l['fax'] = $m[1];
            } elseif (preg_match('/^(?:Fon|Telefon|Tel\.?)\b:?\s*(.+)$/iu', $line, $m)) {
                $l['phone'] = $m[1];
                $afterPhone = true;
            } elseif ($afterPhone) {
                $l['note'][] = $line; // e.g. the Chinese address of the Shanghai office
            } else {
                $l['address'][] = $line;
            }
        }
        return ['person' => $l['person'], 'address' => implode("\n", $l['address']), 'phone' => $l['phone'],
                'fax' => $l['fax'], 'note' => implode("\n", $l['note'])];
    }

    private function remapRedirects(string $from, string $to): void
    {
        foreach ($this->redirects as $old => $new) {
            if (str_starts_with($new, $from)) {
                $this->redirects[$old] = $to;
            }
        }
        foreach ($this->nodeRedirects as $nid => $new) {
            if (str_starts_with($new, $from)) {
                $this->nodeRedirects[$nid] = $to;
            }
        }
    }

    // ------------------------------------------------------------------- news

    /** News list on the old homepage: link, image, "2025 December". */
    private function planNews(string $homeHtml): array
    {
        $doc = $this->dom($homeHtml);
        $news = [];
        foreach ($doc->querySelectorAll('.view-news .views-row') as $row) {
            $link = $row->querySelector('a[href]');
            $created = trim((string) $row->querySelector('.views-field-created')?->textContent);
            $img = $row->querySelector('.views-field-field-image img');
            if ($link === null) {
                continue;
            }
            $href = $this->oldPath((string) $link->getAttribute('href'));
            $key = $this->key($href);
            if (isset($this->pageMap[$key])) {
                continue; // already imported as a page
            }
            $page = $this->fetchPage($href);
            if ($page['body'] === null) {
                $this->warn("News $href: not found on old site.");
                continue;
            }
            $date = $this->parseMonth($created) ?? $this->parseMonth($page['title']);
            if ($date === null) {
                $this->warn("News $href: no date in \"$created\" – used 2000-01-01.");
                $date = '2000-01-01';
            }
            $news[] = [
                'old'   => $href,
                'date'  => $date,
                'page'  => $page,
                'image' => $img ? (string) $img->getAttribute('src') : '',
            ];
            $this->pageMap[$key] = ''; // filled in assignNewsSlugs
            array_push($this->extraTop, ...$this->discover($page['body'], '/'));
        }
        return $news;
    }

    /** Headline + slug for every news item; must run before any content is cleaned (link mapping). */
    private function assignNewsSlugs(array $news): array
    {
        foreach ($news as $i => $n) {
            $raw = (string) $n['page']['body'];
            // Old news: the headline is the text before <!--break-->, the node title is just "2021/05".
            $headline = Text::excerpt(explode('<!--break-->', $raw)[0], 110);
            if ($headline === '' || mb_strlen($headline) < 4) {
                $headline = 'Meldung ' . Text::date($n['date']);
                $this->warn("News {$n['old']}: no headline found – used \"$headline\".");
            }
            $slug = $this->uniqueSlug(rtrim(substr($n['date'], 0, 7) . '-' . mb_substr(Text::slug($headline), 0, 60), '-'), '/aktuelles/');
            $news[$i]['title'] = $headline;
            $news[$i]['slug'] = $slug;
            $this->pageMap[$this->key($n['old'])] = '/aktuelles/' . $slug . '/';
        }
        return $news;
    }

    private function insertNews(array $news): void
    {
        $stmt = Db::pdo()->prepare('INSERT INTO news (slug, title, date, teaser, image, body) VALUES (?, ?, ?, ?, ?, ?)');
        foreach ($news as $n) {
            $body = $this->clean((string) $n['page']['body'], $n['old']);
            $image = $n['image'] !== '' ? $this->file($n['image'], $n['old']) : '';
            $stmt->execute([$n['slug'], $n['title'], $n['date'], Text::excerpt($body, 180), $image, $body]);
            $path = '/aktuelles/' . $n['slug'] . '/';
            $this->redirects[rawurldecode($n['old'])] = $path;
            if ($n['page']['node'] !== null) {
                $this->nodeRedirects[$n['page']['node']] = $path;
            }
        }
    }

    private function parseMonth(string $text): ?string
    {
        $months = ['january' => 1, 'february' => 2, 'march' => 3, 'april' => 4, 'may' => 5, 'june' => 6, 'july' => 7,
                   'august' => 8, 'september' => 9, 'october' => 10, 'november' => 11, 'december' => 12,
                   'januar' => 1, 'februar' => 2, 'märz' => 3, 'mai' => 5, 'juni' => 6, 'juli' => 7, 'oktober' => 10, 'dezember' => 12];
        if (preg_match('/(\d{4})\s+(\p{L}+)/u', $text, $m) && isset($months[mb_strtolower($m[2])])) {
            return sprintf('%04d-%02d-01', $m[1], $months[mb_strtolower($m[2])]);
        }
        if (preg_match('~^(\d{4})/(\d{1,2})~', $text, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12) {
            return sprintf('%04d-%02d-01', $m[1], $m[2]);
        }
        return null;
    }

    // ------------------------------------------------------------ HTML cleanup

    /** Reduces old Drupal HTML to a small set of clean tags; rewrites links and downloads files. */
    private function clean(string $html, string $context): string
    {
        $doc = Dom\HTMLDocument::createFromString('<!DOCTYPE html><body>' . $html, LIBXML_NOERROR, 'UTF-8');
        $out = $this->cleanNode($doc->body, $context);
        // Drop empty paragraphs, trailing <br> and repeated whitespace.
        $out = (string) preg_replace('~<p>(?:\s|&nbsp;|\x{00A0}|<br>)*</p>~u', '', $out);
        $out = (string) preg_replace('~(?:<br>\s*)+</p>~u', '</p>', $out);
        $out = (string) preg_replace('~<p>(?:\s|\x{00A0}|<br>)+~u', '<p>', $out);
        return trim($out);
    }

    private function cleanNode(Dom\Node $node, string $context): string
    {
        static $block = ['p', 'div', 'ul', 'ol', 'table', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'figure'];
        $out = '';
        foreach ($node->childNodes as $c) {
            if ($c instanceof Dom\Text) {
                $out .= htmlspecialchars($c->textContent, ENT_NOQUOTES | ENT_HTML5, 'UTF-8');
                continue;
            }
            if (!$c instanceof Dom\Element) {
                continue; // comments etc.
            }
            $tag = $c->localName;
            switch ($tag) {
                case 'script': case 'style': case 'noscript': case 'form': case 'input': case 'button': case 'select':
                    break;
                case 'br':
                    $out .= '<br>';
                    break;
                case 'b': case 'strong':
                    $inner = $this->cleanNode($c, $context);
                    $out .= trim($inner) === '' ? $inner : "<strong>$inner</strong>";
                    break;
                case 'i': case 'em':
                    $inner = $this->cleanNode($c, $context);
                    $out .= trim($inner) === '' ? $inner : "<em>$inner</em>";
                    break;
                case 'p': case 'ul': case 'ol': case 'li': case 'blockquote': case 'sup': case 'sub':
                case 'table': case 'thead': case 'tbody': case 'tr': case 'h2': case 'h3': case 'h4':
                    $out .= "<$tag>" . $this->cleanNode($c, $context) . "</$tag>";
                    break;
                case 'td': case 'th':
                    $attrs = '';
                    foreach (['colspan', 'rowspan'] as $a) {
                        if (ctype_digit((string) $c->getAttribute($a))) {
                            $attrs .= " $a=\"" . $c->getAttribute($a) . '"';
                        }
                    }
                    $out .= "<$tag$attrs>" . $this->cleanNode($c, $context) . "</$tag>";
                    break;
                case 'h1':
                    $out .= '<h2>' . $this->cleanNode($c, $context) . '</h2>';
                    break;
                case 'h5': case 'h6':
                    $out .= '<h4>' . $this->cleanNode($c, $context) . '</h4>';
                    break;
                case 'a':
                    $inner = $this->cleanNode($c, $context);
                    $href = $this->link((string) $c->getAttribute('href'), $context);
                    $out .= $href === '' ? $inner : '<a href="' . htmlspecialchars($href, ENT_QUOTES | ENT_HTML5) . "\">$inner</a>";
                    break;
                case 'img':
                    $src = $this->file((string) $c->getAttribute('src'), $context);
                    if ($src !== '') {
                        $out .= '<img src="' . htmlspecialchars($src, ENT_QUOTES | ENT_HTML5) . '" alt="'
                            . htmlspecialchars((string) $c->getAttribute('alt'), ENT_QUOTES | ENT_HTML5) . '">';
                    }
                    break;
                case 'iframe':
                    // No third-party embeds (privacy): replace videos/maps with a link.
                    $src = (string) $c->getAttribute('src');
                    if ($src !== '') {
                        $src = str_starts_with($src, '//') ? "https:$src" : $src;
                        $src = (string) preg_replace('~youtube(?:-nocookie)?\.com/embed/([\w-]+).*~', 'youtube.com/watch?v=$1', $src);
                        $out .= '<p><a href="' . htmlspecialchars($src, ENT_QUOTES | ENT_HTML5) . '">Video / externer Inhalt ansehen</a></p>';
                    }
                    break;
                case 'div': case 'section': case 'article': case 'center':
                    $inner = $this->cleanNode($c, $context);
                    $hasBlock = false;
                    foreach ($c->children as $child) {
                        if (in_array($child->localName, $block, true)) {
                            $hasBlock = true;
                            break;
                        }
                    }
                    $out .= ($hasBlock || trim($inner) === '') ? $inner : "<p>$inner</p>";
                    break;
                default:
                    // span, font, u, ... : keep content, drop the tag
                    $out .= $this->cleanNode($c, $context);
            }
        }
        return $out;
    }

    /** Rewrites a link: old pages -> new paths, old files -> downloaded copies, others unchanged. */
    private function link(string $href, string $context): string
    {
        $href = trim($href);
        if ($href === '' || str_starts_with($href, '#') || str_starts_with($href, 'javascript:')) {
            return '';
        }
        if (preg_match('~^(mailto|tel):~i', $href)) {
            return $href;
        }
        $path = $this->oldPath($href);
        if (!str_starts_with($path, '/')) {
            return $href; // external site
        }
        if (str_contains($path, '/sites/default/files/')) {
            return $this->file($path, $context);
        }
        if (str_starts_with($path, '/contact')) {
            return $this->pageMap[$this->key('/de/content/bbs-prof-dr-leimer-0')] ?? '/kontakt/';
        }
        $key = $this->key($path);
        if (isset($this->pageMap[$key]) && $this->pageMap[$key] !== '') {
            return $this->pageMap[$key];
        }
        if ($key === 'de' || $key === '') {
            return '/';
        }
        $this->warn("$context: link to unknown old page $path – left pointing to the old site.");
        return OLD_HOST . $path;
    }

    /** Downloads a file from /sites/default/files/ once and returns its new URL. */
    private function file(string $src, string $context): string
    {
        // Images pasted into the old editor are embedded as base64 – store them as real files.
        $src = trim($src);
        if (str_starts_with(strtolower($src), 'data:')) {
            $comma = (int) strpos($src, ',');
            if (!preg_match('~^data:image/(png|jpe?g|gif|webp);base64$~i', substr($src, 0, $comma), $m)) {
                $this->warn("$context: unsupported embedded data skipped.");
                return '';
            }
            $data = base64_decode(substr($src, $comma + 1)); // non-strict: ignores line breaks
            if ($data === false || $data === '') {
                $this->warn("$context: broken embedded image skipped.");
                return '';
            }
            $ext = strtolower($m[1]) === 'jpeg' ? 'jpg' : strtolower($m[1]);
            $relative = UPLOAD_DIR . '/eingebettet/' . substr(sha1($data), 0, 16) . ".$ext";
            $target = Paths::public() . '/' . $relative;
            if (!is_file($target)) {
                @mkdir(dirname($target), 0775, true);
                file_put_contents($target, $data);
            }
            return '/' . $relative;
        }
        $path =rawurldecode((string) parse_url($this->oldPath($src), PHP_URL_PATH));
        if (!preg_match('~/sites/default/files/(?:styles/[^/]+/public/)?(.+)$~', $path, $m)) {
            if (str_starts_with($this->oldPath($src), '/')) {
                $this->warn("$context: file outside files folder skipped: $src");
                return '';
            }
            return $src; // external image, keep
        }
        $original = $m[1];
        if (isset($this->fileMap[$original])) {
            return $this->fileMap[$original];
        }
        $segments = explode('/', $original);
        $clean = array_map(static function (string $seg): string {
            $ext = strtolower(pathinfo($seg, PATHINFO_EXTENSION));
            $name = Text::slug(pathinfo($seg, PATHINFO_FILENAME)) ?: 'datei';
            return $ext !== '' && preg_match('/^[a-z0-9]{1,5}$/', $ext) ? "$name.$ext" : $name;
        }, $segments);
        $relative = UPLOAD_DIR . '/' . implode('/', $clean);
        $target = Paths::public() . '/' . $relative;
        if (!is_file($target)) {
            $url = OLD_HOST . '/sites/default/files/' . implode('/', array_map('rawurlencode', $segments));
            $data = $this->download($url);
            if ($data === null) {
                $this->warn("$context: download failed: $url");
                return '';
            }
            @mkdir(dirname($target), 0775, true);
            file_put_contents($target, $data);
        }
        return $this->fileMap[$original] = '/' . $relative;
    }

    // -------------------------------------------------------------- redirects

    private function writeRedirects(): void
    {
        $lines = ["# BEGIN migration redirects (generated by tools/migration/scrape.php)"];
        $lines[] = 'RewriteRule ^(de|en|zh-hans)/?$ / [R=301,L]';
        ksort($this->redirects);
        foreach ($this->redirects as $old => $new) {
            if (strcasecmp(trim($old, '/'), trim($new, '/')) === 0) {
                // Only the case differs (/Referenzen -> /referenzen/): match case-sensitively,
                // otherwise the rule would also catch the new address and redirect to itself.
                if (trim($old, '/') !== trim($new, '/')) {
                    $lines[] = 'RewriteRule ^' . preg_quote(trim($old, '/'), '~') . "/?\$ $new [R=301,L]";
                }
                continue;
            }
            $pattern = preg_quote(ltrim($old, '/'), '~');
            $pattern = str_replace(' ', '\ ', $pattern);
            $lines[] = "RewriteRule ^$pattern/?$ $new [R=301,L,NC]";
            // Old menu also used paths without the language prefix.
            if (str_starts_with($old, '/de/')) {
                $short = substr($old, 4);
                if (strcasecmp(trim($short, '/'), trim($new, '/')) !== 0) {
                    $lines[] = 'RewriteRule ^' . str_replace(' ', '\ ', preg_quote(substr($old, 4), '~')) . "/?$ $new [R=301,L,NC]";
                } elseif (trim($short, '/') !== trim($new, '/')) {
                    // Only the case differs: case-sensitive, so the new address is not caught.
                    $lines[] = 'RewriteRule ^' . preg_quote(trim($short, '/'), '~') . "/?\$ $new [R=301,L]";
                }
            }
        }
        ksort($this->nodeRedirects);
        foreach ($this->nodeRedirects as $nid => $new) {
            $lines[] = "RewriteRule ^(de/)?node/$nid/?$ $new [R=301,L]";
        }
        // Old file URLs (PDFs, images linked from other websites) -> renamed copies.
        ksort($this->fileMap);
        foreach ($this->fileMap as $original => $new) {
            $pattern = str_replace(' ', '\ ', preg_quote($original, '~'));
            $lines[] = "RewriteRule ^sites/default/files/(?:styles/[^/]+/public/)?$pattern$ $new [R=301,L,NC]";
        }
        $lines[] = '# Everything else from the old English/Chinese site goes to the homepage';
        $lines[] = 'RewriteRule ^(en|zh-hans)/ / [R=301,L]';
        $lines[] = '# END migration redirects';
        $block = implode("\n", $lines);

        $file = Paths::public() . '/.htaccess';
        $htaccess = (string) file_get_contents($file);
        $htaccess = (string) preg_replace('~\n?# BEGIN migration redirects.*?# END migration redirects~s', '', $htaccess);
        $marker = '  # Redirects from the old Drupal URLs will be added here during migration.';
        if (!str_contains($htaccess, $marker)) {
            throw new RuntimeException('.htaccess marker for redirects not found');
        }
        $indented = preg_replace('/^/m', '  ', $block);
        $htaccess = str_replace($marker, $marker . "\n" . $indented, $htaccess);
        file_put_contents($file, $htaccess);
    }

    private function writeReport(int $newsCount): void
    {
        $pages = (int) Db::one('SELECT COUNT(*) AS n FROM pages WHERE link_url IS NULL')['n'];
        $md = "# Migration report\n\nGenerated: " . date('Y-m-d H:i') . "\n\n"
            . "- Pages: $pages\n- News: $newsCount\n- Files downloaded: " . count($this->fileMap) . "\n"
            . "- Redirects: " . (count($this->redirects) + count($this->nodeRedirects)) . "\n\n"
            . "## Warnings (" . count($this->warnings) . ")\n\n";
        foreach (array_unique($this->warnings) as $w) {
            $md .= "- $w\n";
        }
        file_put_contents(Paths::data() . '/migration-report.md', $md);
    }

    // ---------------------------------------------------------------- helpers

    /** Absolute old-site URL or relative href -> "/de/content/..." path (other hosts unchanged). */
    private function oldPath(string $href): string
    {
        $href = trim($href);
        if (preg_match('~^(?:https?:)?//(?:www\.)?bbs-international\.com(/.*)?$~i', $href, $m)) {
            return $m[1] ?? '/';
        }
        return $href;
    }

    /** Lookup key for an old page path: decoded, lowercase, no slashes, "/de/" prefix optional. */
    private function key(string $path): string
    {
        $path = mb_strtolower(trim(rawurldecode((string) parse_url($path, PHP_URL_PATH)), '/'));
        return (string) preg_replace('~^de/~', '', $path);
    }

    private function warn(string $message): void
    {
        $this->warnings[] = $message;
    }

    private function dom(string $html): Dom\HTMLDocument
    {
        return Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
    }

    /** Cached GET of an old-site path. Returns '' on failure. */
    private function fetch(string $path): string
    {
        $url = str_starts_with($path, 'http') ? $path : OLD_HOST . $path;
        $cache = Paths::data() . '/scrape-cache/' . md5($url) . '.html';
        if (is_file($cache)) {
            return (string) file_get_contents($cache);
        }
        // Retry: the old server occasionally drops requests.
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $data = $this->download($url);
            if ($data !== null) {
                @mkdir(dirname($cache), 0775, true);
                file_put_contents($cache, $data); // only successful responses are cached
                return $data;
            }
            sleep($attempt);
        }
        return '';
    }

    private function download(string $url): ?string
    {
        $this->requests++;
        usleep(250_000); // be polite to the old server
        $ctx = stream_context_create(['http' => [
            'header'        => "User-Agent: Mozilla/5.0 (compatible; site-migration)\r\n",
            'timeout'       => 30,
            'ignore_errors' => true,
        ]]);
        $data = @file_get_contents($url, false, $ctx);
        $status = 0;
        foreach (http_get_last_response_headers() ?? [] as $h) {
            if (preg_match('~^HTTP/\S+\s+(\d+)~', $h, $m)) {
                $status = (int) $m[1]; // last one wins (after redirects)
            }
        }
        return ($data === false || $status >= 400) ? null : $data;
    }
}
