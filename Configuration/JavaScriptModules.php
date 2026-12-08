<?php

return [
    'dependencies' => ['core', 'backend'],
    'imports' => [
        '@causal/cloudflare/' => 'EXT:cloudflare/Resources/Public/ECMAScript6/',
        // Chart.js v4 (MIT), bundled as ES module
        '@causal/cloudflare/contrib/chartjs.js' => 'EXT:cloudflare/Resources/Public/JavaScript/Contrib/chartjs.js',
    ],
];
