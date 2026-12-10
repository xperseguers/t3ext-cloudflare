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

namespace Causal\Cloudflare\Tests\Unit\Services;

use Causal\Cloudflare\Services\AnalyticsService;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

class AnalyticsServiceTest extends UnitTestCase
{
    #[Test]
    public function daysAreAggregatedIntoTimeseriesAndTotals(): void
    {
        $subject = new AnalyticsService(new CloudflareServiceDouble());

        $result = $subject->aggregate([
            [
                'dimensions' => ['date' => '2026-12-01'],
                'sum' => [
                    'requests' => 10, 'cachedRequests' => 4, 'bytes' => 1000, 'cachedBytes' => 300,
                    'encryptedRequests' => 8, 'threats' => 2,
                    'contentTypeMap' => [['edgeResponseContentTypeName' => 'js', 'requests' => 6, 'bytes' => 600]],
                    'countryMap' => [['clientCountryName' => 'CH', 'threats' => 2]],
                    'threatPathingMap' => [['threatPathingName' => 'bic', 'requests' => 2]],
                ],
                'uniq' => ['uniques' => 5],
            ],
            [
                'dimensions' => ['date' => '2026-12-02'],
                'sum' => ['requests' => 5, 'cachedRequests' => 5, 'bytes' => 500, 'cachedBytes' => 500, 'encryptedRequests' => 5, 'threats' => 0],
                'uniq' => ['uniques' => 3],
            ],
        ], 'date');

        self::assertSame('2026-12-01T00:00:00Z', $result['timeseries'][0]['since']);
        self::assertSame(6, $result['timeseries'][0]['requests']['uncached']);
        self::assertSame(['bic' => 2], $result['timeseries'][0]['threats']['type']);
        self::assertSame(15, $result['totals']['requests']['all']);
        self::assertSame(6, $result['totals']['requests']['uncached']);
        self::assertSame(2, $result['totals']['requests']['ssl']['unencrypted']);
        self::assertSame(700, $result['totals']['bandwidth']['uncached']);
        self::assertSame(['js' => 6], $result['totals']['requests']['content_type']);
        self::assertSame(8, $result['totals']['uniques']['all']);
    }

    #[Test]
    public function graphqlErrorsYieldNull(): void
    {
        $service = new CloudflareServiceDouble();
        $service->configure(['apiKey' => 'token', 'useBearerAuthentication' => 1]);
        $service->responses[] = ['data' => null, 'errors' => [['message' => 'denied']]];

        self::assertNull((new AnalyticsService($service))->getAnalytics('zone', 1440));
        self::assertSame('POST', $service->requests[0]['method']);
        self::assertStringEndsWith('/graphql', $service->requests[0]['url']);
    }
}
