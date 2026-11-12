# AGENTS.md

This file provides guidance to AI coding agents when working with code in this repository.

## Overview

This is the shared Infection package (`bluenostrum/plugin-infection`): the mutation testing standard
every bluenostrum PHP repository shares, shipped as `infection.json`, and the Composer plugin whose
`composer infection` command runs Infection with it. Its one runtime bluenostrum dependency is
`bluenostrum/plugin-composer`, whose `Values` the command reads `composer.json` and Composer's
configuration with. `README.md` documents the consumer side.

## Commands

Every tool runs as a Composer command a sibling bluenostrum plugin provides, each owning its whole command line (no path or option narrows a run): `phpstan`, `psalm`, `phpunit`, `phpcs` (`--fix` runs phpcbf), `rector` (`--fix` rewrites), `fix` (rector then phpcs, both fixing), `lint`, `deps`, `coverage` (CI, 100% of the lines). Also `composer audit`, `composer validate --strict`, `composer normalize --dry-run`. Composer never loads a root package as a plugin, so `infection` and `infection-diff` here are this repository's own scripts (its `src/`, run on a copy of `infection.json` under `vendor/bluenostrum/plugin-infection/`, where the shipped paths resolve, with `phpUnit.configDir` set back to the root while this repository keeps its own `phpunit.xml.dist`), as is `consumer` (`tests/consumer/run`: Infection, with Xdebug coverage, runs the shipped `infection.json` on the one-class project in `tests/consumer/project/`, laid out as a consumer installs the package, with the `var/phpunit.xml` it carries in the shape `bluenostrum/plugin-phpunit` writes it, so Infection validates the file against its schema and the project must reach the configured MSI). A scoped run by hand goes to the tool itself on the configuration the commands write under `var/`: `vendor/bin/phpstan analyse -c var/phpstan.neon src`, `vendor/bin/psalm -c var/psalm.xml src`, `vendor/bin/phpunit -c var/phpunit.xml --filter Command`, `vendor/bin/phpcbf --standard=var/phpcs.xml.dist src`.

The tools read this repository's additions from `extra.bluenostrum` in `composer.json` (`exclude` leaving the consumer project out of every tool, and `dependency-analyser.ignore`, each entry scoped to paths with a reason); the files `composer phpcs` and `composer phpstan` write from them go under `var/` on every run, so the root holds no tool file. The pipelines and the git hooks come from `bluenostrum/plugin-captainhook`; `extra.bluenostrum.captainhook.ci` adds `composer infection`, the own script, to `ci`.

| Command | Runs | Use |
|---|---|---|
| `composer install` | The dependencies, then the git hooks | Fresh checkout or worktree, before any pipeline |
| `composer verify` | `doctor`, then every tool in parallel; prints only failed logs and a summary line (`VERIFY_VERBOSE=1` for all) | An answer without a stamp |
| `composer pre-commit` | `verify`, skipped when the tree is unchanged since its last pass | Once before committing; the commit hook trusts its stamp |
| `composer pre-push` | `verify`, same stamp rule under its own stamp | Push hook |
| `composer ci` | Every tool serially, then full Infection | CI, on PHP 8.5 (`.github/workflows/test.yml`) |

### Validation Loop

Iterate with scoped runs of the tools, then run `composer pre-commit` once. Every step passes with zero errors.

## Architecture

- `infection.json` — The shipped configuration. Every path in it is relative to its own directory, `vendor/bluenostrum/plugin-infection/` in a consumer, so `../../..` is the project root.
- `src/Composer/` — The Composer plugin (`Plugin`, `extra.class` in `composer.json`; the package's type is `composer-plugin`), its `Commands` capability and `InfectionCommand`: `composer infection`, first `<COMPOSER_BINARY> phpunit --write-configuration` (Composer names itself in `COMPOSER_BINARY`; `composer` on the `PATH` otherwise), so `bluenostrum/plugin-phpunit` writes `var/phpunit.xml`, stopping with its exit code when that fails; then Infection on the installed copy of `infection.json` (the package's own file where it is not installed, as in the tests), whose `phpUnit.configDir` is `../../../var`, resolved, as every path in the file, against the file's own directory, with `XDEBUG_MODE=coverage`, `--threads=max`, no mutations shown and no progress; `--test-framework-options=--testsuite=<suite>` when the project sets `extra.bluenostrum.phpunit.testsuite`, which the command reads from the root package and refuses when it is no non-empty string; `--diff` marks the untracked `src/` files intent-to-add, failing when git cannot, adds Infection's git-diff options, and afterwards, in a `finally`, removes exactly those entries from the index again (`git --literal-pathspecs rm --cached`), failing with the command to run when that fails; entries the user made stay. Not a scratch `GIT_INDEX_FILE`: Infection passes its environment to PHPUnit and every mutant, so a test running git in its own repository would write into that index. No argument or option a project could lower the bar with. The command takes an optional `ProcessExecutor`, for the tests; Composer's own runs the processes otherwise. `extra.bluenostrum.plugin` in `composer.json` declares the command for `ci` to `bluenostrum/plugin-captainhook`. `composer/composer` is a dev requirement for the analysis and the tests: Composer provides its own classes and `symfony/console` to a plugin at run time.
- `tests/Composer/` — `InfectionCommandTest` lays the consumer project out as a consumer installs the package, the shipped file under `vendor/bluenostrum/plugin-infection/`, and runs the command in process, since coverage follows no child process: Symfony's `CommandTester`, Composer's `Application` attached, the IO a `BufferIO`, Composer from `Factory::create()` on the project's `composer.json`, the environment it sets and the working directory restored after each run, and `CapturingExecutor`, which runs what the command hands `executeTty()` without a terminal, records each command line and keeps what the processes print (`Ran` holds what a run left). Two tests run Infection itself; the others hand its command line to a stand-in that returns a status, throws, or locks the index, and assert the whole command line. `tests/Composer/bin/composer` stands in for Composer, on the `PATH` and through `COMPOSER_BINARY`: `phpunit --write-configuration` copies the consumer fixture's `var/phpunit.xml` into the project and logs the call, `FAKE_COMPOSER_FAILS=1` makes it fail, and `config bin-dir`, which Infection asks, answers as Composer does; `PluginTest` covers the capability; `TemporaryProject` is the throwaway directory, removed with its symlink to this repository's `vendor/bin`.
- `tests/consumer/` — The project `composer consumer` runs the shipped file on, through `tests/consumer/run`.

## Rules

- Never write a path in `infection.json` relative to the working directory.
- A change to `infection.json` changes every repository: `composer consumer` and the command tests prove the file loads
  and runs, but run Infection in at least one real consumer with the changed file before
  committing too, and update `README.md` in the same commit. Keep the consumer project's tests
  killing every mutant, so the configured MSI stays reachable.
- The standard never lowers the MSI or ignores code beyond what it lists. The one setting a
  repository may make, the test suite, goes under `extra.bluenostrum.phpunit` in its `composer.json`.

## Commits

Conventional commits, validated by CaptainHook. No self-credit (enforced by the `commit-msg` hook
from `bluenostrum/plugin-captainhook`).

## Development Standards

- PHP 8.5.12+ with strict types
- The `Bluenostrum` coding standard of `bluenostrum/plugin-phpcs`
- PHPStan level max with the shared rules of `bluenostrum/plugin-phpstan`, Psalm level 1
- Rector from `bluenostrum/plugin-rector`'s `Preset`
- 100% line coverage (`composer coverage`) and 100% mutation score (`composer infection`), both in `ci`
