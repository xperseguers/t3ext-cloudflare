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
 * LICENSE.txt file that was distributed with TYPO3 source code.
 *
 * The TYPO3 project - inspiring people to share!
 */

namespace Causal\Cloudflare\Tests\Unit\EventListener;

use Causal\Cloudflare\EventListener\ClearCacheEventListener;
use Causal\Cloudflare\Tests\Unit\Services\CloudflareServiceDouble;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Backend\Event\ModifyClearCacheActionsEvent;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Unit test cases for class \Causal\Cloudflare\EventListener\ClearCacheEventListener.
 */
class ClearCacheEventListenerTest extends UnitTestCase
{
    protected bool $resetSingletonInstances = true;

    #[Test]
    public function actionIsInsertedBeforeTheOneClearingAllCaches(): void
    {
        $event = $this->createEvent(['pages', 'all', 'system']);

        $this->invoke($event, $this->createBackendUser(true), ['apiKey' => 'key', 'domains_count' => 1, 'domains_0' => 'z|a.example.com']);

        self::assertSame(['pages', 'cloudflare', 'all', 'system'], $event->getCacheActionIdentifiers());
        self::assertSame('cloudflare', $event->getCacheActions()[1]['id']);
        self::assertSame('success', $event->getCacheActions()[1]['severity']);
    }

    #[Test]
    public function actionIsAppendedWhenThereIsNoActionToClearAllCaches(): void
    {
        $event = $this->createEvent(['pages']);

        $this->invoke($event, $this->createBackendUser(true), ['apiKey' => 'key', 'domains_count' => 1, 'domains_0' => 'z|a.example.com']);

        self::assertSame(['pages', 'cloudflare'], $event->getCacheActionIdentifiers());
    }

    #[Test]
    public function actionTargetsTheAjaxRouteWithTheKeyExpectedByTheTypo3Version(): void
    {
        $event = $this->createEvent(['all']);

        $this->invoke($event, $this->createBackendUser(true), ['apiKey' => 'key', 'domains_count' => 1, 'domains_0' => 'z|a.example.com']);

        $action = $event->getCacheActions()[0];
        $key = (new Typo3Version())->getMajorVersion() >= 14 ? 'endpoint' : 'href';
        self::assertSame('/typo3/ajax/cloudflare/purge', $action[$key]);
    }

    #[Test]
    public function editorsMayBeGrantedThePermission(): void
    {
        $configuration = ['apiKey' => 'key', 'domains_count' => 1, 'domains_0' => 'z|a.example.com'];

        $denied = $this->createEvent(['all']);
        $this->invoke($denied, $this->createBackendUser(false, []), $configuration);
        self::assertSame(['all'], $denied->getCacheActionIdentifiers());

        $granted = $this->createEvent(['all']);
        $this->invoke($granted, $this->createBackendUser(false, ['options.' => ['clearCache.' => ['cloudflare' => 1]]]), $configuration);
        self::assertSame(['cloudflare', 'all'], $granted->getCacheActionIdentifiers());
    }

    #[Test]
    public function nothingIsAddedWithoutApiKeyOrDomains(): void
    {
        $withoutKey = $this->createEvent(['all']);
        $this->invoke($withoutKey, $this->createBackendUser(true), ['apiKey' => '', 'domains_count' => 1, 'domains_0' => 'z|a.example.com']);
        self::assertSame(['all'], $withoutKey->getCacheActionIdentifiers());

        $withoutDomains = $this->createEvent(['all']);
        $this->invoke($withoutDomains, $this->createBackendUser(true), ['apiKey' => 'key', 'domains_count' => 0]);
        self::assertSame(['all'], $withoutDomains->getCacheActionIdentifiers());
    }

    /**
     * @param list<string> $identifiers
     */
    private function createEvent(array $identifiers): ModifyClearCacheActionsEvent
    {
        $actions = array_map(static fn(string $identifier): array => ['id' => $identifier], $identifiers);

        return new ModifyClearCacheActionsEvent($actions, $identifiers);
    }

    /**
     * @param array<string, mixed> $configuration
     */
    private function invoke(ModifyClearCacheActionsEvent $event, BackendUserAuthentication $backendUser, array $configuration): void
    {
        $service = new CloudflareServiceDouble();
        $service->configure($configuration);

        $uriBuilder = self::createStub(UriBuilder::class);
        $uriBuilder->method('buildUriFromRoute')->willReturn(new Uri('/typo3/ajax/cloudflare/purge'));
        GeneralUtility::setSingletonInstance(UriBuilder::class, $uriBuilder);

        $GLOBALS['BE_USER'] = $backendUser;

        (new ClearCacheEventListener($service))($event);
    }

    /**
     * @param array<string, mixed> $tsConfig
     */
    private function createBackendUser(bool $isAdmin, array $tsConfig = []): BackendUserAuthentication
    {
        $backendUser = self::createStub(BackendUserAuthentication::class);
        $backendUser->method('isAdmin')->willReturn($isAdmin);
        $backendUser->method('getTSConfig')->willReturn($tsConfig);

        return $backendUser;
    }
}
