<?php

declare(strict_types=1);

use Causal\Cloudflare\Controller\DashboardController;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/** @var array $config */
$config = GeneralUtility::makeInstance(ExtensionConfiguration::class)->get('cloudflare');
$enableAnalyticsModule = (bool)($config['enableAnalyticsModule'] ?? true);

if (!$enableAnalyticsModule) {
    return [];
}

// The "Admin Tools" section is identified by "tools" up to TYPO3 v13 and by "admin" since TYPO3 v14
$beforeSection = (new Typo3Version())->getMajorVersion() >= 14 ? 'admin' : 'tools';

return [
    // Module section "Cloudflare" before "Admin Tools" ("Administration" since TYPO3 v14)
    'txcloudflare' => [
        'labels' => 'LLL:EXT:cloudflare/Resources/Private/Language/locallang_mod_cloudflare.xlf',
        'iconIdentifier' => 'cloudflare-module',
        'navigationComponent' => '',
        'position' => [
            'before' => $beforeSection,
        ],
        'access' => 'user',
    ],
    'txcloudflare_analytics' => [
        'parent' => 'txcloudflare',
        'access' => 'user',
        'path' => '/module/txcloudflare/analytics',
        'iconIdentifier' => 'module-cloudflare-analytics',
        'labels' => 'LLL:EXT:cloudflare/Resources/Private/Language/locallang_mod_analytics.xlf',
        'extensionName' => 'Cloudflare',
        'controllerActions' => [
            DashboardController::class => ['analytics', 'ajaxAnalytics'],
        ],
    ],
];
