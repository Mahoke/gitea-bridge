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
use GrahamCampbell\Manager\AbstractManager;
use Illuminate\Contracts\Config\Repository;

/**
 * @method Client connection(?string $name = null)
 * @method \Gitea\Api\Actions actions()
 * @method \Gitea\Api\Repositories repositories()
 */
class GiteaManager extends AbstractManager
{
    public function __construct(Repository $config, protected readonly GiteaFactory $factory)
    {
        parent::__construct($config);
    }

    /** @param array<array-key, mixed> $config */
    protected function createConnection(array $config): Client
    {
        return $this->factory->make($config);
    }

    protected function getConfigName(): string
    {
        return 'gitea';
    }

    public function getFactory(): GiteaFactory
    {
        return $this->factory;
    }
}
