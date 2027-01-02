<?php

/**
 * Planninq ReportTally.
 *
 * A project's tasks grouped into buckets.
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
 * One project's tasks counted or summed per group.
 *
 * @spec openspec/changes/declarative-pages-g3-2-report-page/tasks.md#task-2.4
 */
final class ReportTally
{
    /**
     * @param CapacityReference $reference Reads the id of a reference stored as id or object.
     */
    public function __construct(private readonly CapacityReference $reference = new CapacityReference())
    {
    }//end __construct()

    /**
     * Group the tasks of one project.
     *
     * @param array<int, array<string, mixed>> $tasks The project's tasks.
     * @param array<string, string>            $query The ReportQuery parameters (groupBy, metric, field) and the `projectId` the tasks belong to.
     *
     * @return array<int, array{key: string, value: float}>
     *
     * @spec openspec/changes/declarative-pages-g3-2-report-page/tasks.md#task-2.4
     */
    public function group(array $tasks, array $query): array
    {
        $totals = [];
        foreach ($tasks as $task) {
            $amount = $this->amount(task: $task, query: $query);
            foreach ($this->keys(task: $task, query: $query) as $key) {
                $totals[$key] = (float) ($totals[$key] ?? 0) + $amount;
            }
        }

        return array_map(static fn ($key, $value): array => ['key' => (string) $key, 'value' => $value], array_keys($totals), $totals);
    }//end group()

    /**
     * What one task adds to its group: 1 for a count, the field for a sum.
     *
     * @param array<string, mixed>  $task  The task.
     * @param array<string, string> $query The ReportQuery parameters.
     *
     * @return float
     */
    private function amount(array $task, array $query): float
    {
        if (($query['metric'] ?? 'count') !== 'sum') {
            return 1.0;
        }

        return (float) ($task[(string) ($query['field'] ?? '')] ?? 0);
    }//end amount()

    /**
     * The group keys one task falls in; a task with several labels is in each.
     *
     * @param array<string, mixed>  $task  The task.
     * @param array<string, string> $query The ReportQuery parameters and the `projectId`.
     *
     * @return array<int, string>
     */
    private function keys(array $task, array $query): array
    {
        $groupBy = (string) ($query['groupBy'] ?? 'status');
        if ($groupBy === 'project') {
            return [(string) ($query['projectId'] ?? '')];
        }

        $value = $task[$groupBy] ?? null;
        if ($groupBy === 'labels') {
            return $this->labelKeys(labels: (array) $value);
        }

        if (is_array($value) === true) {
            return [$this->reference->idOf(value: $value)];
        }

        return [(string) ($value ?? '')];
    }//end keys()

    /**
     * One key per label of a task; a task without labels falls in the empty group.
     *
     * @param array<int, mixed> $labels The task's labels, as ids or objects.
     *
     * @return array<int, string>
     */
    private function labelKeys(array $labels): array
    {
        $keys = array_values(array_filter(array_map(fn ($label): string => $this->reference->idOf(value: $label), $labels)));
        if ($keys === []) {
            return [''];
        }

        return $keys;
    }//end labelKeys()
}//end class
