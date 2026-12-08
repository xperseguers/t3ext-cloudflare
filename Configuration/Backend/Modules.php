<?php

declare(strict_types=1);

use Causal\Cloudflare\Controller\DashboardController;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/** @var array $config */
$config = GeneralUtility::makeInstance(ExtensionConfiguration::class)->get('cloudflare');
$enableAnalyticsModule = (bool)($config['enableAnalyticsModule'] ?? true);

if (!$enableAnalyticsModule) {
    return [];
}

return [
    // Module section "Cloudflare" before "Admin Tools"
    'txcloudflare' => [
        'labels' => 'LLL:EXT:cloudflare/Resources/Private/Language/locallang_mod_cloudflare.xlf',
        'iconIdentifier' => 'cloudflare-module',
        'navigationComponent' => '',
        'position' => ['before' => 'tools'],
        'access' => 'user,group',
    ],
    'txcloudflare_analytics' => [
        'parent' => 'txcloudflare',
        'access' => 'user,group',
        'path' => '/module/txcloudflare/analytics',
        'iconIdentifier' => 'module-cloudflare-analytics',
        'labels' => 'LLL:EXT:cloudflare/Resources/Private/Language/locallang_mod_analytics.xlf',
        'extensionName' => 'Cloudflare',
        'controllerActions' => [
            DashboardController::class => ['analytics', 'ajaxAnalytics'],
        ],
    ],
];
