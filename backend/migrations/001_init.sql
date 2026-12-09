-- Pages form a tree; the tree is the menu.
-- menu: 'main' = main menu, 'footer' = footer menu (top level only), 'none' = hidden.
-- link_url: if set, the entry is only a menu link (internal like /aktuelles/ or external).
CREATE TABLE pages (
    id               INTEGER PRIMARY KEY,
    parent_id        INTEGER REFERENCES pages(id) ON DELETE RESTRICT,
    sort             INTEGER NOT NULL DEFAULT 0,
    slug             TEXT    NOT NULL,
    title            TEXT    NOT NULL,
    menu_title       TEXT,
    menu             TEXT    NOT NULL DEFAULT 'main' CHECK (menu IN ('main', 'footer', 'none')),
    link_url         TEXT,
    teaser           TEXT    NOT NULL DEFAULT '',
    body             TEXT    NOT NULL DEFAULT '',
    meta_description TEXT    NOT NULL DEFAULT '',
    published        INTEGER NOT NULL DEFAULT 1,
    created_at       TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX pages_parent ON pages(parent_id, sort);

CREATE TABLE news (
    id         INTEGER PRIMARY KEY,
    slug       TEXT    NOT NULL UNIQUE,
    title      TEXT    NOT NULL,
    date       TEXT    NOT NULL,            -- YYYY-MM-DD
    teaser     TEXT    NOT NULL DEFAULT '',
    image      TEXT    NOT NULL DEFAULT '', -- URL path, e.g. /uploads/2026/foo.jpg
    body       TEXT    NOT NULL DEFAULT '',
    published  INTEGER NOT NULL DEFAULT 1,
    created_at TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX news_date ON news(date);

CREATE TABLE events (
    id          INTEGER PRIMARY KEY,
    title       TEXT    NOT NULL,
    date_start  TEXT    NOT NULL,           -- YYYY-MM-DD
    date_end    TEXT,                       -- optional, YYYY-MM-DD
    location    TEXT    NOT NULL DEFAULT '',
    url         TEXT    NOT NULL DEFAULT '',
    description TEXT    NOT NULL DEFAULT '',
    published   INTEGER NOT NULL DEFAULT 1,
    created_at  TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX events_date ON events(date_start);

CREATE TABLE settings (
    key   TEXT PRIMARY KEY,
    value TEXT NOT NULL
);

CREATE TABLE users (
    id            INTEGER PRIMARY KEY,
    username      TEXT NOT NULL UNIQUE,
    password_hash TEXT NOT NULL,
    created_at    TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
