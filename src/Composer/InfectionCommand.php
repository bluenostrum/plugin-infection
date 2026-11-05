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

use function array_filter;
use function array_map;
use function array_values;
use function explode;
use function implode;
use function is_array;
use function is_file;
use function is_string;
use function sprintf;
use function trim;

use const PHP_BINARY;

/**
 * composer infection: Infection on the shared configuration over the project's src/, with Xdebug
 * in coverage mode, on the test suite extra.bluenostrum.phpunit.testsuite names when the project
 * sets one; --diff mutates only the files changed against origin/main, new src/ files included,
 * which it marks intent-to-add for the run and takes back out of the index after. Infection runs PHPUnit on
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

        $added = $diff ? $this->intendToAdd($executor) : [];

        if ($added === null) {
            $this->getIO()->writeError(
                '<error>The new src/ files could not be marked intent-to-add for --diff.</error>',
            );

            return Command::FAILURE;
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

        return $this->mutate($executor, $command, $added);
    }

    /**
     * Marks the untracked src/ files intent-to-add, so the diff Infection takes against the working
     * tree shows them, and returns them for the command to take back out of the index; null when git
     * fails. Entries the index already holds are not touched.
     *
     * @return list<non-empty-string>|null
     */
    private function intendToAdd(ProcessExecutor $executor): array|null
    {
        $listed = $executor->execute(['git', 'ls-files', '-z', '--others', '--exclude-standard', '--', 'src'], $output);

        if ($listed !== 0) {
            return null;
        }

        $untracked = array_values(array_filter(
            explode("\0", $this->string($output, '')),
            static fn (string $path): bool => $path !== '',
        ));

        if ($untracked === []) {
            return [];
        }

        return $executor->execute(['git', 'add', '--intent-to-add', '--', ...$untracked]) === 0 ? $untracked : null;
    }

    /** @return array<mixed> the value when it is an array, else none */
    private function map(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    /**
     * Runs Infection, then takes the entries the command marked intent-to-add back out of the
     * index, failing when they stay.
     *
     * @param non-empty-list<string> $command
     * @param list<non-empty-string> $added
     */
    private function mutate(ProcessExecutor $executor, array $command, array $added): int
    {
        try {
            $status = $executor->executeTty($command);
        } finally {
            $restored = $added === []
                || $executor->execute(['git', '--literal-pathspecs', 'rm', '--cached', '--quiet', '--', ...$added])
                    === 0;
        }

        if ($restored) {
            return $status;
        }

        $this->getIO()->writeError(sprintf(
            '<error>The intent-to-add entries could not be removed from the index: run git rm --cached -- %s'
            . '</error>',
            implode(' ', array_map(ProcessExecutor::escape(...), $added)),
        ));

        return Command::FAILURE;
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
