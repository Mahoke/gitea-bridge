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
