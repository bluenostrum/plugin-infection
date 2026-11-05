<?php

declare(strict_types=1);

namespace Bluenostrum\Infection\Tests\Composer;

use Bluenostrum\Infection\Composer\InfectionCommand;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

use function dirname;
use function file_get_contents;
use function getenv;
use function is_string;
use function mkdir;
use function sprintf;
use function symlink;

use const PHP_BINARY;

/**
 * Each test lays the consumer project of tests/consumer/project out the way a consumer installs
 * the package, with the shipped configuration under vendor/bluenostrum/plugin-infection/ and this
 * repository's vendor/bin and autoloader borrowed, and runs the command from its root through
 * tests/Composer/run.php, as "composer infection" runs it. tests/Composer/bin/composer stands in for
 * Composer, which the command calls back to have bluenostrum/plugin-phpunit write var/phpunit.xml:
 * it copies the consumer fixture's var/phpunit.xml, so the project starts without one.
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
     * new against it.
     */
    private function gitProject(): TemporaryProject
    {
        $project = $this->project();

        $project->write('.gitignore', "/vendor/\n/var/\n/composer.log\n/infection.log\n");

        $this->git($project, ['init', '--quiet']);

        $this->git($project, ['add', '--', '.gitignore', 'composer.json', 'tests']);

        $this->git($project, ['commit', '--quiet', '--no-verify', '--message=Start']);

        $this->git($project, ['update-ref', 'refs/remotes/origin/main', 'HEAD']);

        return $project;
    }

    /**
     * @param list<string>                $arguments
     * @param array<string, string|false> $environment
     */
    private function infection(TemporaryProject $project, array $arguments, array $environment = []): Process
    {
        $path = getenv('PATH');

        $process = new Process(
            [PHP_BINARY, __DIR__ . '/run.php', 'infection', '--no-ansi', ...$arguments],
            $project->root,
            [
                'COMPOSER' => false,
                'COMPOSER_BINARY' => false,
                'FAKE_COMPOSER_FAILS' => false,
                'PATH' => dirname(self::FAKE_COMPOSER) . ':' . (is_string($path) ? $path : ''),
                'XDEBUG_MODE' => 'off',
                'COMPOSER_ROOT_VERSION' => '1.0.0',
                ...$environment,
            ],
            timeout: null,
        );

        $process->run();

        return $process;
    }

    /** @param array<string, mixed> $extra the project's extra */
    private function project(array $extra = [], bool $infectionInstalled = true): TemporaryProject
    {
        $project = new TemporaryProject();

        $project->composer(['name' => 'acme/consumer', 'extra' => $extra]);

        foreach (['src/Age.php', 'tests/AgeTest.php', 'tests/bootstrap.php'] as $file) {
            $project->write($file, (string) file_get_contents(self::CONSUMER . '/' . $file));
        }

        $repository = dirname(__DIR__, 2);

        $project->write(
            'vendor/bluenostrum/plugin-infection/infection.json',
            (string) file_get_contents($repository . '/infection.json'),
        );

        $project->write(
            'vendor/autoload.php',
            sprintf("<?php\n\nreturn require '%s/vendor/autoload.php';\n", $repository),
        );

        if ($infectionInstalled) {
            symlink($repository . '/vendor/bin', $project->root . '/vendor/bin');
        }

        return $project;
    }

    #[TestDox('calls back the Composer that COMPOSER_BINARY names, and the one on the PATH when it is empty')]
    public function testCallsBackTheComposerRunningIt(): void
    {
        $project = $this->project();

        mkdir($project->root . '/tools');

        symlink(self::FAKE_COMPOSER, $project->root . '/tools/composer-binary');

        $named = $this->infection($project, [], ['COMPOSER_BINARY' => $project->root . '/tools/composer-binary']);

        Assert::assertSame(0, $named->getExitCode(), $named->getOutput() . $named->getErrorOutput());

        $empty = $this->infection($project, [], ['COMPOSER_BINARY' => '']);

        Assert::assertSame(0, $empty->getExitCode(), $empty->getOutput() . $empty->getErrorOutput());

        Assert::assertSame(
            "tools/composer-binary phpunit --write-configuration\n" . self::WRITTEN,
            file_get_contents($project->root . '/composer.log'),
        );
    }

    #[TestDox('with --diff, fails running no Infection outside a git repository')]
    public function testDiffFailsOutsideAGitRepository(): void
    {
        $project = $this->project();

        $process = $this->infection($project, ['--diff'], ['GIT_CEILING_DIRECTORIES' => dirname($project->root)]);

        Assert::assertSame(1, $process->getExitCode());

        Assert::assertStringContainsString(
            'The new src/ files could not be marked intent-to-add for --diff.',
            $process->getErrorOutput(),
        );

        Assert::assertStringNotContainsString('Mutation Score', $process->getOutput());
    }

    #[TestDox('with --diff, fails naming the entries to remove when it cannot take them back out of the index')]
    public function testDiffFailsWhenTheIndexCannotBeRestored(): void
    {
        $project = $this->gitProject();

        $bootstrap = (string) file_get_contents(self::CONSUMER . '/tests/bootstrap.php');

        $project->write('tests/bootstrap.php', $bootstrap . "\ntouch(__DIR__ . '/../.git/index.lock');\n");

        $process = $this->infection($project, ['--diff'], ['GIT_CEILING_DIRECTORIES' => dirname($project->root)]);

        Assert::assertSame(1, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());

        Assert::assertStringContainsString(self::PASSED, $process->getOutput());

        Assert::assertStringContainsString(
            "The intent-to-add entries could not be removed from the index: run git rm --cached -- 'src/Age.php'",
            $process->getErrorOutput(),
        );
    }

    #[TestDox('with --diff, fails running no Infection when the new src/ files cannot be marked intent-to-add')]
    public function testDiffFailsWhenTheNewFilesCannotBeMarked(): void
    {
        $project = $this->gitProject();

        $project->write('.git/index.lock', '');

        $process = $this->infection($project, ['--diff'], ['GIT_CEILING_DIRECTORIES' => dirname($project->root)]);

        Assert::assertSame(1, $process->getExitCode());

        Assert::assertStringContainsString(
            'The new src/ files could not be marked intent-to-add for --diff.',
            $process->getErrorOutput(),
        );

        Assert::assertStringNotContainsString('Mutation Score', $process->getOutput());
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

        $process = $this->infection($project, ['--diff'], ['GIT_CEILING_DIRECTORIES' => dirname($project->root)]);

        Assert::assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());

        Assert::assertStringContainsString(self::PASSED, $process->getOutput());

        Assert::assertSame(
            "A  src/A.php\n A src/Intended.php\n?? src/Age.php\n?? src/[A].php\n",
            $this->git($project, ['status', '--porcelain', '--', 'src'])->getOutput(),
        );
    }

    #[TestDox('has Composer write var/phpunit.xml, then mutation-tests the project on it and reports the MSI')]
    public function testMutationTestsTheProject(): void
    {
        $project = $this->project();

        $process = $this->infection($project, []);

        Assert::assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());

        Assert::assertStringContainsString(self::PASSED, $process->getOutput());

        Assert::assertSame(self::WRITTEN, file_get_contents($project->root . '/composer.log'));
    }

    #[TestDox('fails without running Infection when the test suite setting is malformed')]
    public function testRefusesAMalformedTestSuite(): void
    {
        $project = $this->project(['bluenostrum' => ['phpunit' => ['testsuite' => ' ']]]);

        $process = $this->infection($project, []);

        Assert::assertSame(2, $process->getExitCode());

        Assert::assertStringContainsString(
            'extra.bluenostrum.phpunit.testsuite must name the test suite phpunit and infection run, as a non-empty'
            . ' string.',
            $process->getErrorOutput(),
        );

        Assert::assertStringNotContainsString('Mutation Score', $process->getOutput());

        Assert::assertFileDoesNotExist($project->root . '/composer.log');
    }

    #[TestDox('fails naming the missing executable when Infection is not installed')]
    public function testRequiresInfectionInstalled(): void
    {
        $project = $this->project(infectionInstalled: false);

        $process = $this->infection($project, []);

        Assert::assertSame(1, $process->getExitCode());

        Assert::assertStringContainsString(
            'vendor/bin/infection is missing: run composer install.',
            $process->getErrorOutput(),
        );

        Assert::assertFileDoesNotExist($project->root . '/composer.log');
    }

    #[TestDox('runs the test suite extra.bluenostrum.phpunit.testsuite names')]
    public function testRunsTheConfiguredTestSuite(): void
    {
        $project = $this->project(['bluenostrum' => ['phpunit' => ['testsuite' => 'unit']]]);

        $process = $this->infection($project, []);

        Assert::assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());

        Assert::assertStringContainsString(self::PASSED, $process->getOutput());
    }

    #[TestDox('stops with the exit code of the write, running no Infection, when var/phpunit.xml cannot be written')]
    public function testStopsWhenTheConfigurationCannotBeWritten(): void
    {
        $project = $this->project();

        $process = $this->infection($project, [], ['FAKE_COMPOSER_FAILS' => '1']);

        Assert::assertSame(3, $process->getExitCode());

        Assert::assertStringContainsString(
            "extra.bluenostrum.phpunit is refused.\n"
            . "var/phpunit.xml could not be written: composer phpunit --write-configuration failed.\n",
            $process->getErrorOutput(),
        );

        Assert::assertStringNotContainsString('Mutation Score', $process->getOutput());
    }
}
