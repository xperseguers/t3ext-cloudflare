<?php

declare(strict_types=1);

/*
 * This file is part of the TYPO3 CMS project.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 3
 * of the License, or any later version.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 *
 * The TYPO3 project - inspiring people to share!
 */

use TYPO3\CMS\Core\Imaging\IconProvider\SvgIconProvider;
use TYPO3\CMS\Core\Information\Typo3Version;

$typo3Version = (new Typo3Version())->getMajorVersion();
switch (true) {
    case $typo3Version === 12:
        $moduleIcon = 'EXT:cloudflare/Resources/Public/Icons/module-cloudflare-v12.svg';
        break;
    case $typo3Version === 13:
        $moduleIcon = 'EXT:cloudflare/Resources/Public/Icons/module-cloudflare-v13.svg';
        break;
    default:
        $moduleIcon = 'EXT:cloudflare/Resources/Public/Icons/module-cloudflare.svg';
        break;
}

return [
    'cloudflare-direct' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:cloudflare/Resources/Public/Icons/direct.svg',
    ],
    'cloudflare-offline' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:cloudflare/Resources/Public/Icons/offline.svg',
    ],
    'cloudflare-online' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:cloudflare/Resources/Public/Icons/online.svg',
    ],
    'cloudflare-module' => [
        'provider' => SvgIconProvider::class,
        'source' => $moduleIcon,
    ],
    'module-cloudflare-analytics' => [
        'provider' => SvgIconProvider::class,
        'source' => $typo3Version >= 14
            ? 'EXT:cloudflare/Resources/Public/Icons/module-analytics.svg'
            : 'EXT:cloudflare/Resources/Public/Icons/module-analytics-v13.svg',
    ],
];
