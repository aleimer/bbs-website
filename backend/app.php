<?php
declare(strict_types=1);

/**
 * Admin API (Slim 4), mounted at /admin/api.
 *
 * Every route except /health, /login and /me needs a logged-in session, and
 * every changing request (POST/PUT/DELETE) also the X-CSRF-Token header.
 * After every change the whole public site is regenerated, so saving
 * means "online".
 */

use Bbs\Auth;
use Bbs\Db;
use Bbs\Contact;
use Bbs\Generator;
use Bbs\HttpError;
use Bbs\Locations;
use Bbs\Media;
use Bbs\News;
use Bbs\Pages;
use Bbs\Projects;
use Bbs\Settings;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\RequestHandlerInterface as Handler;
use Slim\Exception\HttpNotFoundException;
use Slim\Exception\HttpMethodNotAllowedException;
use Slim\Factory\AppFactory;
use Slim\Routing\RouteCollectorProxy;

$app = AppFactory::create();
$app->setBasePath('/admin/api');

/** JSON response helper. */
function json(Response $res, mixed $data, int $status = 200): Response
{
    $res->getBody()->write(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    return $res->withStatus($status)->withHeader('Content-Type', 'application/json; charset=utf-8');
}

/** Regenerates the public site and returns the saved item plus build stats. */
function published(Response $res, mixed $item = null, int $status = 200): Response
{
    return json($res, ['item' => $item, 'rebuild' => Generator::rebuild()], $status);
}

/** @return array<string, mixed> */
function body(Request $req): array
{
    $b = $req->getParsedBody();
    return is_array($b) ? $b : [];
}

// ---------------------------------------------------------------- middleware
// (Slim runs middleware last-added-first.)

// Auth + CSRF for everything except the public endpoints.
$requireLogin = function (Request $req, Handler $next): Response {
    $user = Auth::current();
    if ($user === null) {
        throw new HttpError(401, 'Bitte anmelden.');
    }
    if (!in_array($req->getMethod(), ['GET', 'HEAD'], true) && !Auth::checkCsrf($req->getHeaderLine('X-CSRF-Token'))) {
        throw new HttpError(403, 'Sitzung ungültig. Bitte die Seite neu laden.');
    }
    return $next->handle($req)->withHeader('Cache-Control', 'no-store');
};

$app->addBodyParsingMiddleware();
$app->addRoutingMiddleware();

// Errors -> JSON. HttpError messages are meant for the admin; anything else is logged only.
$app->add(function (Request $req, Handler $next) use ($app): Response {
    try {
        return $next->handle($req);
    } catch (HttpError $e) {
        return json($app->getResponseFactory()->createResponse(), ['error' => $e->getMessage(), 'fields' => (object) $e->fields], $e->status);
    } catch (HttpNotFoundException | HttpMethodNotAllowedException) {
        return json($app->getResponseFactory()->createResponse(), ['error' => 'Unbekannte API-Adresse.'], 404);
    } catch (\Throwable $e) {
        error_log('[admin api] ' . $e);
        return json($app->getResponseFactory()->createResponse(), ['error' => 'Interner Fehler: ' . $e->getMessage()], 500);
    }
});

// -------------------------------------------------------------------- public

$app->get('/health', function (Request $req, Response $res): Response {
    return json($res, [
        'ok'     => true,
        'php'    => PHP_VERSION,
        'sqlite' => Db::pdo()->query('select sqlite_version()')->fetchColumn(),
        'gd'     => extension_loaded('gd'),
    ]);
});

$app->get('/me', function (Request $req, Response $res): Response {
    return json($res, Auth::current() ?? throw new HttpError(401, 'Bitte anmelden.'));
});

$app->post('/login', function (Request $req, Response $res): Response {
    $b = body($req);
    $ip = (string) ($req->getServerParams()['REMOTE_ADDR'] ?? '');
    return json($res, Auth::login((string) ($b['username'] ?? ''), (string) ($b['password'] ?? ''), $ip));
});

$app->post('/logout', function (Request $req, Response $res): Response {
    Auth::logout();
    return json($res, ['ok' => true]);
});

// ------------------------------------------------------------- logged in only

$app->group('', function (RouteCollectorProxy $r): void {

    // Pages (tree = menu)
    $r->get('/pages', fn(Request $q, Response $s) => json($s, Pages::list()));
    $r->get('/pages/{id:\d+}', fn(Request $q, Response $s, array $a) => json($s, Pages::get((int) $a['id'])));
    $r->post('/pages', fn(Request $q, Response $s) => published($s, Pages::save(null, body($q)), 201));
    $r->put('/pages/{id:\d+}', fn(Request $q, Response $s, array $a) => published($s, Pages::save((int) $a['id'], body($q))));
    $r->delete('/pages/{id:\d+}', function (Request $q, Response $s, array $a): Response {
        Pages::delete((int) $a['id']);
        return published($s);
    });
    $r->put('/pages-order', function (Request $q, Response $s): Response {
        Pages::reorder((array) (body($q)['items'] ?? []));
        return published($s, Pages::list());
    });

    // News
    $r->get('/news', fn(Request $q, Response $s) => json($s, News::list()));
    $r->get('/news/{id:\d+}', fn(Request $q, Response $s, array $a) => json($s, News::get((int) $a['id'])));
    $r->post('/news', fn(Request $q, Response $s) => published($s, News::save(null, body($q)), 201));
    $r->put('/news/{id:\d+}', fn(Request $q, Response $s, array $a) => published($s, News::save((int) $a['id'], body($q))));
    $r->delete('/news/{id:\d+}', function (Request $q, Response $s, array $a): Response {
        News::delete((int) $a['id']);
        return published($s);
    });

    // References
    $r->get('/projects', fn(Request $q, Response $s) => json($s, Projects::list()));
    $r->get('/projects/{id:\d+}', fn(Request $q, Response $s, array $a) => json($s, Projects::get((int) $a['id'])));
    $r->post('/projects', fn(Request $q, Response $s) => published($s, Projects::save(null, body($q)), 201));
    $r->put('/projects/{id:\d+}', fn(Request $q, Response $s, array $a) => published($s, Projects::save((int) $a['id'], body($q))));
    $r->delete('/projects/{id:\d+}', function (Request $q, Response $s, array $a): Response {
        Projects::delete((int) $a['id']);
        return published($s);
    });
    $r->put('/projects-order', function (Request $q, Response $s): Response {
        Db::reorder('projects', (array) (body($q)['ids'] ?? []));
        return published($s, Projects::list());
    });

    // Contact: locations and received messages
    $r->get('/locations', fn(Request $q, Response $s) => json($s, Locations::list()));
    $r->get('/locations/{id:\d+}', fn(Request $q, Response $s, array $a) => json($s, Locations::get((int) $a['id'])));
    $r->post('/locations', fn(Request $q, Response $s) => published($s, Locations::save(null, body($q)), 201));
    $r->put('/locations/{id:\d+}', fn(Request $q, Response $s, array $a) => published($s, Locations::save((int) $a['id'], body($q))));
    $r->delete('/locations/{id:\d+}', function (Request $q, Response $s, array $a): Response {
        Locations::delete((int) $a['id']);
        return published($s);
    });
    $r->put('/locations-order', function (Request $q, Response $s): Response {
        Db::reorder('locations', (array) (body($q)['ids'] ?? []));
        return published($s, Locations::list());
    });
    $r->get('/messages', fn(Request $q, Response $s) => json($s, Contact::list()));
    $r->delete('/messages/{id:\d+}', function (Request $q, Response $s, array $a): Response {
        Contact::delete((int) $a['id']);
        return json($s, ['ok' => true]);
    });

    // Media
    $r->get('/media', fn(Request $q, Response $s) => json($s, Media::list()));
    $r->post('/media', function (Request $q, Response $s): Response {
        $file = $q->getUploadedFiles()['file'] ?? null;
        if ($file === null) {
            throw new HttpError(400, 'Keine Datei empfangen (evtl. größer als ' . ini_get('post_max_size') . ').');
        }
        return json($s, Media::upload($file), 201);
    });
    $r->get('/media/usage', fn(Request $q, Response $s) => json($s, Media::usage((string) ($q->getQueryParams()['url'] ?? ''))));
    $r->delete('/media', function (Request $q, Response $s): Response {
        if (!Media::delete((string) ($q->getQueryParams()['url'] ?? ''))) {
            throw HttpError::notFound();
        }
        return json($s, ['ok' => true]);
    });

    // Settings (only these keys can be edited)
    $keys = ['site_name', 'home_intro', 'home_description', 'home_image', 'projects_page', 'contact_page', 'contact_email', 'mail_from'];
    $r->get('/settings', function (Request $q, Response $s) use ($keys): Response {
        return json($s, array_combine($keys, array_map(fn(string $k): string => Settings::get($k), $keys)));
    });
    $r->put('/settings', function (Request $q, Response $s) use ($keys): Response {
        $in = new Bbs\Input(body($q));
        $values = [
            'site_name'        => $in->str('site_name', 80, true, 'Der Name'),
            'home_intro'       => $in->html('home_intro', true),
            'home_description' => $in->str('home_description', 300),
            'home_image'       => $in->upload('home_image'),
            'projects_page'    => $in->str('projects_page', 12),
            'contact_page'     => $in->str('contact_page', 12),
            'contact_email'    => $in->str('contact_email', 200),
            'mail_from'        => $in->str('mail_from', 200),
        ];
        foreach (['projects_page', 'contact_page'] as $k) {
            if ($values[$k] !== '' && Db::one("SELECT id FROM pages WHERE id = ? AND COALESCE(link_url, '') = ''", [(int) $values[$k]]) === null) {
                $in->error($k, 'Bitte eine vorhandene Seite wählen.');
            }
        }
        if ($values['projects_page'] !== '' && $values['projects_page'] === $values['contact_page']) {
            $in->error('contact_page', 'Referenzen und Kontakt brauchen zwei verschiedene Seiten.');
        }
        foreach (['contact_email', 'mail_from'] as $k) {
            if ($values[$k] !== '' && filter_var($values[$k], FILTER_VALIDATE_EMAIL) === false) {
                $in->error($k, 'Bitte eine gültige E-Mail-Adresse angeben.');
            }
        }
        $in->check();
        foreach ($values as $k => $v) {
            Settings::set($k, $v);
        }
        return published($s, $values);
    });

    // Manual full rebuild
    $r->post('/rebuild', fn(Request $q, Response $s) => published($s));

})->add($requireLogin);

return $app;
