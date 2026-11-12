<?php

declare(strict_types=1);

namespace Bluenostrum\Infection\Tests\Composer;

/**
 * What a command run in process left: its status, the command lines it handed executeTty(), what
 * its processes printed, and what it wrote.
 */
final readonly class Ran
{
    /** @param list<string|non-empty-list<string>> $commands */
    public function __construct(
        public int $status,
        public array $commands,
        public string $output,
        public string $messages,
    ) {
    }
}
