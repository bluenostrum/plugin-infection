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
use function sprintf;
use function symlink;

use const PHP_BINARY;

/**
 * Each test lays the consumer project of tests/consumer/project out the way a consumer installs
 * the package, with the shipped configuration under vendor/bluenostrum/plugin-infection/ and this
 * repository's vendor/bin and autoloader borrowed, and runs the command from its root through
 * tests/Composer/run.php, as "composer infection" runs it.
 */
#[CoversClass(InfectionCommand::class)]
final class InfectionCommandTest extends TestCase
{
    private const string CONSUMER = __DIR__ . '/../consumer/project';

    /** The MSI line Infection prints for the one fully tested class. */
    private const string PASSED = '3 mutants were killed by Test Framework';

    /** @param list<string> $arguments */
    private function infection(TemporaryProject $project, array $arguments): Process
    {
        $process = new Process(
            [PHP_BINARY, __DIR__ . '/run.php', 'infection', '--no-ansi', ...$arguments],
            $project->root,
            ['COMPOSER' => false, 'XDEBUG_MODE' => 'off', 'COMPOSER_ROOT_VERSION' => '1.0.0'],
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

        foreach (['phpunit.xml.dist', 'src/Age.php', 'tests/AgeTest.php', 'tests/bootstrap.php'] as $file) {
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

    #[TestDox('mutation-tests the project on the shared configuration and reports the MSI')]
    public function testMutationTestsTheProject(): void
    {
        $project = $this->project();

        $process = $this->infection($project, []);

        Assert::assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());

        Assert::assertStringContainsString(self::PASSED, $process->getOutput());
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
    }

    #[TestDox('runs the test suite extra.bluenostrum.phpunit.testsuite names')]
    public function testRunsTheConfiguredTestSuite(): void
    {
        $project = $this->project(['bluenostrum' => ['phpunit' => ['testsuite' => 'unit']]]);

        $process = $this->infection($project, []);

        Assert::assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());

        Assert::assertStringContainsString(self::PASSED, $process->getOutput());
    }
}
