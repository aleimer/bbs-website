-- Events are no longer a content type (they live on a normal page).
DROP TABLE IF EXISTS events;

-- References ("Referenzen"): shown as cards on the overview page chosen in the
-- settings (projects_page); each one gets its own page below it.
-- (Table is called "projects" because REFERENCES is an SQL keyword.)
CREATE TABLE projects (
    id               INTEGER PRIMARY KEY,
    sort             INTEGER NOT NULL DEFAULT 0,
    slug             TEXT    NOT NULL UNIQUE,
    title            TEXT    NOT NULL,
    teaser           TEXT    NOT NULL DEFAULT '',
    image            TEXT    NOT NULL DEFAULT '',
    body             TEXT    NOT NULL DEFAULT '',
    meta_description TEXT    NOT NULL DEFAULT '',
    published        INTEGER NOT NULL DEFAULT 1,
    created_at       TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX projects_sort ON projects(sort);

-- Locations, listed on the contact page chosen in the settings (contact_page).
CREATE TABLE locations (
    id         INTEGER PRIMARY KEY,
    sort       INTEGER NOT NULL DEFAULT 0,
    name       TEXT    NOT NULL,
    person     TEXT    NOT NULL DEFAULT '',
    address    TEXT    NOT NULL DEFAULT '',   -- multi-line plain text
    phone      TEXT    NOT NULL DEFAULT '',
    fax        TEXT    NOT NULL DEFAULT '',
    email      TEXT    NOT NULL DEFAULT '',
    note       TEXT    NOT NULL DEFAULT '',   -- multi-line plain text
    published  INTEGER NOT NULL DEFAULT 1,
    created_at TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX locations_sort ON locations(sort);

-- Contact form submissions. Kept even if the e-mail could not be sent.
-- ip_hash: keyed hash of the sender IP, only used for rate limiting.
CREATE TABLE messages (
    id         INTEGER PRIMARY KEY,
    created_at TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    name       TEXT    NOT NULL,
    email      TEXT    NOT NULL,
    phone      TEXT    NOT NULL DEFAULT '',
    message    TEXT    NOT NULL,
    mail_sent  INTEGER NOT NULL DEFAULT 0,
    ip_hash    TEXT    NOT NULL DEFAULT ''
);
CREATE INDEX messages_ip ON messages(ip_hash, created_at);
