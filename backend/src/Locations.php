<?php
declare(strict_types=1);

namespace Bbs;

/** Office locations, listed on the contact page chosen in the settings (contact_page). */
final class Locations
{
    public static function pageId(): ?int
    {
        $id = (int) Settings::get('contact_page');
        return $id > 0 && Db::one('SELECT id FROM pages WHERE id = ?', [$id]) !== null ? $id : null;
    }

    public static function list(): array
    {
        return array_map(self::cast(...), Db::all(
            'SELECT id, name, person, address, phone, email, published, updated_at FROM locations ORDER BY sort, id'));
    }

    public static function get(int $id): array
    {
        return self::cast(Db::one('SELECT * FROM locations WHERE id = ?', [$id]) ?? throw HttpError::notFound());
    }

    public static function save(?int $id, array $data): array
    {
        if ($id !== null) {
            self::get($id);
        }
        $in = new Input($data);
        $row = [
            'name'      => $in->str('name', 200, true, 'Der Name'),
            'person'    => $in->str('person', 200),
            'address'   => $in->str('address', 1000),
            'phone'     => $in->str('phone', 60),
            'fax'       => $in->str('fax', 60),
            'email'     => $in->str('email', 200),
            'note'      => $in->str('note', 2000),
            'published' => $in->bool('published') ? 1 : 0,
        ];
        if ($row['email'] !== '' && filter_var($row['email'], FILTER_VALIDATE_EMAIL) === false) {
            $in->error('email', 'Bitte eine gültige E-Mail-Adresse angeben.');
        }
        foreach (['phone', 'fax'] as $k) {
            if ($row[$k] !== '' && !preg_match('~^[0-9 +()/.\-]+$~', $row[$k])) {
                $in->error($k, 'Nur Ziffern, Leerzeichen und + ( ) / - erlaubt.');
            }
        }
        $in->check();

        $cols = ['name', 'person', 'address', 'phone', 'fax', 'email', 'note', 'published'];
        $values = array_map(fn(string $c) => $row[$c], $cols);
        if ($id === null) {
            $sort = (int) Db::one('SELECT COALESCE(MAX(sort), 0) + 10 n FROM locations')['n'];
            Db::run('INSERT INTO locations (' . implode(', ', $cols) . ', sort) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [...$values, $sort]);
            $id = (int) Db::pdo()->lastInsertId();
        } else {
            Db::run('UPDATE locations SET ' . implode(' = ?, ', $cols) . ' = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?', [...$values, $id]);
        }
        return self::get($id);
    }

    public static function delete(int $id): void
    {
        self::get($id);
        Db::run('DELETE FROM locations WHERE id = ?', [$id]);
    }

    private static function cast(array $r): array
    {
        $r['id'] = (int) $r['id'];
        $r['published'] = (bool) $r['published'];
        return $r;
    }
}
