<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

$config = new Configuration();

// The package holds no PHP code, and the analyser refuses to run with nothing
// to scan: scan this configuration, which uses the analyser itself.
$config->addPathToScan(__FILE__, isDev: true);

// The package is infection.json alone: consumers run infection/infection with
// it, and no PHP code here references the package.
$config->ignoreErrorsOnPackage('infection/infection', [ErrorType::UNUSED_DEPENDENCY]);

return $config;
