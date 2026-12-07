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

namespace Causal\Cloudflare\Tests\Unit\Hooks;

use Causal\Cloudflare\Hooks\TCEmain;
use Causal\Cloudflare\Services\CloudflareService;
use Causal\Cloudflare\Tests\Unit\Services\CloudflareServiceDouble;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Unit test cases for class \Causal\Cloudflare\Hooks\TCEmain.
 */
class TCEmainTest extends UnitTestCase
{
    protected bool $resetSingletonInstances = true;

    private CloudflareServiceDouble $service;

    protected function setUp(): void
    {
        parent::setUp();

        // The hook remembers what it already purged during a request
        foreach (['handledPageUids', 'handledTags'] as $property) {
            (new \ReflectionProperty(TCEmain::class, $property))->setValue(null, []);
        }

        $this->service = new CloudflareServiceDouble();
        GeneralUtility::setSingletonInstance(CloudflareService::class, $this->service);
    }

    #[Test]
    public function clearingAllCachesPurgesEverythingInEachConfiguredZone(): void
    {
        $this->configure(['domains_count' => 2, 'domains_0' => 'zone1|a.example.com', 'domains_1' => 'zone2|b.example.com']);

        $this->createSubject()->clear_cacheCmd(['cacheCmd' => 'all'], $this->createDataHandler());

        self::assertSame(
            ['/zones/zone1/purge_cache', '/zones/zone2/purge_cache'],
            array_map(static fn(array $request): string => substr($request['url'], strlen('https://api.cloudflare.com/client/v4')), $this->service->requests)
        );
        self::assertSame(['DELETE', 'DELETE'], array_column($this->service->requests, 'method'));
        self::assertSame([['purge_everything' => true], ['purge_everything' => true]], array_column($this->service->requests, 'data'));
    }

    #[Test]
    public function clearingPagesCachesPurgesEverythingAsWell(): void
    {
        $this->configure(['domains_count' => 1, 'domains_0' => 'zone1|a.example.com']);

        $this->createSubject()->clear_cacheCmd(['cacheCmd' => 'pages'], $this->createDataHandler());

        self::assertCount(1, $this->service->requests);
    }

    #[Test]
    public function invalidConfigurationDoesNotPreventClearingOtherCaches(): void
    {
        $this->configure(['apiKey' => '', 'domains_count' => 1, 'domains_0' => 'zone1|a.example.com']);

        $this->createSubject()->clear_cacheCmd(['cacheCmd' => 'all'], $this->createDataHandler());

        self::assertSame([], $this->service->requests);
    }

    #[Test]
    public function pageIsPurgedByCacheTagWhenEnabled(): void
    {
        $this->configure(['enablePurgeByTags' => 1]);
        $subject = $this->createSubject();

        $subject->clear_cacheCmd(['cacheCmd' => '42'], $this->createDataHandler());
        $subject->clear_cacheCmd(['cacheCmd' => '42'], $this->createDataHandler());

        self::assertSame(['pageId_42'], $subject->purgedTags);
        self::assertSame([], $subject->purgedUrls);
    }

    #[Test]
    public function pageIsPurgedByUrlWhenTagsAreNotUsed(): void
    {
        $this->configure(['enablePurgeSingleFile' => 1, 'enablePurgeByTags' => 0]);
        $subject = $this->createSubject();

        $subject->clear_cacheCmd(['cacheCmd' => '42'], $this->createDataHandler());
        $subject->clear_cacheCmd(['cacheCmd' => '42'], $this->createDataHandler());

        self::assertSame(['https://example.com/page-42'], $subject->purgedUrls);
        self::assertSame([], $subject->purgedTags);
    }

    #[Test]
    public function nothingIsPurgedForAPageWithoutUrl(): void
    {
        $this->configure(['enablePurgeSingleFile' => 1]);
        $subject = $this->createSubject();
        $subject->frontendUrl = null;

        $subject->clear_cacheCmd(['cacheCmd' => '42'], $this->createDataHandler());

        self::assertSame([], $subject->purgedUrls);
    }

    #[Test]
    public function recordUpdatesPurgeTheCorrespondingPage(): void
    {
        $this->configure(['enablePurgeByTags' => 1]);
        $subject = $this->createSubject();

        $subject->clear_cacheCmd(['table' => 'pages', 'uid' => 7], $this->createDataHandler());
        $subject->clear_cacheCmd(['table' => 'tt_content', 'uid' => 8], $this->createDataHandler());

        self::assertSame(['pageId_7'], $subject->purgedTags);
    }

    #[Test]
    public function explicitCacheTagIsPurgedOnlyOnceAndOnlyWhenEnabled(): void
    {
        $this->configure(['enablePurgeByTags' => 1]);
        $subject = $this->createSubject();

        $subject->clear_cacheCmd(['cacheCmd' => 'cachetag:news_1'], $this->createDataHandler());
        $subject->clear_cacheCmd(['cacheCmd' => 'cachetag:news_1'], $this->createDataHandler());

        self::assertSame(['news_1'], $subject->purgedTags);
    }

    #[Test]
    public function cloudflareCacheCannotBeClearedWithoutBackendUser(): void
    {
        $this->configure(['domains_count' => 1, 'domains_0' => 'zone1|a.example.com']);
        unset($GLOBALS['BE_USER']);

        $this->createSubject()->clearCache();

        self::assertSame([], $this->service->requests);
    }

    #[Test]
    public function administratorsCanClearTheCloudflareCache(): void
    {
        $this->configure(['domains_count' => 1, 'domains_0' => 'zone1|a.example.com']);
        $GLOBALS['BE_USER'] = $this->createBackendUser(true);

        $this->createSubject()->clearCache();

        self::assertCount(1, $this->service->requests);
    }

    #[Test]
    public function editorsNeedThePermissionToClearTheCloudflareCache(): void
    {
        $this->configure(['domains_count' => 1, 'domains_0' => 'zone1|a.example.com']);

        $GLOBALS['BE_USER'] = $this->createBackendUser(false, []);
        $this->createSubject()->clearCache();
        self::assertSame([], $this->service->requests);

        $GLOBALS['BE_USER'] = $this->createBackendUser(false, ['options.' => ['clearCache.' => ['cloudflare' => 1]]]);
        $this->createSubject()->clearCache();
        self::assertCount(1, $this->service->requests);
    }

    /**
     * @param array<string, mixed> $configuration
     */
    private function configure(array $configuration): void
    {
        $this->service->configure(array_merge(
            ['apiKey' => 'key', 'useBearerAuthentication' => 1, 'email' => '', 'enablePurgeByTags' => 0, 'enablePurgeSingleFile' => 0],
            $configuration
        ));
    }

    private function createSubject(): TCEmainDouble
    {
        return new TCEmainDouble();
    }

    private function createDataHandler(): DataHandler
    {
        $dataHandler = self::createStub(DataHandler::class);
        $dataHandler->BE_USER = $this->createBackendUser(true);

        return $dataHandler;
    }

    /**
     * @param array<string, mixed> $tsConfig
     */
    private function createBackendUser(bool $isAdmin, array $tsConfig = []): BackendUserAuthentication
    {
        $backendUser = self::createStub(BackendUserAuthentication::class);
        $backendUser->method('isAdmin')->willReturn($isAdmin);
        $backendUser->method('getTSConfig')->willReturn($tsConfig);
        $backendUser->user = ['username' => 'jane'];

        return $backendUser;
    }
}
