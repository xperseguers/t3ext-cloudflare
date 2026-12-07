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

use Causal\Cloudflare\Services\CloudflareService;

/**
 * Records the requests instead of sending them to Cloudflare.
 */
class CloudflareServiceDouble extends CloudflareService
{
    /** @var list<array{method: string, url: string, headers: array<string>, data: array<string, mixed>}> */
    public array $requests = [];

    /** @var list<array<string, mixed>> */
    public array $responses = [];

    public function __construct()
    {
        // Do not read the extension configuration
    }

    /**
     * @param array<string, mixed> $configuration
     */
    public function configure(array $configuration): void
    {
        $this->config = $configuration;
    }

    protected function sendHttpRequest(string $method, string $url, array $headers, array $data): array
    {
        $this->requests[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'data' => $data];

        return array_shift($this->responses) ?? ['success' => true];
    }
}
