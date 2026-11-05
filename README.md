# bluenostrum/plugin-infection

The Infection standard every bluenostrum PHP repository shares, shipped as the configuration file
Infection runs with, and the `composer infection` command that runs it. A repository keeps no
`infection.json.dist` and no `infection` script.

## Installation

The package is private; it is served by the bluenostrum Composer registry, which needs read access
to the bluenostrum repositories on GitHub:

```json
"repositories": [
    {
        "type": "composer",
        "url": "https://bluenostrum.com/packages"
    }
]
```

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

The command refuses a `testsuite` that is no non-empty string and runs nothing.

The package declares itself to `bluenostrum/plugin-captainhook` under `extra.bluenostrum.plugin`
of its own `composer.json`, so `composer ci` runs `composer infection` last.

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
