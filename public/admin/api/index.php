<?php
declare(strict_types=1);

// Entry point only. All code lives in backend/ outside the web root.
// Errors are logged, never printed: the API must always answer with clean JSON.
ini_set('display_errors', '0');
ini_set('log_errors', '1');

require __DIR__ . '/../../../backend/vendor/autoload.php';
$app = require __DIR__ . '/../../../backend/app.php';
$app->run();
