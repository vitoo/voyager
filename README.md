# Voyager (fork) – Laravel 11 to 13 with security fixes

`vitoo/voyager` is a maintained fork of [Voyager](https://github.com/thedevdojo/voyager) 1.8.0
(`tcg/voyager`), the BREAD admin panel for Laravel. It is a drop-in replacement: the namespace
(`TCG\Voyager`), the routes, the views and the database schema are unchanged.

Upstream has not published a release since October 2024 and has no fix for the vulnerabilities listed
below. This fork exists to keep Voyager usable on current Laravel versions.

## What changed compared to upstream 1.8.0

### Compatibility

- Laravel 11, 12 and 13 (`illuminate/support` `11.*|^12.0|^13.0`), PHP 8.2 to 8.4.
- The `Image` alias no longer collides with the `Image` facade added in Laravel 13: image handling
  uses its own Intervention manager (`app('voyager.image')`) instead of the `Intervention\Image\Facades\Image` facade, and the Intervention service provider is no longer registered.
- `voyager:make:model` is declared with a `$signature` (Laravel 13 builds `make:model` from its signature, so the
  command name and the `--softdelete` option were ignored).
- `role_id` migration: explicit `->nullable()` (`change()` no longer keeps column modifiers since Laravel 11).
- Test suite repaired for PHPUnit 12 and Laravel 13.

### Security

| Advisory | Issue | Status in this fork |
|---|---|---|
| CVE-2025-32931 | Argument injection through Compass (`php artisan` command run from the admin) | **Fixed**: Compass only runs commands listed in `voyager.compass_allowed_commands` (empty by default), arguments are restricted to a safe character set. |
| CVE-2024-55415 | Path traversal in Compass (log files) | **Fixed**: log names must be base64 of a bare `*.log` file name inside `storage/logs`; absolute paths and `..` are refused (404). |
| CVE-2024-55417 | File type check bypass on `/admin/media/upload` (web shell upload) | **Fixed**: executable and active-content extensions (`php*`, `phtml`, `phar`, `htaccess`, `html`, `svg`, `js`, …) are refused on any part of the file name, `..`, backslashes and control characters are refused in the upload path and file name. |
| CVE-2024-55416 | Reflected XSS in Compass | **Mitigated, not specifically patched**: the exact injection point was not identified. Compass views escape their output, Compass no longer runs commands, and forged input is rejected. |

Compass is still disabled outside the `local` environment unless `voyager.compass_in_production` is `true`.
Keep it disabled in production.

Regression tests for these fixes are in `tests/SecurityFixesTest.php`.

### Removed code and bug fixes

- **Database Manager removed** (create, edit and drop tables from the admin): it depended on Doctrine DBAL, which is no
  longer part of Laravel, and could not run. The Doctrine-based `Database/*` classes (`DatabaseUpdater`, column types,
  platforms, `Table`, `Column`, `Index`, `ForeignKey`), the `TableAdded/Updated/Deleted` events, its views and its menu entry
  are gone. Manage the schema with migrations. `voyager.database.show` (columns of a table, used by the BREAD builder) is kept.
- `SchemaManager::describeTable()` returns columns keyed by name with `null` as `YES`/`NO` and `key` as `PRI`/`UNI`/`IND`
  (the BREAD builder expected this format; the previous code returned a numbered list and an inverted `null`).
- BREAD builder: `store` and `update` failures are now caught (the `Exception` import was missing, so they ended as a 500).
- `voyager-assets` returns a 404 instead of an undefined-variable error when no Flysystem path normalizer is found.
- `hasPermissionOrFail()` no longer passes `null` as challenge to `UnauthorizedHttpException` (a `TypeError` with recent Symfony versions).
- Media upload: `exists()` no longer receives an unused second argument, `{random:N}` file names cast `N` to an integer.
- Static analysis improved: PHPStan level 5 with Larastan went from 325 errors to 0 new ones. Dead code and real bugs were fixed,
  and the 127 remaining findings (mostly Eloquent magic properties and relations, legacy Translatable code) are recorded in
  `phpstan-baseline.neon` so that any new error fails the CI.

Upstream commits `d719fe02` (relation sorting) and the dependency updates of branch 1.8 are not merged.

## Installation

```bash
composer require vitoo/voyager
```

The package declares `replace: tcg/voyager`, so packages that depend on `tcg/voyager` keep working.
To migrate an existing project, replace `tcg/voyager` with `vitoo/voyager` in `composer.json` and run
`composer update vitoo/voyager`.

Add your database credentials and `APP_URL` to `.env`, then run the installer:

```bash
php artisan voyager:install              # without dummy data
php artisan voyager:install --with-dummy # with 1 admin account (if no user exists), pages, posts, categories and settings
```

With dummy data, the admin account is `admin@admin.com` / `password` (only created when there is no user yet).
Change it immediately outside local development.

To give admin rights to an existing user, or to create one:

```bash
php artisan voyager:admin your@email.com
php artisan voyager:admin your@email.com --create
```

Then visit `/admin`.

## Configuration added by this fork

```php
// config/voyager.php

// Compass is available outside the local environment only when this is true.
'compass_in_production' => false,

// Artisan commands that can be run from the Compass "Commands" tab (exact names). Empty: nothing runs.
'compass_allowed_commands' => [],
```

## Tests

```bash
composer install
./vendor/bin/phpunit
```

Test coverage was raised from about 49 % to 75 % of the lines (212 tests, up from 164), with new tests on the media manager,
BREAD CRUD (browse, search, sort, store, update, delete, mass actions, ordering, relations), image content types,
the `DataType` model and the security fixes.

```bash
./vendor/bin/phpstan analyse --memory-limit=2G   # static analysis, level 5
```

Continuous integration runs the suite on PHP 8.2 to 8.4 with Laravel 11, 12 and 13, plus PHPStan and a coverage report.

## Usage documentation

Usage is unchanged from upstream, see the [`docs`](docs) folder and the
[upstream documentation](https://voyager-docs.devdojo.com/).

## Credits and license

Voyager was created by [The Control Group](https://www.thecontrolgroup.com) and is maintained upstream
by [DevDojo](https://github.com/thedevdojo/voyager). This fork keeps the original MIT license
([`license`](license)); all credit for the original work goes to the upstream authors and contributors.
