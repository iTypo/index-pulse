<?php
declare(strict_types=1);

use RS\IndexPulse\Middleware\KeyMiddleware;

return [
    'frontend' => [
        'itypo/index-pulse/key' => [
            'target' => KeyMiddleware::class,
            'after' => ['typo3/cms-frontend/site'],
            'before' => ['typo3/cms-frontend/page-resolver'],
        ],
    ],
];
