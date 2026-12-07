<?php

declare(strict_types=1);

/*
 * This file is part of the TYPO3 CMS project.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with TYPO3 source code.
 *
 * The TYPO3 project - inspiring people to share!
 */

namespace Causal\Cloudflare\Tests\Functional;

use Causal\Cloudflare\Backend\ToolbarItems\CloudflareToolbarItem;
use Causal\Cloudflare\EventListener\ClearCacheEventListener;
use Causal\Cloudflare\Services\CloudflareService;
use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Backend\Backend\Event\ModifyClearCacheActionsEvent;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Functional test cases checking the wiring of the extension within TYPO3.
 */
class ExtensionWiringTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['causal/cloudflare'];

    protected array $configurationToUseInTestInstance = [
        'EXTENSIONS' => [
            'cloudflare' => [
                'useBearerAuthentication' => '1',
                'apiKey' => 'secret-token',
                'domains_count' => '1',
                'domains_0' => 'zone1|example.com',
            ],
        ],
    ];

    #[Test]
    public function serviceReadsTheExtensionConfiguration(): void
    {
        $configuration = $this->get(CloudflareService::class)->getConfiguration();

        self::assertSame('secret-token', $configuration['apiKey']);
        self::assertSame('zone1|example.com', $configuration['domains_0']);
    }

    #[Test]
    public function servicesCanBeAutowired(): void
    {
        self::assertInstanceOf(ClearCacheEventListener::class, $this->get(ClearCacheEventListener::class));
        self::assertInstanceOf(CloudflareToolbarItem::class, $this->get(CloudflareToolbarItem::class));
    }

    #[Test]
    public function cacheActionIsContributedToTheBackendCacheMenu(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/backend_user.csv');
        $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($GLOBALS['BE_USER']);
        $GLOBALS['TYPO3_REQUEST'] = (new ServerRequest('https://example.com/typo3/'))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);

        /** @var ModifyClearCacheActionsEvent $event */
        $event = $this->get(EventDispatcherInterface::class)
            ->dispatch(new ModifyClearCacheActionsEvent([['id' => 'pages'], ['id' => 'all']], ['pages', 'all']));

        self::assertSame(['pages', 'cloudflare', 'all'], $event->getCacheActionIdentifiers());
    }
}
