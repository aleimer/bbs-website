#!/usr/bin/env bash
# Publish the generated static site as a preview on GitHub Pages.
#
#   bash tools/preview/publish.sh
#
# What it does:
#   1. Regenerates all pages from the local SQLite database (Docker "web" container).
#   2. Copies public/ to a temp folder, without the admin, .htaccess and sitemap.
#   3. Rewrites root links ("/kontakt/") to the Pages sub-path ("/bbs-website/kontakt/").
#   4. Marks every page "noindex" so Google never lists the preview next to the real site.
#   5. Force-pushes the result as the single commit of the "gh-pages" branch.
#
# The preview is read-only: no PHP runs on GitHub Pages, so the admin is not included.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
cd "$ROOT"

REMOTE_URL="$(git remote get-url origin)"
REPO="$(basename -s .git "$REMOTE_URL")"     # bbs-website
BASE="/$REPO"                                # Pages serves the project under /<repo>/
OWNER_REPO="$(gh repo view --json nameWithOwner -q .nameWithOwner)"

echo "› Regenerating pages"
MSYS_NO_PATHCONV=1 docker compose exec -T web php backend/bin/rebuild.php >/dev/null

OUT="$(mktemp -d)"
trap 'rm -rf "$OUT"' EXIT

echo "› Copying public/ → $OUT"
cp -r public/. "$OUT/"
rm -rf "$OUT/admin" "$OUT/.htaccess" "$OUT/sitemap.xml" "$OUT/data"

printf 'User-agent: *\nDisallow: /\n' > "$OUT/robots.txt"
touch "$OUT/.nojekyll"   # otherwise GitHub ignores the _astro/ folder

echo "› Rewriting links to $BASE/ and adding noindex"
find "$OUT" -name '*.html' -print0 | xargs -0 perl -pi -e '
  s#\b(href|src)="/(?!/)#$1="'"$BASE"'/#g;
  s#<head>#<head><meta name="robots" content="noindex, nofollow">#;
'

echo "› Pushing gh-pages"
NAME="$(git config user.name)"; EMAIL="$(git config user.email)"
cd "$OUT"
git init -q -b gh-pages
git -c core.autocrlf=false add -A
git -c user.name="$NAME" -c user.email="$EMAIL" commit -q -m "Preview build $(date -u +%Y-%m-%dT%H:%MZ)"
git push -q --force "$REMOTE_URL" gh-pages
cd "$ROOT"

if ! gh api "repos/$OWNER_REPO/pages" >/dev/null 2>&1; then
  echo "› Enabling GitHub Pages"
  gh api -X POST "repos/$OWNER_REPO/pages" -f "source[branch]=gh-pages" -f "source[path]=/" >/dev/null 2>&1 || true
fi

echo "✓ Preview: $(gh api "repos/$OWNER_REPO/pages" -q .html_url)"
echo "  (first deploy can take 1–2 minutes)"
