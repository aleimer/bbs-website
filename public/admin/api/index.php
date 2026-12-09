<?php
declare(strict_types=1);

// Entry point only. All code lives in backend/ outside the web root.
require __DIR__ . '/../../../backend/vendor/autoload.php';
$app = require __DIR__ . '/../../../backend/app.php';
$app->run();
