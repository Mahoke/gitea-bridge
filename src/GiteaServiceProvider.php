<?php

declare(strict_types=1);

/*
 * This file is part of the Laravel Gitea library.
 *
 * (c) Graham Campbell <hello@gjcampbell.co.uk>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Mahoke\LaravelGitea;

use Gitea\Client;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Psr7\HttpFactory;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\ServiceProvider;
use Mahoke\LaravelGitea\HttpClient\BuilderFactory;
use Psr\Http\Client\ClientInterface;

class GiteaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/gitea.php', 'gitea');
        $this->app->singleton('gitea.httpclientfactory', function (Container $app): BuilderFactory {
            $factory = new HttpFactory();
            $transport = $app->bound(ClientInterface::class) ? $app->make(ClientInterface::class)
                : new GuzzleClient(['connect_timeout' => 10, 'timeout' => 30]);
            return new BuilderFactory($transport, $factory, $factory, $factory);
        });
        $this->app->alias('gitea.httpclientfactory', BuilderFactory::class);
        $this->app->singleton('gitea.factory', fn (Container $app): GiteaFactory => new GiteaFactory($app->make(BuilderFactory::class)));
        $this->app->alias('gitea.factory', GiteaFactory::class);
        $this->app->singleton('gitea', fn (Container $app): GiteaManager => new GiteaManager($app->make('config'), $app->make(GiteaFactory::class)));
        $this->app->alias('gitea', GiteaManager::class);
        // Resolve dynamically so changing the manager's default affects future DI resolutions.
        $this->app->bind('gitea.connection', fn (Container $app): Client => $app->make('gitea')->connection());
        $this->app->alias('gitea.connection', Client::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/gitea.php' => config_path('gitea.php')], 'gitea-config');
        }
    }

    /** @return list<string> */
    public function provides(): array
    {
        return ['gitea.httpclientfactory', 'gitea.factory', 'gitea', 'gitea.connection'];
    }
}
