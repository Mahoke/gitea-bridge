# Changelog

## [1.0.2] - 2026-12-16

- Rename the repository and Composer package to `mahoke/laravel-gitea`.
- Remove the Laravel version from the package description.
- Use Laravel Pint for formatting and exclude development files from Composer distributions.
- Configure daily dependency checks and group minor and patch updates.

## [1.0.0] - 2026-12-06

- First stable release of the Laravel integration.
- Publish as `mahoke/gitea-bridge`, with the title "Gitea for Laravel".
- Require version 1.x of the Gitea PHP API client.
- Document Composer installation, configuration, dependency injection, and named connections.
- Remove private repository configuration and deploy-key requirements from CI.

## [0.1.0]

- Initial Laravel 13 bridge for the standalone Gitea client on PHP 8.3–8.6.
- Support package discovery, dependency injection, facade access, and default and named connections.
- Run PHPUnit, PHP CS Fixer and PHPStan in GitHub Actions.
