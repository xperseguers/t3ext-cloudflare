<?php

return [
    'frontend' => [
        'causal/cloudflare/cache-tag-header' => [
            'target' => \Causal\Cloudflare\Middleware\CacheTagHeader::class,
            'after' => [
                'typo3/cms-frontend/prepare-tsfe-rendering',
            ],
        ],
    ],
];
