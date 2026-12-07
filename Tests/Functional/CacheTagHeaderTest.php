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

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Functional test cases rendering actual frontend pages, to check the Cache-Tag header.
 */
class CacheTagHeaderTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['causal/cloudflare'];

    protected array $configurationToUseInTestInstance = [
        'EXTENSIONS' => [
            'cloudflare' => [
                'enablePurgeByTags' => '1',
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $siteDirectory = Environment::getConfigPath() . '/sites/test';
        GeneralUtility::mkdir_deep($siteDirectory);
        copy(__DIR__ . '/Fixtures/sites/test/config.yaml', $siteDirectory . '/config.yaml');

        $this->importCSVDataSet(__DIR__ . '/Fixtures/root_page.csv');
        $this->setUpFrontendRootPage(1, ['EXT:cloudflare/Tests/Functional/Fixtures/page.typoscript']);
    }

    #[Test]
    public function freshlyRenderedPageSendsItsCacheTags(): void
    {
        $response = $this->executeFrontendSubRequest(new InternalRequest('https://example.com/'));

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('Hello Cloudflare', (string)$response->getBody());
        self::assertContains('pageId_1', $this->getCacheTags($response));
    }

    #[Test]
    public function pageServedFromTheCacheSendsItsCacheTagsAsWell(): void
    {
        $this->executeFrontendSubRequest(new InternalRequest('https://example.com/'));

        $response = $this->executeFrontendSubRequest(new InternalRequest('https://example.com/'));

        self::assertSame(200, $response->getStatusCode());
        self::assertContains('pageId_1', $this->getCacheTags($response));
    }

    /**
     * @return list<string>
     */
    private function getCacheTags(\Psr\Http\Message\ResponseInterface $response): array
    {
        $tags = [];
        foreach ($response->getHeader('Cache-Tag') as $header) {
            $tags = array_merge($tags, explode(',', $header));
        }

        return $tags;
    }
}
