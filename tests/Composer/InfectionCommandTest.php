<?php

declare(strict_types=1);

namespace Bluenostrum\Infection\Tests\Composer;

use Bluenostrum\Infection\Composer\InfectionCommand;
use Closure;
use Composer\Console\Application;
use Composer\Factory;
use Composer\IO\BufferIO;
use Composer\Util\Platform;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

use function array_combine;
use function array_keys;
use function array_map;
use function chdir;
use function dirname;
use function file_get_contents;
use function getcwd;
use function is_string;
use function mkdir;
use function sprintf;
use function symlink;
use function touch;
use function unlink;

use const PHP_BINARY;

/**
 * Each test lays the consumer project of tests/consumer/project out the way a consumer installs
 * the package, with the shipped configuration under vendor/bluenostrum/plugin-infection/ and this
 * repository's vendor/bin and autoloader borrowed, and runs the command in this process from its
 * root, as "composer infection" runs it. Infection runs in a child process where a test needs it to;
 * elsewhere a stand-in takes its command line. tests/Composer/bin/composer stands in for Composer,
 * which the command calls back to have bluenostrum/plugin-phpunit write var/phpunit.xml: it copies
 * the consumer fixture's var/phpunit.xml, so the project starts without one.
 */
#[CoversClass(InfectionCommand::class)]
final class InfectionCommandTest extends TestCase
{
    private const string CONSUMER = __DIR__ . '/../consumer/project';

    private const string FAKE_COMPOSER = __DIR__ . '/bin/composer';

    /** The MSI line Infection prints for the one fully tested class. */
    private const string PASSED = '3 mutants were killed by Test Framework';

    /** How the fake Composer logs the call that writes var/phpunit.xml, reached through PATH. */
    private const string WRITTEN = "bin/composer phpunit --write-configuration\n";

    /** The call that has Composer write var/phpunit.xml, Composer reached through PATH. */
    private const array WRITE = ['composer', 'phpunit', '--write-configuration'];

    /**
     * Runs the command from the project's root in this process, as Composer would with the plugin
     * installed, with the fake Composer first on the PATH, git kept inside the project, Xdebug off
     * until the command turns coverage on, and the environment and the working directory restored
     * after it. $infection stands in for Infection; null runs it.
     *
     * @param array<string, string|true>            $options
     * @param array<non-empty-string, string|false> $environment
     * @param (Closure(): int)|null                 $infection
     */
    private function command(
        TemporaryProject $project,
        array $options = [],
        array $environment = [],
        Closure|null $infection = null,
    ): Ran {
        $path = Platform::getEnv('PATH');

        $environment = [
            'COMPOSER_BINARY' => false,
            'COMPOSER_ROOT_VERSION' => '1.0.0',
            'FAKE_COMPOSER_FAILS' => false,
            'GIT_CEILING_DIRECTORIES' => dirname($project->root),
            'PATH' => dirname(self::FAKE_COMPOSER) . ':' . (is_string($path) ? $path : ''),
            'XDEBUG_MODE' => 'off',
            ...$environment,
        ];

        $previous = array_map(Platform::getEnv(...), array_keys($environment));

        $executor = new CapturingExecutor($infection);

        $command = new InfectionCommand($executor);

        $io = new BufferIO();

        $command->setApplication(new Application());

        $command->setIO($io);

        $directory = getcwd();

        $this->environment($environment);

        chdir($project->root);

        try {
            $command->setComposer(Factory::create($io, $project->root . '/composer.json', true, true));

            $status = new CommandTester($command)->execute($options);
        } finally {
            chdir($directory === false ? '/' : $directory);

            $this->environment(array_combine(array_keys($environment), $previous));
        }

        return new Ran($status, $executor->commands, $executor->output(), $io->getOutput());
    }

    /** @param array<non-empty-string, string|false> $environment */
    private function environment(array $environment): void
    {
        foreach ($environment as $name => $value) {
            $value === false ? Platform::clearEnv($name) : Platform::putEnv($name, $value);
        }
    }

    /** @param list<string> $arguments */
    private function git(TemporaryProject $project, array $arguments): Process
    {
        $process = new Process(
            [
                'git',
                '-c',
                'user.name=Test',
                '-c',
                'user.email=test@example.com',
                '-c',
                'commit.gpgsign=false',
                ...$arguments,
            ],
            $project->root,
            ['GIT_CEILING_DIRECTORIES' => dirname($project->root)],
        );

        $process->mustRun();

        return $process;
    }

    /**
     * A git repository whose origin/main holds the project less its sources, so every src/ file is
     * new against it; src/Ignored.php is ignored.
     */
    private function gitProject(): TemporaryProject
    {
        $project = $this->project();

        $project->write('.gitignore', "/vendor/\n/var/\n/composer.log\n/infection.log\n/src/Ignored.php\n");

        $this->git($project, ['init', '--quiet']);

        $this->git($project, ['add', '--', '.gitignore', 'composer.json', 'tests']);

        $this->git($project, ['commit', '--quiet', '--no-verify', '--message=Start']);

        $this->git($project, ['update-ref', 'refs/remotes/origin/main', 'HEAD']);

        return $project;
    }

    /**
     * The Infection command line the command runs, with the options a run adds.
     *
     * @param list<string> $options
     *
     * @return non-empty-list<string>
     */
    private function infection(string $binary, string $configuration, array $options = []): array
    {
        return [
            PHP_BINARY,
            '-d',
            'memory_limit=2G',
            '-d',
            'opcache.enable_cli=1',
            $binary,
            '--configuration=' . $configuration,
            '--threads=max',
            '--show-mutations=0',
            '--no-progress',
            ...$options,
        ];
    }

    /**
     * @param array<string, mixed> $extra  the project's extra
     * @param string               $vendor Composer's vendor directory, which the shipped configuration goes under
     */
    private function project(
        array $extra = [],
        bool $infectionInstalled = true,
        string $vendor = 'vendor',
    ): TemporaryProject {
        $project = new TemporaryProject();

        $project->composer(['name' => 'acme/consumer', 'config' => ['vendor-dir' => $vendor], 'extra' => $extra]);

        foreach (['src/Age.php', 'tests/AgeTest.php', 'tests/bootstrap.php'] as $file) {
            $project->write($file, (string) file_get_contents(self::CONSUMER . '/' . $file));
        }

        $repository = dirname(__DIR__, 2);

        $project->write(
            $vendor . '/bluenostrum/plugin-infection/infection.json',
            (string) file_get_contents($repository . '/infection.json'),
        );

        $project->write(
            'vendor/autoload.php',
            sprintf("<?php\n\nreturn require '%s/vendor/autoload.php';\n", $repository),
        );

        if ($infectionInstalled) {
            symlink($repository . '/vendor/bin', $project->root . '/' . $vendor . '/bin');
        }

        return $project;
    }

    #[TestDox('calls back the Composer that COMPOSER_BINARY names, and the one on the PATH when it is empty')]
    public function testCallsBackTheComposerRunningIt(): void
    {
        $project = $this->project();

        mkdir($project->root . '/tools');

        $binary = $project->root . '/tools/composer-binary';

        symlink(self::FAKE_COMPOSER, $binary);

        $passes = static fn (): int => 0;

        $named = $this->command($project, environment: ['COMPOSER_BINARY' => $binary], infection: $passes);

        Assert::assertSame(0, $named->status, $named->output . $named->messages);

        $empty = $this->command($project, environment: ['COMPOSER_BINARY' => ''], infection: $passes);

        Assert::assertSame(0, $empty->status, $empty->output . $empty->messages);

        $infection = $this->infection(
            $project->root . '/vendor/bin/infection',
            $project->root . '/vendor/bluenostrum/plugin-infection/infection.json',
        );

        Assert::assertSame([[$binary, 'phpunit', '--write-configuration'], $infection], $named->commands);

        Assert::assertSame([self::WRITE, $infection], $empty->commands);

        Assert::assertSame(
            "tools/composer-binary phpunit --write-configuration\n" . self::WRITTEN,
            file_get_contents($project->root . '/composer.log'),
        );
    }

    #[TestDox('with --diff, fails running no Infection outside a git repository')]
    public function testDiffFailsOutsideAGitRepository(): void
    {
        $ran = $this->command($this->project(), ['--diff' => true]);

        Assert::assertSame(1, $ran->status);

        Assert::assertSame("The new src/ files could not be marked intent-to-add for --diff.\n", $ran->messages);

        Assert::assertSame([self::WRITE], $ran->commands);

        Assert::assertSame('', $ran->output);
    }

    #[TestDox('with --diff, fails naming the entries to remove when it cannot take them back out of the index')]
    public function testDiffFailsWhenTheIndexCannotBeRestored(): void
    {
        $project = $this->gitProject();

        $project->write('src/Ignored.php');

        $project->write('notes.txt', 'Outside src/.');

        $ran = $this->command(
            $project,
            ['--diff' => true],
            infection: static fn (): int => touch($project->root . '/.git/index.lock') ? 0 : 1,
        );

        Assert::assertSame(1, $ran->status, $ran->output . $ran->messages);

        Assert::assertSame(
            "The intent-to-add entries could not be removed from the index: run git rm --cached -- 'src/Age.php'\n",
            $ran->messages,
        );

        unlink($project->root . '/.git/index.lock');

        Assert::assertSame(
            " A src/Age.php\n?? notes.txt\n",
            $this->git($project, ['status', '--porcelain'])->getOutput(),
        );
    }

    #[TestDox('with --diff, fails running no Infection when the new src/ files cannot be marked intent-to-add')]
    public function testDiffFailsWhenTheNewFilesCannotBeMarked(): void
    {
        $project = $this->gitProject();

        $project->write('.git/index.lock', '');

        $ran = $this->command($project, ['--diff' => true]);

        Assert::assertSame(1, $ran->status);

        Assert::assertSame("The new src/ files could not be marked intent-to-add for --diff.\n", $ran->messages);

        Assert::assertSame([self::WRITE], $ran->commands);
    }

    #[TestDox('with --diff, mutates the new src/ files and leaves the index as it found it')]
    public function testDiffLeavesTheIndexAsItFoundIt(): void
    {
        $project = $this->gitProject();

        $project->write('src/A.php');

        $project->write('src/[A].php');

        $project->write('src/Intended.php');

        $this->git($project, ['add', '--', 'src/A.php']);

        $this->git($project, ['add', '--intent-to-add', '--', 'src/Intended.php']);

        $ran = $this->command($project, ['--diff' => true]);

        Assert::assertSame(0, $ran->status, $ran->output . $ran->messages);

        Assert::assertStringContainsString(self::PASSED, $ran->output);

        Assert::assertStringNotContainsString("rm 'src/", $ran->output);

        Assert::assertSame('', $ran->messages);

        Assert::assertSame(
            "A  src/A.php\n A src/Intended.php\n?? src/Age.php\n?? src/[A].php\n",
            $this->git($project, ['status', '--porcelain', '--', 'src'])->getOutput(),
        );
    }

    #[TestDox('with --diff, takes the new src/ files back out of the index when running Infection throws')]
    public function testDiffRestoresTheIndexWhenInterrupted(): void
    {
        $project = $this->gitProject();

        $interrupted = static fn (): int => new Process(['false'])->mustRun()->isSuccessful() ? 0 : 1;

        try {
            $this->command($project, ['--diff' => true], infection: $interrupted);

            Assert::fail('The interruption did not reach the caller.');
        } catch (ProcessFailedException $processFailedException) {
            Assert::assertSame(1, $processFailedException->getProcess()->getExitCode());
        }

        Assert::assertSame("?? src/\n", $this->git($project, ['status', '--porcelain'])->getOutput());
    }

    #[TestDox('with --diff, runs Infection on the files changed against origin/main, quietly when none is new')]
    public function testDiffRunsOnTheChangedFiles(): void
    {
        $project = $this->gitProject();

        $this->git($project, ['add', '--', 'src']);

        $ran = $this->command($project, ['--diff' => true], infection: static fn (): int => 0);

        Assert::assertSame(0, $ran->status, $ran->output . $ran->messages);

        Assert::assertSame(
            [
                self::WRITE,
                $this->infection(
                    $project->root . '/vendor/bin/infection',
                    $project->root . '/vendor/bluenostrum/plugin-infection/infection.json',
                    ['--git-diff-filter=AM', '--git-diff-base=origin/main', '--ignore-msi-with-no-mutations'],
                ),
            ],
            $ran->commands,
        );

        Assert::assertSame('', $ran->output);

        Assert::assertSame('', $ran->messages);
    }

    #[TestDox('has Composer write var/phpunit.xml, then mutation-tests the project on it and reports the MSI')]
    public function testMutationTestsTheProject(): void
    {
        $project = $this->project();

        $ran = $this->command($project);

        Assert::assertSame(0, $ran->status, $ran->output . $ran->messages);

        Assert::assertStringContainsString(self::PASSED, $ran->output);

        Assert::assertSame('', $ran->messages);

        Assert::assertSame(self::WRITTEN, file_get_contents($project->root . '/composer.log'));
    }

    #[TestDox('fails without running Infection when the test suite setting is malformed')]
    public function testRefusesAMalformedTestSuite(): void
    {
        $project = $this->project(['bluenostrum' => ['phpunit' => ['testsuite' => ' ']]]);

        $ran = $this->command($project);

        Assert::assertSame(2, $ran->status);

        Assert::assertSame(
            'extra.bluenostrum.phpunit.testsuite must name the test suite phpunit and infection run, as a non-empty'
            . " string.\n",
            $ran->messages,
        );

        Assert::assertSame([], $ran->commands);

        Assert::assertFileDoesNotExist($project->root . '/composer.log');
    }

    #[TestDox('fails naming the missing executable when Infection is not installed')]
    public function testRequiresInfectionInstalled(): void
    {
        $project = $this->project(infectionInstalled: false);

        $ran = $this->command($project);

        Assert::assertSame(1, $ran->status);

        Assert::assertSame(
            $project->root . "/vendor/bin/infection is missing: run composer install.\n",
            $ran->messages,
        );

        Assert::assertSame([], $ran->commands);

        Assert::assertFileDoesNotExist($project->root . '/composer.log');
    }

    #[TestDox('runs Infection with Xdebug in coverage mode and returns the status it exits with')]
    public function testReturnsTheStatusOfInfection(): void
    {
        $project = $this->project();

        $ran = $this->command(
            $project,
            infection: static fn (): int => Platform::getEnv('XDEBUG_MODE') === 'coverage' ? 4 : 0,
        );

        Assert::assertSame(4, $ran->status);

        Assert::assertSame(
            [
                self::WRITE,
                $this->infection(
                    $project->root . '/vendor/bin/infection',
                    $project->root . '/vendor/bluenostrum/plugin-infection/infection.json',
                ),
            ],
            $ran->commands,
        );

        Assert::assertSame('', $ran->messages);
    }

    #[TestDox('runs the test suite extra.bluenostrum.phpunit.testsuite names, trimmed')]
    public function testRunsTheConfiguredTestSuite(): void
    {
        $project = $this->project(['bluenostrum' => ['phpunit' => ['testsuite' => ' unit ']]]);

        $ran = $this->command($project, infection: static fn (): int => 0);

        Assert::assertSame(0, $ran->status, $ran->output . $ran->messages);

        Assert::assertSame(
            [
                self::WRITE,
                $this->infection(
                    $project->root . '/vendor/bin/infection',
                    $project->root . '/vendor/bluenostrum/plugin-infection/infection.json',
                    ['--test-framework-options=--testsuite=unit'],
                ),
            ],
            $ran->commands,
        );
    }

    #[TestDox("runs the package's own configuration where the package is not installed")]
    public function testRunsTheOwnConfigurationWhereNotInstalled(): void
    {
        $project = $this->project();

        unlink($project->root . '/vendor/bluenostrum/plugin-infection/infection.json');

        $ran = $this->command($project, infection: static fn (): int => 0);

        Assert::assertSame(0, $ran->status, $ran->output . $ran->messages);

        Assert::assertSame(
            [
                self::WRITE,
                $this->infection(
                    $project->root . '/vendor/bin/infection',
                    dirname(__DIR__, 2) . '/src/Composer/../../infection.json',
                ),
            ],
            $ran->commands,
        );
    }

    #[TestDox('runs the configuration and the executable under the directories Composer is configured with')]
    public function testRunsUnderTheConfiguredDirectories(): void
    {
        $project = $this->project(vendor: 'lib');

        $ran = $this->command($project, infection: static fn (): int => 0);

        Assert::assertSame(0, $ran->status, $ran->output . $ran->messages);

        Assert::assertSame(
            [
                self::WRITE,
                $this->infection(
                    $project->root . '/lib/bin/infection',
                    $project->root . '/lib/bluenostrum/plugin-infection/infection.json',
                ),
            ],
            $ran->commands,
        );
    }

    #[TestDox('stops with the exit code of the write, running no Infection, when var/phpunit.xml cannot be written')]
    public function testStopsWhenTheConfigurationCannotBeWritten(): void
    {
        $ran = $this->command($this->project(), environment: ['FAKE_COMPOSER_FAILS' => '1']);

        Assert::assertSame(3, $ran->status);

        Assert::assertSame([self::WRITE], $ran->commands);

        Assert::assertSame("extra.bluenostrum.phpunit is refused.\n", $ran->output);

        Assert::assertSame(
            "var/phpunit.xml could not be written: composer phpunit --write-configuration failed.\n",
            $ran->messages,
        );
    }
}
