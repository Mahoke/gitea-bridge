<?php

declare(strict_types=1);

namespace Mahoke\LaravelGitea\Tests;

use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class ConfigurationTest extends TestCase
{
    public function test_discovered_package_publishes_and_retains_configuration_across_cache_changes(): void
    {
        $files = new Filesystem;
        $base = sys_get_temp_dir().DIRECTORY_SEPARATOR.'laravel-gitea-'.bin2hex(random_bytes(8));
        self::assertTrue($files->makeDirectory($base.'/bootstrap/cache', 0700, true));

        try {
            $files->put($base.'/bootstrap/app.php', <<<'PHP'
                <?php
                return \Illuminate\Foundation\Application::configure(dirname(__DIR__))->create();
                PHP);
            $package = json_decode($files->get(dirname(__DIR__).'/composer.json'), true, flags: JSON_THROW_ON_ERROR);
            $files->makeDirectory($base.'/vendor/composer', 0700, true);
            $files->put($base.'/vendor/composer/installed.json', json_encode([
                'packages' => [['name' => $package['name'], 'extra' => $package['extra'] ?? []]],
            ], JSON_THROW_ON_ERROR));
            $files->put($base.'/.env', <<<'ENV'
                GITEA_CONNECTION=secondary
                GITEA_URL=https://main.example/gitea
                GITEA_TOKEN=main-fixture-token
                GITEA_SECONDARY_URL=https://secondary.example/nested/git
                GITEA_SECONDARY_TOKEN=secondary-fixture-token
                ENV);

            $this->runApp($base, 'vendor:publish');
            self::assertFileEquals(dirname(__DIR__).'/config/gitea.php', $base.'/config/gitea.php');
            $expected = [
                'cached' => false,
                'sameDefaultClient' => true,
                'requests' => [
                    ['url' => 'https://secondary.example/nested/git/api/v1/repos/owner/repo', 'authorization' => 'token secondary-fixture-token'],
                    ['url' => 'https://main.example/gitea/api/v1/repos/owner/repo', 'authorization' => 'token main-fixture-token'],
                ],
            ];
            self::assertSame($expected, json_decode($this->runApp($base, 'probe'), true, flags: JSON_THROW_ON_ERROR));

            $this->runApp($base, 'config:cache');
            $files->put($base.'/.env', <<<'ENV'
                GITEA_CONNECTION=main
                GITEA_URL=https://rotated.example/git
                GITEA_TOKEN=rotated-fixture-token
                ENV);
            $expected['cached'] = true;
            self::assertSame($expected, json_decode($this->runApp($base, 'probe'), true, flags: JSON_THROW_ON_ERROR));

            $this->runApp($base, 'config:clear');
            $uncached = json_decode($this->runApp($base, 'probe'), true, flags: JSON_THROW_ON_ERROR);
            self::assertFalse($uncached['cached']);
            self::assertTrue($uncached['sameDefaultClient']);
            self::assertSame([
                'url' => 'https://rotated.example/git/api/v1/repos/owner/repo',
                'authorization' => 'token rotated-fixture-token',
            ], $uncached['requests'][0]);
        } finally {
            $files->deleteDirectory($base);
        }
    }

    private function runApp(string $base, string $command): string
    {
        $process = new Process([PHP_BINARY, __DIR__.'/Fixtures/configuration-probe.php', $base, $command], $base, [
            'APP_ENV' => false,
            'APP_CONFIG_CACHE' => false,
            'APP_SERVICES_CACHE' => false,
            'APP_PACKAGES_CACHE' => false,
            'APP_ROUTES_CACHE' => false,
            'APP_EVENTS_CACHE' => false,
            'COMPOSER_VENDOR_DIR' => false,
            'GITEA_CONNECTION' => false,
            'GITEA_URL' => false,
            'GITEA_TOKEN' => false,
            'GITEA_SECONDARY_URL' => false,
            'GITEA_SECONDARY_TOKEN' => false,
            'XDEBUG_MODE' => 'off',
        ]);

        return $process->mustRun()->getOutput();
    }
}
