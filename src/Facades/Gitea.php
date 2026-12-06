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

namespace Mahoke\LaravelGitea\Facades;

use Illuminate\Support\Facades\Facade;
use Mahoke\LaravelGitea\GiteaManager;

/**
 * @method static \Gitea\Client connection(?string $name = null)
 * @method static \Gitea\Api\Actions actions()
 * @method static \Gitea\Api\Repositories repositories()
 *
 * @see GiteaManager
 */
class Gitea extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'gitea';
    }
}
