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

namespace Causal\Cloudflare\Tests\Unit\Traits;

use Causal\Cloudflare\Services\CloudflareService;
use Causal\Cloudflare\Tests\Unit\Services\CloudflareServiceDouble;
use Causal\Cloudflare\Traits\ConfiguredDomainsTrait;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Unit test cases for trait \Causal\Cloudflare\Traits\ConfiguredDomainsTrait.
 */
class ConfiguredDomainsTraitTest extends UnitTestCase
{
    #[Test]
    public function configuredDomainsAreReturnedInOrder(): void
    {
        $subject = $this->createSubject([
            'domains_count' => 3,
            'domains_0' => 'zone1|a.example.com',
            'domains_1' => 'zone2|b.example.com',
            'domains_2' => 'zone3|c.example.com',
        ]);

        self::assertSame(['zone1|a.example.com', 'zone2|b.example.com', 'zone3|c.example.com'], $subject->domains());
    }

    #[Test]
    public function emptyEntriesAreSkipped(): void
    {
        $subject = $this->createSubject([
            'domains_count' => 3,
            'domains_0' => 'zone1|a.example.com',
            'domains_1' => '',
        ]);

        self::assertSame(['zone1|a.example.com'], $subject->domains());
    }

    #[Test]
    public function noDomainIsConfiguredByDefault(): void
    {
        self::assertSame([], $this->createSubject([])->domains());
    }

    /**
     * @param array<string, mixed> $configuration
     */
    private function createSubject(array $configuration): object
    {
        $service = new CloudflareServiceDouble();
        $service->configure($configuration);

        return new class ($service) {
            use ConfiguredDomainsTrait;

            public function __construct(CloudflareService $service)
            {
                $this->cloudflareService = $service;
            }

            /**
             * @return list<string>
             */
            public function domains(): array
            {
                return $this->getDomains();
            }
        };
    }
}
