<?php
declare(strict_types=1);

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Factory\AppFactory;

$app = AppFactory::create();
$app->setBasePath('/admin/api');
$app->addBodyParsingMiddleware();
$app->addErrorMiddleware(false, true, true);

$app->get('/health', function (Request $req, Response $res): Response {
    $db = new PDO('sqlite:' . __DIR__ . '/../data/site.sqlite');
    $res->getBody()->write(json_encode([
        'php'    => PHP_VERSION,
        'sqlite' => $db->query('select sqlite_version()')->fetchColumn(),
        'gd'     => extension_loaded('gd'),
    ]));
    return $res->withHeader('Content-Type', 'application/json');
});

return $app;
