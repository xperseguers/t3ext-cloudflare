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

namespace Causal\Cloudflare\Tests\Unit\Backend\ToolbarItems;

use Causal\Cloudflare\Backend\ToolbarItems\CloudflareToolbarItem;
use Causal\Cloudflare\Tests\Unit\Services\CloudflareServiceDouble;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Unit test cases for class \Causal\Cloudflare\Backend\ToolbarItems\CloudflareToolbarItem.
 */
class CloudflareToolbarItemTest extends UnitTestCase
{
    #[Test]
    public function developmentModeIsToggledOnTheZone(): void
    {
        $service = $this->createService(['success' => true]);

        $response = $this->toggle($service, ['zone' => 'zone1', 'active' => true]);

        self::assertSame(['success' => true], json_decode((string)$response->getBody(), true));
        self::assertSame('PATCH', $service->requests[0]['method']);
        self::assertStringEndsWith('/zones/zone1/settings/development_mode', $service->requests[0]['url']);
        self::assertSame(['value' => 'on'], $service->requests[0]['data']);
    }

    #[Test]
    public function developmentModeCanBeSwitchedOff(): void
    {
        $service = $this->createService(['success' => true]);

        $this->toggle($service, ['zone' => 'zone1', 'active' => false]);

        self::assertSame(['value' => 'off'], $service->requests[0]['data']);
    }

    #[Test]
    public function failureOfCloudflareIsReported(): void
    {
        $service = $this->createService(['success' => false]);

        $response = $this->toggle($service, ['zone' => 'zone1', 'active' => true]);

        self::assertSame(['success' => false], json_decode((string)$response->getBody(), true));
    }

    #[Test]
    public function invalidConfigurationIsReportedAsFailure(): void
    {
        // Without API key, the service refuses to send anything
        $service = new CloudflareServiceDouble();
        $service->configure(['apiKey' => '', 'useBearerAuthentication' => 1]);

        $response = $this->toggle($service, ['zone' => 'zone1', 'active' => true]);

        self::assertSame(['success' => false], json_decode((string)$response->getBody(), true));
        self::assertSame([], $service->requests);
    }

    /**
     * @param array<string, mixed> $response
     */
    private function createService(array $response): CloudflareServiceDouble
    {
        $service = new CloudflareServiceDouble();
        $service->configure(['apiKey' => 'key', 'useBearerAuthentication' => 1]);
        $service->responses = [$response];

        return $service;
    }

    /**
     * @param array<string, mixed> $body
     */
    private function toggle(CloudflareServiceDouble $service, array $body): \Psr\Http\Message\ResponseInterface
    {
        // The constructor loads the JavaScript module of the toolbar item, irrelevant here
        $subject = (new \ReflectionClass(CloudflareToolbarItem::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty($subject, 'cloudflareService'))->setValue($subject, $service);

        $request = (new ServerRequest('https://example.com/typo3/ajax/cloudflare/development-mode', 'POST'))
            ->withParsedBody($body);

        return $subject->toggleDevelopmentMode($request);
    }
}
