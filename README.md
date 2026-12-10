# vivace-project/migrator

Sonata to Vivace Migration Tool.

`vivace-project/migrator` moves a Symfony application from the Sonata packages that Vivace continues to Vivace. It
applies the renames of Vivace Core to everything git knows in the application (PHP, configuration, templates,
translations, CSS and JavaScript, and the paths of files and directories, so that bundle overrides follow), replaces
the Sonata packages in `composer.json` with the Vivace packages, and reports what text cannot change: Sonata bundles
that require Sonata's own core packages, roles stored in the database, console commands in deploy scripts and the
like. A second run changes nothing.

`vivace-project/migrator` is part of [Vivace](https://vivace-project.org/), a lean, independent open-source ecosystem
for Symfony, built from selected Sonata components and maintained for the long term. It is not one of the core
packages: it has its own repository, its own issues and its own releases.

## Requirements

PHP 8.2 or newer, Symfony 6.4, 7.4 or 8.x, and git: the application must be a git working tree without uncommitted
changes. The migrator does not depend on any Sonata or Vivace package, so it installs next to the Sonata packages of
the application.

## Installation

```bash
composer require --dev vivace-project/migrator
```

The [Vivace CLI](https://docs.vivace-project.org/cli/) comes with the migrator: with it, `vivace migrate` takes the
same options as `vendor/bin/vivace-migrator migrate`, and the application needs no development dependency.

## Usage

```bash
vendor/bin/vivace-migrator migrate --dry-run   # only report what would change
vendor/bin/vivace-migrator migrate             # change the files of the application
```

The migrator never commits: review the changes with git, work through the report, then run `composer update` to
install the Vivace packages. Once the application runs on Vivace, remove the migrator with
`composer remove --dev vivace-project/migrator`.

## Documentation

Read the migration guide at [docs.vivace-project.org](https://docs.vivace-project.org/migrator/) or in
[`doc/`](doc/index.rst): before you start, running the migration, what it changes, the report and its manual steps,
and what to do after the migration.

## Contributing and security

Issues and pull requests are welcome in this repository, see [CONTRIBUTING.md](CONTRIBUTING.md). Please report security issues privately, see [.github/SECURITY.md](.github/SECURITY.md).

## License

Released under the MIT License, see [LICENSE](LICENSE): Copyright (c) 2026 [Byteworks GmbH](https://byteworks.ch).
