# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

Releases up to 1.1.0 are not recorded here; their tags and commits on GitHub describe them.

## [Unreleased]

### Changed

- Requires `bluenostrum/plugin-composer` `^2.0.1` and `bluenostrum/plugin-phpunit` `^2.0.1`, and the repository develops against the other bluenostrum plugins' latest releases.

## [3.0.1] - 2026-12-27

### Changed

- Requires `bluenostrum/plugin-composer` `^2.0.0`, and the repository develops against the other bluenostrum plugins' public releases.

### Security

- Requires PHP 8.6.1 (`^8.6.1`), up from `^8.6`, so the package no longer installs on PHP 8.6.0, whose security vulnerabilities 8.6.1 fixes.

## [3.0.0] - 2026-12-17

### Added

- The package metadata names its homepage, issue tracker, source and security policy, and keywords for Packagist search.

### Changed

- Released publicly on Packagist under the MIT licence; it was proprietary.
- Every dependency installs from Packagist: the bluenostrum.com Composer repository is gone, and CI needs no private access token.
- Requires `bluenostrum/plugin-composer` `^1.2.1 || ^2.0`: 2.0.0 is the same code as 1.2.1, released under the MIT licence.
- Requires `bluenostrum/plugin-phpunit` `^2.0`, whose `composer phpunit --write-configuration` the command runs before Infection: requiring `bluenostrum/plugin-infection` alone now installs it, where `composer infection` failed without it.
- The repository develops against `bluenostrum/plugin-captainhook` `^3.0`, whose `doctor` accepts a plugin requiring a sibling it runs.

## [2.1.1] - 2026-12-11

### Changed

- The package requires `bluenostrum/plugin-composer` `^1.2` at run time, up from `^1.1`; `infection/infection` stays at `^0.35.10`, and the repository is tested on 0.35.15.
- The repository takes the sibling plugins' PHP 8.6 releases: `bluenostrum/plugin-captainhook` `^2.4`, `bluenostrum/plugin-dependency-analyser` `^2.3`, `bluenostrum/plugin-phpcs` `^2.2`, `bluenostrum/plugin-phpstan` `^2.6`, `bluenostrum/plugin-phpunit` `^1.3` and `bluenostrum/plugin-rector` `^2.3.1`, with `symfony/console` and `symfony/process` at `^8.2.1`.
- CI runs on `actions/checkout` v7 and `actions/cache` v6.

### Security

- The repository requires `composer/composer` `^2.11.4`, a development requirement, fixing GHSA-9hpw-685q-356f and GHSA-374h-4mh9-7rpm.

## [2.1.0] - 2026-11-20

### Changed

- Requires PHP 8.6 (`^8.6`), up from 8.5.12; CI runs on 8.6.
- `composer infection` takes an optional `ProcessExecutor`, so a test runs it in process; Composer's own runs Composer, git and Infection otherwise. Nothing a project sees changes.
- The repository requires `bluenostrum/plugin-phpunit` `^1.2`, whose `composer coverage` in `ci` fails unless the tests cover every line, and the command tests run in process, since coverage follows no child process: `tests/Composer/run.php` is gone, and `symfony/console`, whose `CommandTester` runs the command, joins `require-dev`. The package is covered to the line, and the tests assert the whole Infection command line.

## [2.0.1] - 2026-11-05

### Changed

- The package requires `bluenostrum/plugin-composer` `^1.1` at run time and reads the root package's settings and Composer's configuration through its `Values`, in place of its own copies; nothing read changes.

### Fixed

- `composer infection --diff` no longer leaves the new `src/` files intent-to-add in the index: it takes back out exactly the entries it added once Infection finishes, leaving the user's own entries alone, and fails, instead of running on, when git cannot mark or unmark them.

## [2.0.0] - 2026-11-04

### Changed

- The package is a Composer plugin providing `composer infection`: Infection on the installed `infection.json` over the repository's `src/`, with Xdebug in coverage mode, every thread and no progress output; `--diff` mutates only the files changed against `origin/main`. The command line is the package's, so nothing lowers the bar; a repository deletes its `infection` and `infection-diff` scripts and allows the plugin in `config.allow-plugins`. `extra.bluenostrum.plugin` declares the command for `ci` to `bluenostrum/plugin-captainhook`.
- A repository whose other test suites need a database names the unit suite under `extra.bluenostrum.phpunit.testsuite` in `composer.json`, read by the command and by `composer phpunit`, instead of passing `--test-framework-options` itself; the command refuses a suite that is no non-empty string and runs nothing.
- The repository itself takes the other tools from the sibling plugins at 2.0, as its consumers do: the scripts and the hand-written `phpcs.xml.dist`, `phpstan.neon` and `rector.php` are gone, with the consumer project left out under `extra.bluenostrum` instead; its own `infection` and `infection-diff` scripts stay.
- The repository runs Psalm through `bluenostrum/plugin-psalm`: `psalm.xml` is gone, and what it added to the shared configuration lives under `extra.bluenostrum.psalm` in `composer.json`. The plugin brings Psalm 7 itself, so `vimeo/psalm` leaves `require-dev`.
- Infection runs PHPUnit on the `var/phpunit.xml` that `bluenostrum/plugin-phpunit` writes: the command has Composer write it first (`composer phpunit --write-configuration`, through the Composer running the command) and stops with its exit code when that fails, and the shipped `infection.json` points `phpUnit.configDir` at `var/`. A repository therefore needs `bluenostrum/plugin-phpunit`, which `bluenostrum/plugin-captainhook` requires wherever there is PHP code; a root `phpunit.xml.dist` is no longer read.
- The repository runs PHPUnit through `bluenostrum/plugin-phpunit`: `phpunit.xml.dist` is gone, its suites and settings live under `extra.bluenostrum.phpunit` in `composer.json`, and the plugin brings PHPUnit itself, so `phpunit/phpunit` leaves `require-dev`.

[Unreleased]: https://github.com/bluenostrum/plugin-infection/compare/3.0.1...HEAD
[3.0.1]: https://github.com/bluenostrum/plugin-infection/compare/3.0.0...3.0.1
[3.0.0]: https://github.com/bluenostrum/plugin-infection/compare/2.1.1...3.0.0
[2.1.1]: https://github.com/bluenostrum/plugin-infection/compare/2.1.0...2.1.1
[2.1.0]: https://github.com/bluenostrum/plugin-infection/compare/2.0.1...2.1.0
[2.0.1]: https://github.com/bluenostrum/plugin-infection/compare/2.0.0...2.0.1
[2.0.0]: https://github.com/bluenostrum/plugin-infection/compare/1.1.0...2.0.0
