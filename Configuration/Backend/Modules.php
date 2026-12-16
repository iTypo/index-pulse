<?php
declare(strict_types=1);

use RS\IndexPulse\Controller\DashboardController;

return [
    'site_indexpulse' => [
        'parent' => 'site',
        'access' => 'admin',
        'path' => '/module/site/index-pulse',
        'extensionName' => 'IndexPulse',
        'iconIdentifier' => 'module-index-pulse',
        'labels' => 'LLL:EXT:index_pulse/Resources/Private/Language/module.xlf',
        'routes' => ['_default' => ['target' => DashboardController::class . '::handle']],
    ],
];
