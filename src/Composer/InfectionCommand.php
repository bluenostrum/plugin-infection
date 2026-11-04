<?php

declare(strict_types=1);

namespace Bluenostrum\Infection\Composer;

use Composer\Command\BaseCommand;
use Composer\Util\Platform;
use Composer\Util\ProcessExecutor;
use Override;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function is_array;
use function is_file;
use function is_string;
use function sprintf;
use function trim;

use const PHP_BINARY;

/**
 * composer infection: Infection on the shared configuration over the project's src/, with Xdebug
 * in coverage mode, on the test suite extra.bluenostrum.phpunit.testsuite names when the project
 * sets one; --diff mutates only the files changed against origin/main. Infection runs PHPUnit on
 * the var/phpunit.xml bluenostrum/plugin-phpunit writes, which the command has Composer write
 * first. The command line is the package's: the project adds nothing to it, so nothing lowers the
 * bar.
 */
#[AsCommand(
    name: 'infection',
    description: 'Runs Infection on the shared bluenostrum configuration; --diff for the files changed against main',
)]
final class InfectionCommand extends BaseCommand
{
    /**
     * Where Composer installs the configuration under the vendor directory, which its paths
     * resolve from; the package's own copy stands in where the package is not installed.
     */
    private const string INSTALLED = '/bluenostrum/plugin-infection/infection.json';

    private const string OWN = __DIR__ . '/../../infection.json';

    private const string TESTSUITE = 'extra.bluenostrum.phpunit.testsuite';

    /** The Infection executable under Composer's bin directory. */
    private function binary(mixed $binDir): string
    {
        return $this->string($binDir, 'vendor/bin') . '/infection';
    }

    /** The Composer executable running this command, which Composer names in COMPOSER_BINARY. */
    private function composer(): string
    {
        $binary = Platform::getEnv('COMPOSER_BINARY');

        return is_string($binary) && $binary !== '' ? $binary : 'composer';
    }

    /** The shipped configuration: the installed copy, or the package's own. */
    private function configuration(mixed $vendorDir): string
    {
        $installed = $this->string($vendorDir, 'vendor') . self::INSTALLED;

        return is_file($installed) ? $installed : self::OWN;
    }

    #[Override]
    protected function configure(): void
    {
        $this->addOption('diff', null, InputOption::VALUE_NONE, 'Mutate only the files changed against origin/main');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $composer = $this->requireComposer();

        $infection = $this->binary($composer->getConfig()->get('bin-dir'));

        if (! is_file($infection)) {
            $this->getIO()->writeError(sprintf('<error>%s is missing: run composer install.</error>', $infection));

            return Command::FAILURE;
        }

        $testsuite = $this->testsuite($composer->getPackage()->getExtra());

        if ($testsuite === false) {
            $this->getIO()->writeError(sprintf(
                '<error>%s must name the test suite phpunit and infection run, as a non-empty string.</error>',
                self::TESTSUITE,
            ));

            return Command::INVALID;
        }

        $executor = new ProcessExecutor($this->getIO());

        $written = $executor->executeTty([$this->composer(), 'phpunit', '--write-configuration']);

        if ($written !== 0) {
            $this->getIO()->writeError(
                '<error>var/phpunit.xml could not be written: composer phpunit --write-configuration failed.</error>',
            );

            return $written;
        }

        Platform::putEnv('XDEBUG_MODE', 'coverage');

        $diff = $input->getOption('diff') === true;

        if ($diff) {
            $executor->execute(['git', 'add', '--intent-to-add', '--all', '--', 'src']);
        }

        $command = [
            PHP_BINARY,
            '-d',
            'memory_limit=2G',
            '-d',
            'opcache.enable_cli=1',
            $infection,
            '--configuration=' . $this->configuration($composer->getConfig()->get('vendor-dir')),
            '--threads=max',
            '--show-mutations=0',
            '--no-progress',
        ];

        if ($testsuite !== null) {
            $command[] = '--test-framework-options=--testsuite=' . $testsuite;
        }

        if ($diff) {
            $command = [
                ...$command,
                '--git-diff-filter=AM',
                '--git-diff-base=origin/main',
                '--ignore-msi-with-no-mutations',
            ];
        }

        return $executor->executeTty($command);
    }

    /** @return array<mixed> the value when it is an array, else none */
    private function map(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    /** The value when it is a string, else the default. */
    private function string(mixed $value, string $default): string
    {
        return is_string($value) ? $value : $default;
    }

    /**
     * The test suite the project names, null when it names none, false when the setting is no
     * non-empty string.
     *
     * @param array<mixed> $extra the root package's extra
     */
    private function testsuite(array $extra): string|false|null
    {
        $phpunit = $this->map($this->map($extra['bluenostrum'] ?? null)['phpunit'] ?? null);

        if (($phpunit['testsuite'] ?? null) === null) {
            return null;
        }

        $testsuite = $this->string($phpunit['testsuite'], '');

        return trim($testsuite) === '' ? false : trim($testsuite);
    }
}
