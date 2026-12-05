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
use Mahoke\LaravelGitea\HttpClient\BuilderFactory;

class GiteaFactory
{
    public function __construct(private readonly BuilderFactory $builder)
    {
    }

    /** @param array<array-key, mixed> $config */
    public function make(array $config): Client
    {
        $config += ['url' => null, 'token' => null];
        $url = $config['url'];
        $url = match (true) {
            !is_string($url), $url === '' => throw new \InvalidArgumentException('A Gitea connection requires an installation URL.'),
            default => $url,
        };

        $client = new Client($this->builder->make());
        $client->setUrl($url);

        $token = $config['token'];
        if (\in_array($token, [null, ''], true)) {
            return $client;
        }
        if (!is_string($token)) {
            throw new \InvalidArgumentException('A Gitea token must be a string or null.');
        }

        $client->authenticate($token);

        return $client;
    }
}
