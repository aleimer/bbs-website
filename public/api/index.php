<?php
declare(strict_types=1);

// Entry point of the public API (contact form). All code lives in backend/.
ini_set('display_errors', '0');
ini_set('log_errors', '1');

require __DIR__ . '/../../backend/vendor/autoload.php';
$app = require __DIR__ . '/../../backend/public-api.php';
$app->run();
