# BBS Website

Static public website + small PHP admin, hosted on IONOS shared hosting.

```
frontend/   Astro project: builds the page TEMPLATES (layout, CSS, snippets)
admin/      Vue 3 admin app (pages, news, references, contact, media) -> public/admin/
backend/    Slim 4 (PHP) admin API, public contact-form API, generator that fills the templates from SQLite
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
        ADM["admin/<br/>Vue 3 + Tiptap"]
        BUILD["npm run build<br/>(node container)"]
        ASTRO --> BUILD
        ADM --> BUILD
    end

    subgraph SERVER["IONOS web space (Apache + PHP)"]
        direction TB
        TPL["backend/templates/<br/>HTML with {{placeholders}}"]
        ADMIN["/admin/<br/>Vue admin"]
        API["/admin/api/<br/>Slim 4 (PHP)"]
        FORM["/api/kontakt<br/>contact form (PHP)"]
        DB[("data/site.sqlite")]
        GEN["Generator<br/>backend/src/Generator.php"]
        HTML["public/<br/>static HTML, CSS, uploads,<br/>sitemap.xml"]

        ADMIN -- "save" --> API
        API -- "write" --> DB
        API -- "trigger" --> GEN
        DB --> GEN
        TPL --> GEN
        GEN -- "write all pages<br/>(atomic, ~1 s)" --> HTML
        FORM -- "store message" --> DB
    end

    BUILD -- "templates + _astro assets<br/>(on design changes)" --> TPL
    BUILD -- "admin app<br/>(on admin changes)" --> ADMIN
    VISITOR(["Visitor / Google"]) -- "GET *.html<br/>no PHP runs" --> HTML
    VISITOR -- "contact form<br/>(only PHP visitors reach)" --> FORM
    FORM -. "mail()" .-> MAIL(["Mailbox"])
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

    A->>UI: edit page / news / reference / location
    UI->>API: POST/PUT JSON
    API->>DB: save
    API->>G: rebuild()
    G->>DB: read pages, news, references, locations, settings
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
docker compose run --rm -w /app/admin node npm install            # first time
docker compose run --rm -w /app/admin node npm run build          # after changes in admin/
docker compose exec web php backend/bin/set-password.php admin   # create admin / change password
docker compose exec web php backend/bin/rebuild.php               # regenerate all pages
docker compose exec web php tools/migration/scrape.php            # re-import old site (REPLACES content)
```

Admin: http://localhost:8080/admin/
Local mail inbox (contact form): http://localhost:8025

Both containers run as the unprivileged user `www-data` (like a shared-hosting account),
so files written by the web server and by CLI scripts never block each other.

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

## Admin

http://localhost:8080/admin/ (on the server: https://www.bbs-international.com/admin/)

| Area | What it does |
|---|---|
| Seiten & Menü | Page tree = main/footer menu. Drag & drop to sort and nest. Pages can be hidden (not in menu), drafts (offline incl. sub-pages) or pure menu links. |
| Aktuelles | News with date, image, teaser, text. |
| Referenzen | References (title, image, teaser, text), manual order. Shown as cards below the text of the overview page chosen in the settings; each gets its own page `<overview>/<slug>/`. |
| Kontakt | Locations (name, person, address, phone, fax, e-mail, note), manual order. Shown with the contact form below the text of the contact page; the first one also appears in the footer. |
| Nachrichten | Messages from the contact form (kept even if the e-mail could not be sent; deleted automatically after 180 days). |
| Medien | Upload (images are scaled to max. 2400 px and stripped of metadata), search, "used in", delete. |
| Einstellungen | Homepage intro and image, site name, overview page for references, contact page, recipient and sender address of the form e-mails. |

Every save regenerates the whole site, so changes are online immediately.

Security (one admin, no roles):

- Session login (`backend/src/Auth.php`): bcrypt/argon hashes, HttpOnly + SameSite=Strict cookie limited to `/admin/`,
  CSRF token on every change, 5 failed logins per IP / 30 overall per 15 min, 4 h idle timeout.
- All HTML from the editor is reduced to a fixed tag list on the server (`backend/src/Html.php`), so no scripts can reach the public site.
- Uploads: allow-list by extension **and** content; PHP/HTML/SVG are never served from `/uploads/` (`public/uploads/.htaccess`).
- On IONOS the admin additionally gets a server-level password (Basic Auth, see `public/admin/.htaccess`).
- API code lives outside the web root (`backend/`); only `public/admin/api/index.php` and `public/api/index.php` are reachable.

API (Slim 4, `backend/app.php`), all JSON under `/admin/api`:

```
POST /login  /logout   GET /me   GET /health
GET|POST /pages   GET|PUT|DELETE /pages/{id}   PUT /pages-order
GET|POST /news    GET|PUT|DELETE /news/{id}
GET|POST /projects   GET|PUT|DELETE /projects/{id}    PUT /projects-order    (references)
GET|POST /locations  GET|PUT|DELETE /locations/{id}   PUT /locations-order
GET /messages        DELETE /messages/{id}
GET|POST|DELETE /media   GET /media/usage?url=
GET|PUT /settings   POST /rebuild
```

Contact form (`backend/public-api.php`, the only PHP code visitors can reach):

```
POST /api/kontakt     name, email, phone, message, consent (+ honeypot "website")
```

- With `Accept: application/json` (the form's script) it answers JSON; without JavaScript it
  redirects to `<contact page>/gesendet/` or `/fehler/` (generated, `noindex`).
- The message is stored first, then sent with PHP `mail()` to the address from the settings
  (`Reply-To` = sender). On IONOS the sender address must belong to the own domain.
- Spam protection without third parties: honeypot field, `Origin` check, max. 3 messages per IP
  in 10 min and 50 per day, max. 3 links. IPs are only stored as keyed hashes.
- Locally all mail goes to **Mailpit**: http://localhost:8025
