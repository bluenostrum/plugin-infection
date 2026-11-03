# AGENTS.md

This file provides guidance to AI coding agents when working with code in this repository.

## Overview

This is the shared Infection package (`bluenostrum/plugin-infection`): the mutation testing standard
every bluenostrum PHP repository shares, shipped as `infection.json`, and the Composer plugin whose
`composer infection` command runs Infection with it. `README.md` documents the consumer side.

## Commands

A composer script runs one tool and passes arguments through (`composer phpunit -- --filter Command`): `phpstan`, `psalm`, `phpunit`, `phpcs`, `phpcbf`, `rector` (dry run), `fix` (rector then phpcbf), `lint`, `deps` (the shared configuration of `bluenostrum/plugin-dependency-analyser`, with the ignores under `extra.bluenostrum.dependency-analyser` in `composer.json`), `coverage`, `infection` and `infection-diff` (this repository's own `src/`, run on a copy of `infection.json` under `vendor/bluenostrum/plugin-infection/`, where the shipped paths resolve) and `consumer` (`tests/consumer/run`: Infection, with Xdebug coverage, runs the shipped `infection.json` on the one-class project in `tests/consumer/project/`, laid out as a consumer installs the package, so Infection validates the file against its schema and the project must reach the configured MSI). Also `composer audit`, `composer validate --strict`, `composer normalize --dry-run`.

CI runs `consumer` twice: on the locked Infection, and in the `lowest-deps` job on the lowest
version the `infection/infection` constraint admits.

The pipelines and the git hooks come from `bluenostrum/plugin-captainhook`
(`extra.captainhook.config` in `composer.json`), with the `check` and `ci` lists `composer.json` declares.

| Command | Runs | Use |
|---|---|---|
| `composer install` | The dependencies, then the git hooks | Fresh checkout or worktree, before any pipeline |
| `vendor/bin/bluenostrum-dev check` | Every tool in parallel; prints only failed logs and a summary line (`CHECK_VERBOSE=1` for all) | An answer without a stamp |
| `vendor/bin/bluenostrum-dev pre-commit` | `check`, skipped when the tree is unchanged since its last pass | Once before committing; the commit hook trusts its stamp |
| `vendor/bin/bluenostrum-dev pre-push` | `check`, same stamp rule under its own stamp | Push hook |
| `vendor/bin/bluenostrum-dev ci` | Every tool serially, then Infection | CI, on PHP 8.5 (`.github/workflows/test.yml`) |

### Validation Loop

Iterate with the scoped composer scripts, then run `vendor/bin/bluenostrum-dev pre-commit` once. Every step passes with zero errors.

## Architecture

- `infection.json` — The shipped configuration. Every path in it is relative to its own directory, `vendor/bluenostrum/plugin-infection/` in a consumer, so `../../..` is the project root.
- `src/Composer/` — The Composer plugin (`Plugin`, `extra.class` in `composer.json`; the package's type is `composer-plugin`), its `Commands` capability and `InfectionCommand`: `composer infection`, Infection on the installed copy of `infection.json` (the package's own file where it is not installed, as in the tests) with `XDEBUG_MODE=coverage`, `--threads=max`, no mutations shown and no progress; `--test-framework-options=--testsuite=<suite>` when the project sets `extra.bluenostrum.phpunit.testsuite`, which the command reads from the root package and refuses when it is no non-empty string; `--diff` marks new `src/` files intent-to-add and adds Infection's git-diff options. No argument or option a project could lower the bar with. `extra.bluenostrum.plugin` in `composer.json` declares the command for `ci` to `bluenostrum/plugin-captainhook`. `composer/composer` is a dev requirement for the analysis and the tests: Composer provides its own classes and `symfony/console` to a plugin at run time.
- `tests/Composer/` — `InfectionCommandTest` lays the consumer project out as a consumer installs the package, the shipped file under `vendor/bluenostrum/plugin-infection/`, and runs the command through `tests/Composer/run.php`, Composer's application with the plugin's commands added, since Composer activates installed packages only; `PluginTest` covers the capability; `TemporaryProject` is the throwaway directory, removed with its symlink to this repository's `vendor/bin`.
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
