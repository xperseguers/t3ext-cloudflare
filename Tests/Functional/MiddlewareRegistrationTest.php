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

namespace Causal\Cloudflare\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Http\MiddlewareStackResolver;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Functional test cases checking the registration of the middleware.
 */
class MiddlewareRegistrationTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['causal/cloudflare'];

    #[Test]
    public function cacheTagHeaderIsSentOnceThePageHasBeenPrepared(): void
    {
        $resolved = $this->get(MiddlewareStackResolver::class)->resolve('frontend');
        // The stack is resolved from the innermost middleware (closest to the request handler) outwards
        $stack = array_keys($resolved instanceof \ArrayObject ? $resolved->getArrayCopy() : $resolved);

        $prepare = array_search('typo3/cms-frontend/prepare-tsfe-rendering', $stack, true);
        $cacheTagHeader = array_search('causal/cloudflare/cache-tag-header', $stack, true);
        self::assertNotFalse($cacheTagHeader, 'The middleware is not registered in the frontend stack');
        self::assertNotFalse($prepare);
        self::assertLessThan($prepare, $cacheTagHeader, 'The middleware must run after the preparation of the page');
    }
}
