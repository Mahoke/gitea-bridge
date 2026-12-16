# Gitea for Laravel

Use the Gitea REST API in Laravel with a facade, dependency injection, and named
connections for multiple Gitea instances or accounts.

This package integrates the [Gitea PHP API Client](https://github.com/Mahoke/php-gitea-api)
with Laravel's service container and configuration. Every connection provides the
full client API, including repositories, issues, pull requests, Actions,
organizations, and packages.

## Requirements

- PHP 8.3 or later.
- Laravel 13.
- Access to a Gitea instance.

Guzzle is included. Available endpoints depend on your Gitea version, enabled
features, and account permissions. See the
[client's API coverage](https://github.com/Mahoke/php-gitea-api#api-coverage)
for compatibility details and resource references.

## Installation

Install the package with Composer:

```sh
composer require mahoke/laravel-gitea
```

Laravel package discovery registers the service provider and `Gitea` facade
automatically.

## Configuration

Set your installation URL and access token in `.env`:

```dotenv
GITEA_URL=https://gitea.example.com
GITEA_TOKEN=your-access-token
```

Use the installation URL, including any subpath, without `/api/v1`. An empty token
allows anonymous requests where the server permits them.

To customize connections, publish the configuration:

```sh
php artisan vendor:publish --tag=gitea-config
```

This creates `config/gitea.php`. The default connection is `main`; set
`GITEA_CONNECTION` to select another configured connection.

## Usage

### Facade

```php
use Mahoke\LaravelGitea\Facades\Gitea;

$repository = Gitea::repositories()->show('acme', 'website');
$issues = Gitea::issues()->all('acme', 'website', ['state' => 'open']);

$issue = Gitea::issues()->create('acme', 'website', [
    'title' => 'Update the installation guide',
    'body' => 'Include an example for self-hosted instances.',
]);
```

Facade calls use the default connection. Methods, parameters, response data, and
exceptions are those of the standalone client. See its
[usage guide](https://github.com/Mahoke/php-gitea-api#usage) and
[resource reference](https://github.com/Mahoke/php-gitea-api#api-coverage)
for working with files, Actions, and other resources.

### Dependency injection

Type-hint `Gitea\Client` to receive the default connection:

```php
namespace App\Services;

use Gitea\Client;

class RepositoryService
{
    public function __construct(private readonly Client $gitea)
    {
    }

    public function find(string $owner, string $repository): array
    {
        return $this->gitea->repositories()->show($owner, $repository);
    }
}
```

### Multiple connections

The published configuration includes `main` and `secondary` connections:

```php
return [
    'default' => env('GITEA_CONNECTION', 'main'),
    'connections' => [
        'main' => [
            'url' => env('GITEA_URL', 'https://gitea.com'),
            'token' => env('GITEA_TOKEN'),
        ],
        'secondary' => [
            'url' => env('GITEA_SECONDARY_URL', 'https://gitea.com'),
            'token' => env('GITEA_SECONDARY_TOKEN'),
        ],
    ],
];
```

Add more entries as needed. Select a connection by name:

```php
use Mahoke\LaravelGitea\Facades\Gitea;

$client = Gitea::connection('secondary');
$repository = $client->repositories()->show('acme', 'website');
```

Connections are cached by name, each with its own URL, credentials, and response
history. Selecting a named connection does not change the default.

To change the default or refresh a connection after updating its configuration,
use the manager:

```php
use Mahoke\LaravelGitea\GiteaManager;

$manager = app(GiteaManager::class);
$manager->setDefaultConnection('secondary');
$manager->reconnect('main');
```

Changing the default affects future client resolutions. Clients already injected
into services keep their existing connection.

### Pagination

Use the standalone client's `ResultPager` with the selected connection:

```php
use Gitea\ResultPager;
use Mahoke\LaravelGitea\Facades\Gitea;

$client = Gitea::connection();
$pager = new ResultPager($client, 50);

foreach ($pager->fetchAllLazy($client->issues(), 'all', [
    'acme', 'website', ['state' => 'open'],
]) as $issue) {
    // Process each issue as pages are fetched.
}
```

Use `fetchAll()` to collect all items in an array instead. For individual pages,
pass `page` and `limit` directly to the resource method.

### Custom HTTP transport

To use your own PSR-18 transport, bind `Psr\Http\Client\ClientInterface` in the
container before the Gitea builder factory is resolved. For further customization,
replace `Mahoke\LaravelGitea\HttpClient\BuilderFactory`.

## Contributing

Bug reports and pull requests are welcome. Read the
[contributing guide](.github/CONTRIBUTING.md) and
[security policy](.github/SECURITY.md) before submitting a report. API endpoint
implementations belong in the standalone client.

```sh
composer install
composer validate --strict
composer check
```

The checks run PHPUnit with Orchestra Testbench, Laravel Pint, and PHPStan.
Use PHP 8.3–8.5 for the full check and `composer fix` to apply formatting. Tests
use a mock HTTP transport, so no Gitea instance or token is needed.
With Xdebug installed, `composer coverage` checks line, branch, and path coverage.
See [CHANGELOG.md](CHANGELOG.md) for release history.

## Credits and license

This integration is adapted from Graham Campbell's
[Laravel GitLab](https://github.com/GrahamCampbell/Laravel-GitLab), with thanks to
its contributors. It builds on upstream version 8.1.1 and preserves the upstream
copyright notices.

Gitea API access is provided by the
[Gitea PHP API Client](https://github.com/Mahoke/php-gitea-api), itself adapted
from the work of Matt Humphrey, Graham Campbell, and the contributors to
[GitLabPHP/Client](https://github.com/GitLabPHP/Client).

Released under the [MIT license](LICENSE).
