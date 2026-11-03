<?php

declare(strict_types=1);

use Bluenostrum\Rector\Preset;

return Preset::for(__DIR__)
    ->withSkip([
        __DIR__ . '/tests/consumer/project/*',
    ]);
