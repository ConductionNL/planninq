<?php

/**
 * Planninq ReportBuckets.
 *
 * The answers of several projects added up by key.
 *
 * @category Service
 * @package  OCA\Planninq\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/declarative-pages-g3-2-report-page/tasks.md#task-2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Service;

/**
 * Buckets from several projects added up by key, largest first.
 *
 * @spec openspec/changes/declarative-pages-g3-2-report-page/tasks.md#task-2.2
 */
final class ReportBuckets
{
    /**
     * @param array<int, array<int, array<string, mixed>>> $perProject The groups each project answered.
     *
     * @return array<int, array{key: string, value: float|int}>
     *
     * @spec openspec/changes/declarative-pages-g3-2-report-page/tasks.md#task-2.2
     */
    public function merge(array $perProject): array
    {
        $totals = [];
        foreach ($perProject as $groups) {
            foreach ($groups as $group) {
                $key          = (string) ($group['key'] ?? '');
                $totals[$key] = ($totals[$key] ?? 0) + ($group['value'] ?? 0);
            }
        }

        $buckets = [];
        foreach ($totals as $key => $value) {
            $buckets[] = ['key' => (string) $key, 'value' => $value];
        }

        usort($buckets, static fn (array $a, array $b): int => $b['value'] <=> $a['value']);

        return $buckets;
    }//end merge()
}//end class
