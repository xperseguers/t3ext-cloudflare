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

namespace Causal\Cloudflare\Middleware;

use Causal\Cloudflare\Services\CloudflareService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Cache\CacheDataCollector;
use TYPO3\CMS\Core\Cache\CacheTag;

/**
 * Sends the "Cache-Tag" header to Cloudflare, with the cache tags of the page.
 *
 * Cloudflare uses this header to purge the pages by tag. The tags are available both
 * for pages generated during the request and for pages served from the TYPO3 page cache.
 *
 * @category    Middleware
 * @author      Xavier Perseguers <xavier@causal.ch>
 * @copyright   Causal Sàrl
 * @license     https://www.gnu.org/licenses/gpl-3.0.html
 */
class CacheTagHeader implements MiddlewareInterface
{
    /**
     * Cloudflare does not support more than 30 tags at once in a header.
     */
    protected const MAX_TAGS_PER_HEADER = 30;

    public function __construct(
        protected readonly CloudflareService $cloudflareService
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);

        if (!($this->cloudflareService->getConfiguration()['enablePurgeByTags'] ?? false)) {
            return $response;
        }

        $cacheTags = $this->getCacheTags($request);
        foreach (array_chunk($cacheTags, self::MAX_TAGS_PER_HEADER) as $chunk) {
            $response = $response->withAddedHeader('Cache-Tag', implode(',', $chunk));
        }

        return $response;
    }

    /**
     * @return list<string>
     */
    protected function getCacheTags(ServerRequestInterface $request): array
    {
        $collector = $request->getAttribute('frontend.cache.collector');
        if ($collector instanceof CacheDataCollector) {
            // TYPO3 v13.3 and later
            $cacheTags = array_map(
                static fn(CacheTag $cacheTag): string => $cacheTag->name,
                $collector->getCacheTags()
            );
        } else {
            // TYPO3 v12
            $controller = $request->getAttribute('frontend.controller');
            $cacheTags = is_object($controller) && method_exists($controller, 'getPageCacheTags')
                ? array_map('strval', $controller->getPageCacheTags())
                : [];
        }

        return array_values(array_unique($cacheTags));
    }
}
