<?php
declare(strict_types=1);

/**
 * Public API (Slim 4), mounted at /api. The only code visitors can reach.
 *
 *   POST /api/kontakt   contact form
 *
 * With "Accept: application/json" (the form's JavaScript) the answer is JSON.
 * Without JavaScript the browser posts normally and is redirected to the
 * "gesendet" or "fehler" page below the contact page.
 */

use Bbs\Contact;
use Bbs\HttpError;
use Bbs\Locations;
use Bbs\Pages;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\RequestHandlerInterface as Handler;
use Slim\Exception\HttpMethodNotAllowedException;
use Slim\Exception\HttpNotFoundException;
use Slim\Factory\AppFactory;

$app = AppFactory::create();
$app->setBasePath('/api');

$json = static function (Response $res, array $data, int $status = 200): Response {
    $res->getBody()->write(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    return $res->withStatus($status)
        ->withHeader('Content-Type', 'application/json; charset=utf-8')
        ->withHeader('Cache-Control', 'no-store');
};

$app->addBodyParsingMiddleware();
$app->addRoutingMiddleware();

$app->add(function (Request $req, Handler $next) use ($app, $json): Response {
    try {
        return $next->handle($req);
    } catch (HttpNotFoundException | HttpMethodNotAllowedException) {
        return $json($app->getResponseFactory()->createResponse(), ['error' => 'Nicht gefunden.'], 404);
    }
});

$app->post('/kontakt', function (Request $req, Response $res) use ($json): Response {
    $wantsJson = str_contains($req->getHeaderLine('Accept'), 'application/json');
    $server = $req->getServerParams();
    $body = $req->getParsedBody();
    try {
        $result = Contact::submit(
            is_array($body) ? $body : [],
            (string) ($server['REMOTE_ADDR'] ?? ''),
            $req->getHeaderLine('Origin'),
            $req->getHeaderLine('Host'),
        );
        if ($wantsJson) {
            return $json($res, $result);
        }
        $page = 'gesendet';
    } catch (HttpError $e) {
        if ($wantsJson) {
            return $json($res, ['error' => $e->getMessage(), 'fields' => (object) $e->fields], $e->status);
        }
        $page = 'fehler';
    } catch (\Throwable $e) {
        error_log('[public api] ' . $e);
        if ($wantsJson) {
            return $json($res, ['error' => 'Die Nachricht konnte gerade nicht gesendet werden. Bitte schreiben Sie uns eine E-Mail.'], 500);
        }
        $page = 'fehler';
    }
    $contactPage = Locations::pageId();
    $target = $contactPage !== null ? Pages::pathOf($contactPage) . $page . '/' : '/';
    return $res->withStatus(303)->withHeader('Location', $target);
});

return $app;
