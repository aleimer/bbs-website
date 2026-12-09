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

## Process

```mermaid
flowchart LR
    subgraph DEV["Developer machine (Docker only)"]
        direction TB
        ASTRO["frontend/<br/>Astro + Vue + CSS"]
        BUILD["npm run build<br/>(node container)"]
        ASTRO --> BUILD
    end

    subgraph SERVER["IONOS web space (Apache + PHP)"]
        direction TB
        TPL["backend/templates/<br/>HTML with {{placeholders}}"]
        ADMIN["/admin/<br/>Vue admin (planned)"]
        API["/admin/api/<br/>Slim 4 (PHP)"]
        DB[("data/site.sqlite")]
        GEN["Generator<br/>backend/src/Generator.php"]
        HTML["public/<br/>static HTML, CSS, uploads,<br/>sitemap.xml"]

        ADMIN -- "save" --> API
        API -- "write" --> DB
        API -- "trigger" --> GEN
        DB --> GEN
        TPL --> GEN
        GEN -- "write all pages<br/>(atomic, ~1 s)" --> HTML
    end

    BUILD -- "templates + _astro assets<br/>(on design changes)" --> TPL
    VISITOR(["Visitor / Google"]) -- "GET *.html<br/>no PHP runs" --> HTML
    EDITOR(["Admin"]) --> ADMIN

    OLD["Old Drupal site<br/>bbs-international.com"] -. "tools/migration/scrape.php<br/>(one-off, replaces content)" .-> DB
    HTML -. "tools/preview/publish.sh<br/>(links rewritten, noindex)" .-> PAGES["GitHub Pages preview<br/>aleimer.github.io/bbs-website"]
```

### Saving content

```mermaid
sequenceDiagram
    actor A as Admin
    participant UI as Vue admin
    participant API as Slim API (PHP)
    participant DB as SQLite
    participant G as Generator
    participant FS as public/ (HTML files)
    actor V as Visitor

    A->>UI: edit page / news / event
    UI->>API: POST/PUT JSON
    API->>DB: save
    API->>G: rebuild()
    G->>DB: read pages, news, events, settings
    G->>FS: fill templates, write HTML (temp file + rename)
    G->>FS: delete pages that no longer exist
    API-->>UI: OK
    V->>FS: GET /aktuelles/…
    FS-->>V: static HTML (change is live)
```

### Changing the design

```mermaid
flowchart LR
    E["edit frontend/src/"] --> B["docker compose run --rm node npm run build"]
    B --> T["backend/templates/ + public/_astro/"]
    T --> R["docker compose exec web php backend/bin/rebuild.php"]
    R --> P["all pages regenerated with the new design"]
    P --> U["upload to IONOS"]
```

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
