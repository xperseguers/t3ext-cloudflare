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
use TYPO3\CMS\Core\Authentication\AbstractUserAuthentication;

/**
 * Records what would be purged instead of calling the Cloudflare API.
 */
class TCEmainDouble extends TCEmain
{
    /** @var list<string> */
    public array $purgedTags = [];

    /** @var list<string> */
    public array $purgedUrls = [];

    public ?string $frontendUrl = null;

    public function __construct()
    {
        parent::__construct();
        $this->frontendUrl = 'https://example.com/page-42';
    }

    protected function getFrontendUrl(int $uid): ?string
    {
        return $this->frontendUrl;
    }

    protected function purgeIndividualFileByCacheTag(?AbstractUserAuthentication $beUser = null, string $cacheTag = ''): void
    {
        $this->purgedTags[] = $cacheTag;
    }

    protected function purgeIndividualFileByUrl(?AbstractUserAuthentication $beUser = null, string $url = ''): void
    {
        $this->purgedUrls[] = $url;
    }
}
