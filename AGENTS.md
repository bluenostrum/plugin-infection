# AGENTS.md

This file provides guidance to AI coding agents when working with code in this repository.

## Overview

This is the shared Infection package (`bluenostrum/plugin-infection`): the mutation testing standard
every bluenostrum PHP repository shares, shipped as `infection.json`, which each repository's
`infection` and `infection-diff` scripts pass to Infection with `--configuration`. `README.md`
documents the consumer side.

## Commands

A composer script runs one tool: `lint` (the configuration parses as JSON) and `deps` (configured in
`composer-dependency-analyser.php`). Also `composer audit`,
`composer validate --strict`, `composer normalize --dry-run`.

The pipelines and the git hooks come from `bluenostrum/plugin-captainhook`
(`extra.captainhook.config` in `composer.json`), with the `check` list `composer.json` declares.

| Command | Runs | Use |
|---|---|---|
| `composer install` | The dependencies, then the git hooks | Fresh checkout or worktree, before any pipeline |
| `vendor/bin/bluenostrum-dev check` | Every tool in parallel; prints only failed logs and a summary line (`CHECK_VERBOSE=1` for all) | An answer without a stamp |
| `vendor/bin/bluenostrum-dev pre-commit` | `check`, skipped when the tree is unchanged since its last pass | Once before committing; the commit hook trusts its stamp |
| `vendor/bin/bluenostrum-dev pre-push` | `check`, same stamp rule under its own stamp | Push hook |
| `vendor/bin/bluenostrum-dev ci` | Every tool serially | CI, on PHP 8.5 (`.github/workflows/test.yml`) |

## Rules

- Every path in `infection.json` is relative to its own directory, `vendor/bluenostrum/plugin-infection/`
  in a consumer, so `../../..` is the project root. Never write a path relative to the working
  directory.
- A change to `infection.json` changes every repository: run Infection in at least one consumer
  with the changed file before committing, and update `README.md` in the same commit.
- The standard never lowers the MSI or ignores code beyond what it lists. A setting only some
  repositories need goes on their command line (`--test-framework-options`), not here.

## Commits

Conventional commits, validated by CaptainHook. No self-credit (enforced by the `commit-msg` hook
from `bluenostrum/plugin-captainhook`).
