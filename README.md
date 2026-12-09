# BBS Website

Static public website + small PHP admin, hosted on IONOS shared hosting.

```
frontend/   Astro project: builds the page TEMPLATES (layout, CSS, snippets)
backend/    Slim 4 (PHP) admin API + generator that fills the templates from SQLite
public/     Web root. Generated HTML, assets, uploads, /admin
data/       SQLite database + runtime files (outside the web root, not in git)
tools/      One-off scripts (migration of the old Drupal site)
docker/     Local dev image (Apache + PHP, mirrors IONOS)
```

How it works: visitors only get static HTML files. When content is saved in the
admin, PHP regenerates the HTML from SQLite + templates (about a second).

## Local development (only Docker needed)

```sh
docker compose up -d                                              # http://localhost:8080
docker compose run --rm -w /var/www/site/backend web composer install
docker compose run --rm node npm install                          # first time
docker compose run --rm node npm run build                        # after changes in frontend/
docker compose exec web php backend/bin/rebuild.php               # regenerate all pages
docker compose exec web php tools/migration/scrape.php            # re-import old site (REPLACES content)
```

Placeholders in Astro templates: `<V k="title" />` → `{{title}}` (escaped text),
`<V k="body" raw />` → `{{{body}}}` (HTML). See `frontend/src/components/V.astro`.

## Preview on GitHub Pages

A read-only copy of the generated site can be published for review:

```bash
bash tools/preview/publish.sh
```

It regenerates the pages, rewrites links to the `/bbs-website/` sub-path, marks every page
`noindex`, and force-pushes the result to the `gh-pages` branch.
Preview URL: https://aleimer.github.io/bbs-website/

The admin is not part of the preview (GitHub Pages cannot run PHP).
