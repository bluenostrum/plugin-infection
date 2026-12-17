# bluenostrum/plugin-infection

A mutation testing standard, shipped as the configuration file
Infection runs with, and the `composer infection` command that runs it. A repository keeps no
`infection.json.dist` and no `infection` script.

## Before you adopt it

The package is published under the MIT licence. It is opinionated by design:

- It owns the whole configuration, and requires a 100% mutation score: every mutant must be
  killed. The one setting a project makes is the test suite Infection runs. An existing codebase
  should expect many escaped mutants on its first run.
- It needs `bluenostrum/plugin-phpunit`, whose PHPUnit configuration Infection runs the tests
  with, and Xdebug for coverage.
- With `bluenostrum/plugin-captainhook`, it also runs in the shared `composer ci` pipeline.
- It needs PHP 8.6 and Composer 2.6 or later.

## Installation

```bash
composer require --dev bluenostrum/plugin-infection
```

It brings `infection/infection` with it, so the repository drops its own requirement on it.
Infection runs PHPUnit on the `var/phpunit.xml` that `bluenostrum/plugin-phpunit` writes, so the
repository needs that plugin too (`bluenostrum/plugin-captainhook` requires it wherever there is PHP
code); a root `phpunit.xml.dist` is not read. The
package is a Composer plugin; allow it and Infection's extension installer, and delete
`infection.json.dist` and the `infection` and `infection-diff` scripts, which the command replaces:

```json
"config": {
    "allow-plugins": {
        "bluenostrum/plugin-*": true,
        "infection/extension-installer": true
    }
}
```

## Usage

```bash
composer infection         # the whole source tree, as ci runs it
composer infection --diff  # only the files changed against origin/main
```

The command first has Composer write `var/phpunit.xml` (`composer phpunit --write-configuration`,
through the Composer running it) and stops with its exit code when that fails. It then runs
Infection from the repository root on the installed `infection.json`, whose `phpUnit.configDir`
points at `var/`, with Xdebug in coverage mode, every thread, and no progress output. `--diff` first marks new files under
`src/` intent-to-add, so Infection sees them, takes them back out of the index after the run,
leaving entries you made untouched, and ignores the MSI when nothing changed; it fails when git
cannot mark or unmark them. Nothing on
the command line is the repository's, so nothing lowers the bar.

## Settings

A repository whose other test suites need a database names the suite the unit tests are under
`extra.bluenostrum.phpunit` in `composer.json`, which `composer phpunit` reads too:

```json
"extra": {
    "bluenostrum": {
        "phpunit": {
            "testsuite": "unit"
        }
    }
}
```

| Setting | Holds |
|---|---|
| `testsuite` | The test suite Infection runs, the one the unit tests are under |

The command refuses, and runs nothing:

- A `testsuite` that is no non-empty string.

## The standard

Infection resolves the file's paths against the file's own directory. Composer always installs the
package at `vendor/bluenostrum/plugin-infection/`, so `../../..` is the project root.

| Setting | Value |
|---|---|
| Source | `src/`; tests live in `tests/` |
| `minMsi`, `minCoveredMsi` | 100 |
| Mutators | `@default`, `ArrayItemRemoval` removing every item |
| Ignored | Every `assert()` line: tests run with assertions off, as production does, so nothing can kill a mutant inside one |
| Ignored | The Doctrine mapping arguments `nullable`, `unique`, `length` and `options: ['default' => …]`, which the schema check guards rather than the tests; they match nothing outside ORM attributes |
| `timeout` | 10 seconds |
| `tmpDir`, log | `var/infection`, `var/infection.log` |

## With plugin-captainhook

The package declares itself to `bluenostrum/plugin-captainhook` under `extra.bluenostrum.plugin`
of its own `composer.json`, so `composer ci` runs `composer infection` last.
