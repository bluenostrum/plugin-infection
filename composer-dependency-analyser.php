<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

$config = new Configuration();

// The package ships no PHP code; its only PHP is the consumer project
// tests/consumer/run runs the shipped configuration against.
$config->addPathToScan(__DIR__ . '/tests', isDev: true);

// The consumer project loads its class from the copy Infection mutates, not
// through this repository's autoloader.
$config->ignoreErrorsOnPath(__DIR__ . '/tests/consumer/project', [ErrorType::UNKNOWN_CLASS]);

// The package is infection.json alone: consumers run infection/infection with
// it, and no PHP code here references the package.
$config->ignoreErrorsOnPackage('infection/infection', [ErrorType::UNUSED_DEPENDENCY]);

return $config;
