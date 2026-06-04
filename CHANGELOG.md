# Changelog

All notable changes to this project will be documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.0.0/) and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

---

## [1.0.0] – 2024-06-01

Initial stable release by LadeDevs, forked and refactored from `ahilmurugesan/socialite-apple-helper`.

### Added
- PHP 8.3 named arguments, typed properties, and return types throughout.
- `LadeDevs\Apple` namespace.
- `src/` PSR-4 layout.
- `tests/` with Orchestra Testbench base `TestCase` and feature tests for the Artisan command.
- `phpunit.xml` configuration.
- GitHub Actions CI workflow (`.github/workflows/tests.yml`).
- `prefer-stable: true` and `minimum-stability: stable` in `composer.json`.
- Support for `lcobucci/jwt` ^4.1 and ^5.0.
- `AppleHelperServiceProvider::registerScheduler()` wires the scheduled task via `callAfterResolving(Schedule::class)` — no longer requires extending `App\Console\Kernel`.
- Guard clauses in `registerScheduler()` so missing config keys are handled gracefully.
- `buildJwt()` extracted as a dedicated method for testability.
- `require|numeric|min:1|max:180` validation on `refresh_token_interval_days`.
- `preg_quote()` used in env-file regex to prevent injection from special-character key names.
- `file_get_contents` return-value check; clear error message on unreadable `.env`.

### Removed
- `firebase/php-jwt` dependency (was listed but never used).
- `Console/Kernel.php` (scheduling moved into the service provider).
- Dead helper methods `getKeyValue()` and `isValidKey()` that referenced a non-existent command argument.
- `fopen / fwrite / fclose` pattern replaced with `file_put_contents`.
