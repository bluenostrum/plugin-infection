<?php

declare(strict_types=1);

namespace Bluenostrum\Infection\Tests\Composer;

use Closure;
use Composer\IO\BufferIO;
use Composer\Util\ProcessExecutor;
use Override;

use function is_array;

use const PHP_BINARY;

/**
 * Runs what a command hands executeTty() without a terminal, recording each command line, and
 * keeps what the processes it runs print where the command does not capture it, so a test running
 * the command in process reads what Composer, git and Infection printed. With $infection, the
 * Infection command line (the one PHP runs) goes to it instead, and executeTty() returns its status.
 */
final class CapturingExecutor extends ProcessExecutor
{
    /** @var list<string|non-empty-list<string>> */
    public array $commands = [];

    private readonly BufferIO $printed;

    /** @param (Closure(): int)|null $infection */
    public function __construct(private readonly Closure|null $infection = null)
    {
        $this->printed = new BufferIO();

        parent::__construct($this->printed);
    }

    /** @param string|non-empty-list<string> $command */
    #[Override]
    public function executeTty($command, string|null $cwd = null): int
    {
        $this->commands[] = $command;

        if ($this->infection instanceof Closure && is_array($command) && $command[0] === PHP_BINARY) {
            return ($this->infection)();
        }

        $output = $this->print(...);

        return $this->execute($command, $output, $cwd);
    }

    public function output(): string
    {
        return $this->printed->getOutput();
    }

    private function print(string $type, string $buffer): void
    {
        $this->printed->writeRaw($buffer, false);
    }
}
