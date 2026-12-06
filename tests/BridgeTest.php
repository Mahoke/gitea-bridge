<?php

declare(strict_types=1);

namespace Mahoke\LaravelGitea\Tests;

use Gitea\Api\Settings;
use Gitea\Client;
use Gitea\Exception\ForbiddenException;
use Gitea\Exception\NotFoundException;
use Gitea\Exception\RuntimeException;
use Gitea\Exception\UnauthorizedException;
use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use Http\Client\Common\HttpMethodsClientInterface;
use Illuminate\Foundation\Application;
use Mahoke\LaravelGitea\Facades\Gitea;
use Mahoke\LaravelGitea\GiteaFactory;
use Mahoke\LaravelGitea\GiteaManager;
use Mahoke\LaravelGitea\GiteaServiceProvider;
use Mahoke\LaravelGitea\HttpClient\BuilderFactory;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Client\ClientInterface;

final class BridgeTest extends TestCase
{
    private array $history = [];

    private MockHandler $responses;

    protected function getPackageProviders($app): array
    {
        return [GiteaServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('gitea.default', 'main');
        $app['config']->set('gitea.connections', [
            'main' => ['url' => 'https://first.example/git', 'token' => 'first-fixture-token'],
            'secondary' => ['url' => 'https://second.example/nested/git', 'token' => 'second-fixture-token'],
        ]);
        $this->responses = new MockHandler(array_fill(0, 3, $this->response(['id' => 17, 'name' => 'fixture'])));
        $stack = HandlerStack::create($this->responses);
        $stack->push(Middleware::history($this->history));
        $app->instance(ClientInterface::class, new HttpClient(['handler' => $stack]));
    }

    private function response(array $body, int $status = 200): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], json_encode($body, JSON_THROW_ON_ERROR));
    }

    public function test_container_resolves_client_manager_and_factories(): void
    {
        self::assertInstanceOf(Client::class, $this->app->make(Client::class));
        self::assertSame($this->app->make('gitea'), $this->app->make(GiteaManager::class));
        self::assertSame($this->app->make('gitea.factory'), $this->app->make(GiteaFactory::class));
        self::assertSame($this->app->make(GiteaFactory::class), $this->app->make(GiteaManager::class)->getFactory());
        self::assertInstanceOf(BuilderFactory::class, $this->app->make(BuilderFactory::class));
        self::assertSame($this->app->make(Client::class), $this->app->make('gitea.connection'));
        self::assertSame($this->app->make(Client::class), Gitea::connection());
    }

    public function test_facade_forwards_default_resource_call(): void
    {
        self::assertSame(['id' => 17, 'name' => 'fixture'], Gitea::repositories()->show('owner', 'repo'));
        self::assertSame('https://first.example/git/api/v1/repos/owner/repo', (string) $this->history[0]['request']->getUri());
        self::assertSame('token first-fixture-token', $this->history[0]['request']->getHeaderLine('Authorization'));
    }

    public function test_facade_forwards_other_standalone_resources(): void
    {
        $settings = Gitea::settings();
        self::assertInstanceOf(Settings::class, $settings);
        $settings->api();
        self::assertSame('/git/api/v1/settings/api', $this->history[0]['request']->getUri()->getPath());
    }

    public function test_factory_resolves_with_default_transport_when_none_is_bound(): void
    {
        $this->app->forgetInstance(ClientInterface::class);
        self::assertFalse($this->app->bound(ClientInterface::class));

        $client = $this->app->make(Client::class);
        self::assertSame('https://first.example/git/api/v1', $client->getApiUrl());
        self::assertInstanceOf(HttpMethodsClientInterface::class, $client->getHttpClient());
    }

    public function test_switching_connections_keeps_hosts_and_credentials_isolated(): void
    {
        $manager = $this->app->make(GiteaManager::class);
        $first = $manager->connection('main');
        $second = Gitea::connection('secondary');
        self::assertNotSame($first, $second);
        $first->repositories()->show('owner', 'repo');
        $second->repositories()->show('owner', 'repo');
        $first->repositories()->show('owner', 'repo');
        self::assertSame($first, $manager->connection('main'));
        foreach ([['first.example', 'first-fixture-token'], ['second.example', 'second-fixture-token'], ['first.example', 'first-fixture-token']] as $index => [$host,$token]) {
            self::assertSame($host, $this->history[$index]['request']->getUri()->getHost());
            self::assertSame('token '.$token, $this->history[$index]['request']->getHeaderLine('Authorization'));
        }
        self::assertSame('/nested/git/api/v1/repos/owner/repo', $this->history[1]['request']->getUri()->getPath());
    }

    public function test_changing_default_updates_dependency_injection_and_facade(): void
    {
        $manager = $this->app->make(GiteaManager::class);
        $original = $this->app->make(Client::class);
        $manager->setDefaultConnection('secondary');
        $current = $this->app->make(Client::class);
        self::assertNotSame($original, $current);
        self::assertSame($current, Gitea::connection());
        $current->repositories()->show('owner', 'repo');
        self::assertSame('second.example', $this->history[0]['request']->getUri()->getHost());
    }

    public function test_reconnect_uses_updated_config_without_mutating_existing_clients(): void
    {
        $manager = $this->app->make(GiteaManager::class);
        $original = $this->app->make(Client::class);
        $secondary = Gitea::connection('secondary');
        $this->app['config']->set('gitea.connections.main', [
            'url' => 'https://moved.example/gitea',
            'token' => 'rotated-fixture-token',
        ]);
        self::assertSame($original, Gitea::connection());

        $replacement = $manager->reconnect('main');
        self::assertNotSame($original, $replacement);
        self::assertSame($replacement, $this->app->make(Client::class));
        self::assertSame($replacement, Gitea::connection());
        self::assertSame($secondary, Gitea::connection('secondary'));

        $original->repositories()->show('owner', 'repo');
        Gitea::repositories()->show('owner', 'repo');
        $secondary->repositories()->show('owner', 'repo');
        foreach ([
            ['https://first.example/git', 'first-fixture-token'],
            ['https://moved.example/gitea', 'rotated-fixture-token'],
            ['https://second.example/nested/git', 'second-fixture-token'],
        ] as $index => [$url, $token]) {
            $request = $this->history[$index]['request'];
            self::assertSame($url.'/api/v1/repos/owner/repo', (string) $request->getUri());
            self::assertSame('token '.$token, $request->getHeaderLine('Authorization'));
        }
    }

    public function test_disconnect_evicts_only_the_default_connection_and_defers_rebuilding_it(): void
    {
        $manager = $this->app->make(GiteaManager::class);
        $main = Gitea::connection('main');
        $secondary = Gitea::connection('secondary');
        $manager->setDefaultConnection('secondary');
        $manager->disconnect();

        self::assertSame(['main' => $main], $manager->getConnections());
        $this->app['config']->set('gitea.connections.secondary.url', 'https://new-secondary.example/git');
        $replacement = $this->app->make(Client::class);
        self::assertNotSame($secondary, $replacement);
        self::assertSame($replacement, Gitea::connection());
        self::assertSame($main, Gitea::connection('main'));
        self::assertSame('https://new-secondary.example/git/api/v1', $replacement->getApiUrl());
    }

    public function test_failed_refresh_can_recover_from_corrected_configuration(): void
    {
        $manager = $this->app->make(GiteaManager::class);
        $stale = Gitea::connection();
        $this->app['config']->set('gitea.connections.main.url', '');

        try {
            $manager->reconnect();
            self::fail('An invalid URL should prevent a replacement connection.');
        } catch (\InvalidArgumentException $exception) {
            self::assertSame('A Gitea connection requires an installation URL.', $exception->getMessage());
        }

        self::assertArrayNotHasKey('main', $manager->getConnections());
        $this->app['config']->set('gitea.connections.main.url', 'https://corrected.example/git');
        self::assertNotSame($stale, Gitea::connection());
        self::assertSame('https://corrected.example/git/api/v1', Gitea::connection()->getApiUrl());
    }

    public function test_injected_builder_factory_supplies_the_transport_used_by_the_facade(): void
    {
        $transport = $this->createMock(ClientInterface::class);
        $transport->expects($this->once())->method('sendRequest')->willReturnCallback(function ($request): Response {
            self::assertSame('GET', $request->getMethod());
            self::assertSame('https://second.example/nested/git/api/v1/repos/owner/repo', (string) $request->getUri());
            self::assertSame('token second-fixture-token', $request->getHeaderLine('Authorization'));

            return $this->response(['id' => 42, 'name' => 'custom-transport']);
        });
        $factory = new HttpFactory;
        $this->app->instance(BuilderFactory::class, new BuilderFactory($transport, $factory, $factory, $factory));

        $result = Gitea::connection('secondary')->repositories()->show('owner', 'repo');
        self::assertSame(['id' => 42, 'name' => 'custom-transport'], $result);
        self::assertSame([], $this->history);
    }

    public function test_workflow_investigation_keeps_each_job_outcome_on_the_selected_connection(): void
    {
        $jobs = [
            ['id' => 31, 'name' => 'deploy-staging', 'status' => 'completed', 'conclusion' => 'success'],
            ['id' => 32, 'name' => 'deploy-production', 'status' => 'completed', 'conclusion' => 'failure'],
        ];
        $this->responses->reset();
        $this->responses->append(
            $this->response(['total_count' => 1, 'workflow_runs' => [['id' => 12, 'head_branch' => 'release/production']]]),
            $this->response(['id' => 12, 'run_attempt' => 2, 'status' => 'completed', 'conclusion' => 'failure']),
            $this->response(['total_count' => 2, 'jobs' => $jobs]),
        );
        $actions = Gitea::connection('secondary')->actions();
        $page = $actions->runs('owner', 'repo', '.deploy-production.yml', ['branch' => 'release/production', 'page' => 1]);
        $run = $actions->run('owner', 'repo', $page['workflow_runs'][0]['id']);
        self::assertSame(2, $run['run_attempt']);
        self::assertSame('failure', $run['conclusion']);
        self::assertSame(['total_count' => 2, 'jobs' => $jobs], $actions->jobs('owner', 'repo', $run['id']));

        self::assertCount(3, $this->history);
        foreach ([
            '/actions/workflows/.deploy-production.yml/runs?branch=release%2Fproduction&page=1',
            '/actions/runs/12',
            '/actions/runs/12/jobs',
        ] as $index => $path) {
            $request = $this->history[$index]['request'];
            self::assertSame('https://second.example/nested/git/api/v1/repos/owner/repo'.$path, (string) $request->getUri());
            self::assertSame('token second-fixture-token', $request->getHeaderLine('Authorization'));
        }
        self::assertSame($this->app->make(Client::class), Gitea::connection('main'));
    }

    public static function requestErrors(): array
    {
        return [
            'unauthenticated' => [401, UnauthorizedException::class],
            'forbidden' => [403, ForbiddenException::class],
            'missing' => [404, NotFoundException::class],
        ];
    }

    #[DataProvider('requestErrors')]
    public function test_facade_preserves_client_errors_and_other_connections_remain_usable(int $status, string $exceptionClass): void
    {
        $this->responses->reset();
        $this->responses->append(
            $this->response(['message' => 'Fixture request rejected'], $status),
            $this->response(['id' => 17, 'name' => 'fixture']),
        );

        try {
            Gitea::repositories()->show('owner', 'repo');
            self::fail('The failed facade request should throw.');
        } catch (RuntimeException $exception) {
            self::assertInstanceOf($exceptionClass, $exception);
            self::assertSame($status, $exception->getCode());
            self::assertSame('Fixture request rejected', $exception->getMessage());
        }
        self::assertSame('fixture', Gitea::connection('secondary')->repositories()->show('owner', 'repo')['name']);
        self::assertCount(2, $this->history);
        self::assertSame('token first-fixture-token', $this->history[0]['request']->getHeaderLine('Authorization'));
        self::assertSame('token second-fixture-token', $this->history[1]['request']->getHeaderLine('Authorization'));
    }

    public static function anonymousOptions(): array
    {
        return [
            'no token' => [[]],
            'null token' => [['token' => null]],
            'empty token' => [['token' => '']],
        ];
    }

    #[DataProvider('anonymousOptions')]
    public function test_anonymous_connection_sends_no_authorization(array $options): void
    {
        $this->app['config']->set('gitea.connections.anonymous', ['url' => 'https://public.example'] + $options);
        Gitea::connection('anonymous')->repositories()->show('owner', 'repo');
        self::assertSame('public.example', $this->history[0]['request']->getUri()->getHost());
        self::assertSame('', $this->history[0]['request']->getHeaderLine('Authorization'));
    }

    public function test_missing_named_connection_fails_clearly(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Gitea::connection('missing');
    }

    public static function invalidUrls(): array
    {
        return [
            'missing' => [[]],
            'null' => [['url' => null]],
            'wrong type' => [['url' => 17]],
            'empty' => [['url' => '']],
        ];
    }

    #[DataProvider('invalidUrls')]
    public function test_invalid_url_configuration_fails_clearly(array $options): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('A Gitea connection requires an installation URL.');
        $this->app->make(GiteaFactory::class)->make($options);
    }

    public function test_invalid_token_configuration_fails_clearly(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('A Gitea token must be a string or null.');
        $this->app->make(GiteaFactory::class)->make(['url' => 'https://gitea.example', 'token' => false]);
    }

    public function test_config_can_be_published(): void
    {
        $paths = GiteaServiceProvider::pathsToPublish(GiteaServiceProvider::class, 'gitea-config');
        self::assertContains(config_path('gitea.php'), $paths);
    }

    public function test_provider_skips_publishing_outside_the_console(): void
    {
        $app = $this->createMock(Application::class);
        $app->expects($this->once())->method('runningInConsole')->willReturn(false);
        $provider = $this->getMockBuilder(GiteaServiceProvider::class)
            ->setConstructorArgs([$app])
            ->onlyMethods(['publishes'])
            ->getMock();
        $provider->expects($this->never())->method('publishes');

        $provider->boot();
    }

    public function test_provider_advertises_its_bindings(): void
    {
        $provider = $this->app->getProvider(GiteaServiceProvider::class);
        self::assertSame(['gitea.httpclientfactory', 'gitea.factory', 'gitea', 'gitea.connection'], $provider->provides());
        foreach ($provider->provides() as $binding) {
            self::assertTrue($this->app->bound($binding));
        }
    }
}
