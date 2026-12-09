-- Optional image per page: shown on the section cards (home) and as banner on the page.
ALTER TABLE pages ADD COLUMN image TEXT NOT NULL DEFAULT '';
