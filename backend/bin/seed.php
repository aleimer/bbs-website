<?php
declare(strict_types=1);

// Fills an EMPTY database with the menu structure of the old site and a few
// sample entries, so the design can be developed. Real content comes from the
// Drupal migration later.  php backend/bin/seed.php
require __DIR__ . '/../vendor/autoload.php';

use Bbs\Db;
use Bbs\Settings;
use Bbs\Text;

if ((int) Db::one('SELECT COUNT(*) AS n FROM pages')['n'] > 0) {
    exit("Database already has pages – not seeding.\n");
}

$placeholder = '<p>Dieser Inhalt wird aus der bisherigen Website übernommen.</p>';

// [title, teaser, children] – children are titles or nested arrays
$tree = [
    ['Über uns', 'Das Unternehmen BBS, Geschichte und Team.', []],
    ['BBS Ingenieurbüro', 'Bauphysikalische Planung, Simulation und Gutachten.', [
        ['Leistungsspektrum', ['Wärmeschutz', 'Feuchteschutz', 'Akustik', 'Brandschutz']],
        'Simulation',
    ]],
    ['BBS Institut', 'Prüfung von Baustoffen, Bauteilen und Gebäuden sowie Forschung.', [
        ['Prüfung von Baustoffen', ['Wärmeleitfähigkeit', 'Feuchtespeicherung', 'Wasserdampfdiffusion']],
        ['Prüfung von Bauteilen', []],
        ['Prüfung von Gebäuden', ['Thermografie', 'Luftdichtheit']],
        'Forschung',
        'Software (LEC)',
    ]],
    ['BBS Consult', 'Beratung, Sachverständigenwesen und Produkt Im- und Export.', [
        'Tätigkeitsfelder', 'Leistungsbereiche', 'Sachverständigenwesen', 'Produkt Im- / Export',
    ]],
    ['carbon+ gmbh', 'Lösungen rund um Carbon und Nachhaltigkeit.', []],
    ['Referenzen', 'Projekte, Veröffentlichungen, Zertifizierungen und Mitgliedschaften.', [
        'Projekte', 'Veröffentlichungen', 'Zertifizierungen & Mitgliedschaften', 'Video-Reports',
    ]],
    ['Kontakt', 'Standorte und Ansprechpartner.', []],
];

$insert = Db::pdo()->prepare('INSERT INTO pages (parent_id, sort, slug, title, menu, link_url, teaser, body)
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
$add = function (?int $parent, int $sort, string $title, string $menu = 'main', ?string $link = null, string $teaser = '') use ($insert, $placeholder): int {
    $insert->execute([$parent, $sort, Text::slug($title), $title, $menu, $link, $teaser, $link ? '' : "<p>$teaser</p>$placeholder"]);
    return (int) Db::pdo()->lastInsertId();
};

$sort = 0;
foreach ($tree as [$title, $teaser, $children]) {
    $topId = $add(null, $sort += 10, $title, 'main', null, $teaser);
    $childSort = 0;
    foreach ($children as $child) {
        [$childTitle, $grandChildren] = is_array($child) ? $child : [$child, []];
        $childId = $add($topId, $childSort += 10, $childTitle);
        $gSort = 0;
        foreach ($grandChildren as $g) {
            $add($childId, $gSort += 10, $g);
        }
    }
    if ($title === 'Referenzen') {
        $add(null, $sort += 10, 'Aktuelles', 'main', '/aktuelles/');
    }
}
$add(null, 900, 'Impressum', 'footer');
$add(null, 910, 'Datenschutz', 'footer');

$news = Db::pdo()->prepare('INSERT INTO news (slug, title, date, teaser, body) VALUES (?, ?, ?, ?, ?)');
foreach ([
    ['2025-12-01', 'Beispielmeldung: Neues Prüfverfahren im BBS Institut', 'Kurzer Teasertext zur Meldung.'],
    ['2025-10-15', 'Beispielmeldung: Vortrag auf der Fachkonferenz', 'Kurzer Teasertext zur Meldung.'],
    ['2025-06-03', 'Beispielmeldung: Forschungsprojekt abgeschlossen', 'Kurzer Teasertext zur Meldung.'],
] as [$date, $title, $teaser]) {
    $news->execute([substr($date, 0, 7) . '-' . Text::slug($title), $title, $date, $teaser, "<p>$teaser</p>$placeholder"]);
}

$projects = Db::pdo()->prepare('INSERT INTO projects (sort, slug, title, teaser, body) VALUES (?, ?, ?, ?, ?)');
foreach (['Beispiel: Neubau Rathaus', 'Beispiel: Museum Klimakonzept'] as $i => $title) {
    $projects->execute([($i + 1) * 10, Text::slug($title), $title, 'Kurzer Teasertext zur Referenz.', $placeholder]);
}
Db::run('INSERT INTO locations (sort, name, person, address, phone) VALUES (?, ?, ?, ?, ?)',
    [10, 'BBS Wolfenbüttel', 'Beispiel Ansprechpartner', "Musterstraße 1\n38300 Wolfenbüttel", '+49 5331 000000']);
Settings::set('projects_page', (string) Db::one("SELECT id FROM pages WHERE slug = 'projekte'")['id']);
Settings::set('contact_page', (string) Db::one("SELECT id FROM pages WHERE slug = 'kontakt'")['id']);

Settings::set('site_name', 'BBS');
Settings::set('site_url', 'https://www.bbs-international.com');
Settings::set('home_description', 'BBS – Ingenieurbüro, Prüfinstitut und Beratung für Bauphysik.');
Settings::set('home_intro', '<h1>Bauphysik aus einer Hand</h1><p>Planung, Prüfung und Beratung – vom Baustoff bis zum Gebäude.</p>');

echo "Seeded sample structure.\n";
