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

namespace Causal\Cloudflare\Tests\Unit\Middleware;

use Causal\Cloudflare\Middleware\CacheTagHeader;
use Causal\Cloudflare\Tests\Unit\Services\CloudflareServiceDouble;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Cache\CacheDataCollector;
use TYPO3\CMS\Core\Cache\CacheTag;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Unit test cases for class \Causal\Cloudflare\Middleware\CacheTagHeader.
 */
class CacheTagHeaderTest extends UnitTestCase
{
    #[Test]
    public function cacheTagsOfTheFrontendControllerAreSent(): void
    {
        $request = $this->createRequestWithFrontendController(['pageId_42', 'tt_content_7']);

        $response = $this->process($request);

        self::assertSame(['pageId_42,tt_content_7'], $response->getHeader('Cache-Tag'));
    }

    #[Test]
    public function cacheTagsOfTheCacheDataCollectorAreSent(): void
    {
        $request = $this->createRequestWithCollector(['pageId_42', 'tt_content_7']);

        $response = $this->process($request);

        self::assertSame(['pageId_42,tt_content_7'], $response->getHeader('Cache-Tag'));
    }

    #[Test]
    public function cacheDataCollectorTakesPrecedenceOverTheFrontendController(): void
    {
        $request = $this->createRequestWithCollector(['from_collector'])
            ->withAttribute('frontend.controller', $this->createFrontendController(['from_controller']));

        $response = $this->process($request);

        self::assertSame(['from_collector'], $response->getHeader('Cache-Tag'));
    }

    #[Test]
    public function duplicatedTagsAreSentOnce(): void
    {
        $request = $this->createRequestWithFrontendController(['pageId_42', 'a', 'pageId_42', 'a', 'b']);

        $response = $this->process($request);

        self::assertSame(['pageId_42,a,b'], $response->getHeader('Cache-Tag'));
    }

    #[Test]
    public function tagsAreSplitInHeadersOfAtMostThirtyTags(): void
    {
        $tags = array_map(static fn(int $i): string => 'tag_' . $i, range(1, 65));
        $request = $this->createRequestWithFrontendController($tags);

        $response = $this->process($request);

        $headers = $response->getHeader('Cache-Tag');
        self::assertCount(3, $headers);
        self::assertSame([30, 30, 5], array_map(static fn(string $header): int => count(explode(',', $header)), $headers));
        // No tag is lost
        self::assertSame($tags, explode(',', implode(',', $headers)));
    }

    #[Test]
    public function nothingIsSentWhenPurgeByTagsIsDisabled(): void
    {
        $request = $this->createRequestWithFrontendController(['pageId_42']);

        $response = $this->process($request, ['enablePurgeByTags' => 0]);

        self::assertFalse($response->hasHeader('Cache-Tag'));
    }

    #[Test]
    public function nothingIsSentWithoutCacheTags(): void
    {
        self::assertFalse($this->process($this->createRequestWithFrontendController([]))->hasHeader('Cache-Tag'));
        self::assertFalse($this->process(new ServerRequest('https://example.com/'))->hasHeader('Cache-Tag'));
    }

    #[Test]
    public function responseOfTheNextHandlerIsPreserved(): void
    {
        $request = $this->createRequestWithFrontendController(['pageId_42']);
        $handler = new class implements RequestHandlerInterface {
            public int $calls = 0;

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->calls++;

                return (new Response())->withStatus(404)->withHeader('X-Test', 'value');
            }
        };

        $response = $this->createSubject()->process($request, $handler);

        self::assertSame(1, $handler->calls);
        self::assertSame(404, $response->getStatusCode());
        self::assertSame(['value'], $response->getHeader('X-Test'));
        self::assertSame(['pageId_42'], $response->getHeader('Cache-Tag'));
    }

    /**
     * @param array<string, mixed> $configuration
     */
    private function createSubject(array $configuration = []): CacheTagHeader
    {
        $service = new CloudflareServiceDouble();
        $service->configure(array_merge(['enablePurgeByTags' => 1], $configuration));

        return new CacheTagHeader($service);
    }

    /**
     * @param array<string, mixed> $configuration
     */
    private function process(ServerRequestInterface $request, array $configuration = []): ResponseInterface
    {
        $handler = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response();
            }
        };

        return $this->createSubject($configuration)->process($request, $handler);
    }

    /**
     * @param list<string> $tags
     */
    private function createRequestWithFrontendController(array $tags): ServerRequest
    {
        return (new ServerRequest('https://example.com/'))
            ->withAttribute('frontend.controller', $this->createFrontendController($tags));
    }

    /**
     * Mimics TypoScriptFrontendController of TYPO3 v12 (the class does not exist anymore with TYPO3 v14).
     *
     * @param list<string> $tags
     */
    private function createFrontendController(array $tags): object
    {
        return new class ($tags) {
            /**
             * @param list<string> $tags
             */
            public function __construct(private readonly array $tags) {}

            /**
             * @return list<string>
             */
            public function getPageCacheTags(): array
            {
                return $this->tags;
            }
        };
    }

    /**
     * @param list<string> $tags
     */
    private function createRequestWithCollector(array $tags): ServerRequest
    {
        if (!class_exists(CacheDataCollector::class)) {
            self::markTestSkipped('The cache data collector is available as of TYPO3 v13.3.');
        }

        $collector = new CacheDataCollector();
        $collector->addCacheTags(...array_map(static fn(string $tag): CacheTag => new CacheTag($tag), $tags));

        return (new ServerRequest('https://example.com/'))->withAttribute('frontend.cache.collector', $collector);
    }
}
