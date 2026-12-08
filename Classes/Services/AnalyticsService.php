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

namespace Causal\Cloudflare\Services;

/**
 * Fetches zone analytics from the Cloudflare GraphQL Analytics API
 * (replacement of the sunset Zone Analytics REST API).
 *
 * @see https://developers.cloudflare.com/analytics/graphql-api/
 */
class AnalyticsService
{
    public function __construct(
        protected readonly CloudflareService $cloudflareService
    ) {}

    /**
     * Returns the analytics of a zone, or null if Cloudflare could not provide them.
     *
     * @param string $zone Zone identifier
     * @param int $minutes Length of the period, in minutes, ending now
     * @return array{timeseries: list<array<string, mixed>>, totals: array<string, mixed>}|null
     */
    public function getAnalytics(string $zone, int $minutes, ?\DateTimeImmutable $now = null): ?array
    {
        $now ??= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $start = $now->modify('-' . $minutes . ' minutes');

        // Hourly groups are only retained for a short time on lower plans
        $hourly = $minutes <= 1440;
        if ($hourly) {
            $dataset = 'httpRequests1hGroups';
            $dimension = 'datetime';
            $filter = [
                'datetime_geq' => $start->format('Y-m-d\TH:i:s\Z'),
                'datetime_leq' => $now->format('Y-m-d\TH:i:s\Z'),
            ];
        } else {
            $dataset = 'httpRequests1dGroups';
            $dimension = 'date';
            $filter = [
                'date_geq' => $start->format('Y-m-d'),
                'date_leq' => $now->format('Y-m-d'),
            ];
        }

        $query = 'query ($zoneTag: string!, $filter: ' . ($hourly ? 'ZoneHttpRequests1hGroupsFilter_InputObject' : 'ZoneHttpRequests1dGroupsFilter_InputObject') . '!) {
            viewer {
                zones(filter: {zoneTag: $zoneTag}) {
                    ' . $dataset . '(orderBy: [' . $dimension . '_ASC], limit: 1000, filter: $filter) {
                        dimensions { ' . $dimension . ' }
                        sum {
                            requests
                            cachedRequests
                            bytes
                            cachedBytes
                            encryptedRequests
                            threats
                            contentTypeMap { edgeResponseContentTypeName requests bytes }
                            countryMap { clientCountryName threats }
                            threatPathingMap { threatPathingName requests }
                        }
                        uniq { uniques }
                    }
                }
            }
        }';

        $response = $this->cloudflareService->graphql($query, ['zoneTag' => $zone, 'filter' => $filter]);
        $groups = $response['data']['viewer']['zones'][0][$dataset] ?? null;
        if (!empty($response['errors']) || !is_array($groups)) {
            return null;
        }

        return $this->aggregate($groups, $dimension);
    }

    /**
     * @param list<array<string, mixed>> $groups
     * @return array{timeseries: list<array<string, mixed>>, totals: array<string, mixed>}
     */
    public function aggregate(array $groups, string $dimension): array
    {
        $timeseries = [];
        $totals = [
            'requests' => [
                'all' => 0,
                'cached' => 0,
                'uncached' => 0,
                'content_type' => [],
                'ssl' => ['encrypted' => 0, 'unencrypted' => 0],
            ],
            'bandwidth' => ['all' => 0, 'cached' => 0, 'uncached' => 0, 'content_type' => []],
            // Unique visitors cannot be added up across buckets; this is an approximation
            'uniques' => ['all' => 0],
            'threats' => ['all' => 0, 'country' => [], 'type' => []],
        ];

        foreach ($groups as $group) {
            $sum = $group['sum'] ?? [];
            $since = (string)($group['dimensions'][$dimension] ?? '');
            if ($dimension === 'date') {
                $since .= 'T00:00:00Z';
            }

            $requests = (int)($sum['requests'] ?? 0);
            $cachedRequests = (int)($sum['cachedRequests'] ?? 0);
            $bytes = (int)($sum['bytes'] ?? 0);
            $cachedBytes = (int)($sum['cachedBytes'] ?? 0);
            $encrypted = (int)($sum['encryptedRequests'] ?? 0);
            $uniques = (int)($group['uniq']['uniques'] ?? 0);
            $threats = (int)($sum['threats'] ?? 0);

            $threatTypes = [];
            foreach ($sum['threatPathingMap'] ?? [] as $item) {
                $name = (string)$item['threatPathingName'];
                $threatTypes[$name] = ($threatTypes[$name] ?? 0) + (int)$item['requests'];
                $totals['threats']['type'][$name] = ($totals['threats']['type'][$name] ?? 0) + (int)$item['requests'];
            }
            $threatCountries = [];
            foreach ($sum['countryMap'] ?? [] as $item) {
                if ((int)$item['threats'] > 0) {
                    $country = (string)$item['clientCountryName'];
                    $threatCountries[$country] = ($threatCountries[$country] ?? 0) + (int)$item['threats'];
                }
            }
            foreach ($sum['contentTypeMap'] ?? [] as $item) {
                $type = (string)$item['edgeResponseContentTypeName'];
                $totals['requests']['content_type'][$type] = ($totals['requests']['content_type'][$type] ?? 0) + (int)$item['requests'];
                $totals['bandwidth']['content_type'][$type] = ($totals['bandwidth']['content_type'][$type] ?? 0) + (int)$item['bytes'];
            }

            $timeseries[] = [
                'since' => $since,
                'requests' => ['all' => $requests, 'cached' => $cachedRequests, 'uncached' => $requests - $cachedRequests],
                'bandwidth' => ['all' => $bytes, 'cached' => $cachedBytes, 'uncached' => $bytes - $cachedBytes],
                'uniques' => ['all' => $uniques],
                'threats' => ['all' => $threats, 'type' => $threatTypes, 'country' => $threatCountries],
            ];

            $totals['requests']['all'] += $requests;
            $totals['requests']['cached'] += $cachedRequests;
            $totals['requests']['ssl']['encrypted'] += $encrypted;
            $totals['bandwidth']['all'] += $bytes;
            $totals['bandwidth']['cached'] += $cachedBytes;
            $totals['uniques']['all'] += $uniques;
            $totals['threats']['all'] += $threats;
        }

        $totals['requests']['uncached'] = $totals['requests']['all'] - $totals['requests']['cached'];
        $totals['requests']['ssl']['unencrypted'] = $totals['requests']['all'] - $totals['requests']['ssl']['encrypted'];
        $totals['bandwidth']['uncached'] = $totals['bandwidth']['all'] - $totals['bandwidth']['cached'];

        return ['timeseries' => $timeseries, 'totals' => $totals];
    }
}
