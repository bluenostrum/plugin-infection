<?php

declare(strict_types=1);

// The consumer's own autoloader (PHPUnit) and its source class, loaded from
// this project so Infection mutates and reloads this copy.
require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../src/Age.php';
