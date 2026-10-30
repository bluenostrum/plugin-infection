# bluenostrum/plugin-infection

The Infection standard every bluenostrum PHP repository shares, shipped as the configuration file
Infection runs with. A repository keeps no `infection.json.dist`: its scripts point Infection at
this package's `infection.json`.

## Installation

The package is private; declare it as a VCS repository next to the other plugins:

```json
"repositories": [
    {
        "type": "vcs",
        "url": "https://github.com/bluenostrum/plugin-infection"
    }
]
```

```bash
composer require --dev bluenostrum/plugin-infection
```

It brings `infection/infection` with it, so the repository drops its own requirement on it. Allow
Infection's extension installer, delete `infection.json.dist`, and point the scripts at the shared
configuration:

```json
"config": {
    "allow-plugins": {
        "infection/extension-installer": true
    }
},
"scripts": {
    "infection": [
        "@putenv XDEBUG_MODE=coverage",
        "php -d memory_limit=2G -d opcache.enable_cli=1 vendor/bin/infection --configuration=vendor/bluenostrum/plugin-infection/infection.json --threads=max --show-mutations=0 --no-progress"
    ],
    "infection-diff": [
        "@putenv XDEBUG_MODE=coverage",
        "git add --intent-to-add --all -- src",
        "php -d memory_limit=2G -d opcache.enable_cli=1 vendor/bin/infection --configuration=vendor/bluenostrum/plugin-infection/infection.json --threads=max --show-mutations=0 --no-progress --git-diff-filter=AM --git-diff-base=origin/main --ignore-msi-with-no-mutations"
    ]
}
```

A repository whose integration suite needs a database adds
`--test-framework-options=--testsuite=unit` to both.

## The standard

Infection resolves the file's paths against the file's own directory. Composer always installs the
package at `vendor/bluenostrum/plugin-infection/`, so `../../..` is the project root.

| Setting | Value |
|---|---|
| Source | `src/`, without `Tests` folders |
| `minMsi`, `minCoveredMsi` | 100 |
| Mutators | `@default`, `ArrayItemRemoval` removing every item |
| Ignored | Every `assert()` line: tests run with assertions off, as production does, so nothing can kill a mutant inside one |
| Ignored | The Doctrine mapping arguments `nullable`, `unique`, `length` and `options: ['default' => …]`, which the schema check guards rather than the tests; they match nothing outside ORM attributes |
| `timeout` | 10 seconds |
| `tmpDir`, log | `var/infection`, `var/infection.log` |

A repository whose source is not `src/`, or that needs an Infection bootstrap, keeps an
`infection.json.dist` of its own instead (plugin-phpcs).
