<?php
declare(strict_types=1);

// Regenerates all static pages. Run after a template build, and daily via cron
// (so events move from "upcoming" to "past"):  php backend/bin/rebuild.php
require __DIR__ . '/../vendor/autoload.php';

$result = Bbs\Generator::rebuild();
printf("Generated %d files, removed %d stale files in %d ms\n", $result['files'], $result['removed'], $result['ms']);
