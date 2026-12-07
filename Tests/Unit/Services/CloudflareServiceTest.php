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

namespace Causal\Cloudflare\Tests\Unit\Services;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Unit test cases for class \Causal\Cloudflare\Services\CloudflareService.
 *
 * No HTTP request is ever sent: the transport layer is replaced by a recording double.
 */
class CloudflareServiceTest extends UnitTestCase
{
    #[Test]
    public function missingApiKeyIsRejected(): void
    {
        $subject = $this->createSubject(['apiKey' => ' ', 'useBearerAuthentication' => 1]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(1337770232);

        $subject->send('/zones');
    }

    #[Test]
    public function validEmailIsRequiredWithoutBearerAuthentication(): void
    {
        $subject = $this->createSubject(['apiKey' => 'key', 'useBearerAuthentication' => 0, 'email' => 'not-an-email']);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(1337770383);

        $subject->send('/zones');
    }

    #[Test]
    public function bearerAuthenticationDoesNotNeedAnEmail(): void
    {
        $subject = $this->createSubject(['apiKey' => ' token ', 'useBearerAuthentication' => 1, 'email' => '']);

        $subject->send('/zones');

        self::assertCount(1, $subject->requests);
        self::assertSame(
            ['Content-Type: application/json', 'Authorization: Bearer token'],
            $subject->requests[0]['headers']
        );
    }

    #[Test]
    public function globalApiKeyIsSentWithTheEmail(): void
    {
        $subject = $this->createSubject(['apiKey' => 'key', 'useBearerAuthentication' => 0, 'email' => 'jane@example.com']);

        $subject->send('/zones');

        self::assertSame(
            ['Content-Type: application/json', 'X-Auth-Key: key', 'X-Auth-Email: jane@example.com'],
            $subject->requests[0]['headers']
        );
    }

    #[Test]
    public function routeIsAppendedToTheApiEndpoint(): void
    {
        $subject = $this->createSubject();

        $subject->send('/zones/abc/purge_cache', ['purge_everything' => true], 'DELETE');

        self::assertSame('DELETE', $subject->requests[0]['method']);
        self::assertSame('https://api.cloudflare.com/client/v4/zones/abc/purge_cache', $subject->requests[0]['url']);
        self::assertSame(['purge_everything' => true], $subject->requests[0]['data']);
    }

    #[Test]
    public function allPagesOfAGetRequestAreAccumulated(): void
    {
        $subject = $this->createSubject();
        $subject->responses = [
            ['success' => true, 'result' => [['id' => 1], ['id' => 2]], 'result_info' => ['page' => 1, 'total_pages' => 3, 'count' => 2]],
            ['success' => true, 'result' => [['id' => 3], ['id' => 4]], 'result_info' => ['page' => 2, 'total_pages' => 3, 'count' => 2]],
            ['success' => true, 'result' => [['id' => 5]], 'result_info' => ['page' => 3, 'total_pages' => 3, 'count' => 1]],
        ];

        $data = $subject->send('/zones', ['per_page' => 2]);

        self::assertSame([1, 2, 3, 4, 5], array_column($data['result'], 'id'));
        self::assertSame(5, $data['result_info']['count']);
        self::assertSame(1, $data['result_info']['total_pages']);
        self::assertSame([['per_page' => 2], ['per_page' => 2, 'page' => 2], ['per_page' => 2, 'page' => 3]], array_column($subject->requests, 'data'));
    }

    #[Test]
    public function paginationStopsAtTheFirstFailingPage(): void
    {
        $subject = $this->createSubject();
        $subject->responses = [
            ['success' => true, 'result' => [['id' => 1]], 'result_info' => ['page' => 1, 'total_pages' => 3, 'count' => 1]],
            ['success' => false],
        ];

        $data = $subject->send('/zones');

        self::assertCount(2, $subject->requests);
        self::assertSame([1], array_column($data['result'], 'id'));
    }

    #[Test]
    public function otherMethodsAreNotPaginated(): void
    {
        $subject = $this->createSubject();
        $subject->responses = [
            ['success' => true, 'result' => [], 'result_info' => ['page' => 1, 'total_pages' => 3, 'count' => 0]],
        ];

        $subject->send('/zones/abc/purge_cache', [], 'POST');

        self::assertCount(1, $subject->requests);
    }

    #[Test]
    public function resultsCanBeSortedByAKey(): void
    {
        $subject = $this->createSubject();
        $data = ['result' => [
            ['name' => 'charlie.example.com'],
            ['name' => 'alpha.example.com'],
            ['name' => 'bravo.example.com'],
        ]];

        $sorted = $subject->sort($data, 'name');

        self::assertSame(
            ['alpha.example.com', 'bravo.example.com', 'charlie.example.com'],
            array_column($sorted['result'], 'name')
        );
    }

    /**
     * @param array<string, mixed> $configuration
     */
    private function createSubject(array $configuration = []): CloudflareServiceDouble
    {
        $subject = new CloudflareServiceDouble();
        $subject->configure(array_merge(
            ['apiKey' => 'key', 'useBearerAuthentication' => 1, 'email' => ''],
            $configuration
        ));

        return $subject;
    }
}
