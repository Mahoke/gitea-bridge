<?php

declare(strict_types=1);

use Gitea\Client;
use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Contracts\Console\Kernel;
use Psr\Http\Client\ClientInterface;

require dirname(__DIR__, 2).'/vendor/autoload.php';

[, $base, $command] = $argv;
$app = require $base.'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
if ($command !== 'probe') {
    $options = $command === 'vendor:publish' ? ['--tag' => 'gitea-config'] : [];
    $status = $kernel->call($command, $options);
    echo $kernel->output();
    exit($status);
}

$kernel->bootstrap();
$history = [];
$response = new Response(200, ['Content-Type' => 'application/json'], '{"id":7,"name":"fixture"}');
$stack = HandlerStack::create(new MockHandler([$response, $response]));
$stack->push(Middleware::history($history));
$app->instance(ClientInterface::class, new HttpClient(['handler' => $stack]));

$default = $app->make(Client::class);
$default->repositories()->show('owner', 'repo');
Gitea::connection('main')->repositories()->show('owner', 'repo');

echo json_encode([
    'cached' => $app->configurationIsCached(),
    'sameDefaultClient' => $default === Gitea::connection(),
    'requests' => array_map(static fn (array $transfer): array => [
        'url' => (string) $transfer['request']->getUri(),
        'authorization' => $transfer['request']->getHeaderLine('Authorization'),
    ], $history),
], JSON_THROW_ON_ERROR);
