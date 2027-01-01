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
     * @param array<int, array<string, mixed>> $tasks     The project's tasks.
     * @param array<string, string>            $query     The ReportQuery parameters: groupBy, metric and field.
     * @param string                           $projectId The project the tasks belong to.
     *
     * @return array<int, array{key: string, value: float}>
     *
     * @spec openspec/changes/declarative-pages-g3-2-report-page/tasks.md#task-2.4
     */
    public function group(array $tasks, array $query, string $projectId): array
    {
        $groupBy = (string) ($query['groupBy'] ?? 'status');
        $field   = (string) ($query['field'] ?? '');
        $sum     = ($query['metric'] ?? 'count') === 'sum';
        $totals  = [];
        foreach ($tasks as $task) {
            $amount = 1.0;
            if ($sum === true) {
                $amount = (float) ($task[$field] ?? 0);
            }

            foreach ($this->keys(task: $task, groupBy: $groupBy, projectId: $projectId) as $key) {
                $totals[$key] = (float) ($totals[$key] ?? 0) + $amount;
            }
        }

        $groups = [];
        foreach ($totals as $key => $value) {
            $groups[] = ['key' => (string) $key, 'value' => $value];
        }

        return $groups;
    }//end group()

    /**
     * The group keys one task falls in; a task with several labels is in each.
     *
     * @param array<string, mixed> $task      The task.
     * @param string               $groupBy   The grouping field.
     * @param string               $projectId The task's project.
     *
     * @return array<int, string>
     */
    private function keys(array $task, string $groupBy, string $projectId): array
    {
        if ($groupBy === 'project') {
            return [$projectId];
        }

        $value = $task[$groupBy] ?? null;
        if ($groupBy === 'labels') {
            $labels = array_values(array_filter(array_map(fn ($label): string => $this->reference->idOf(value: $label), (array) $value)));
            if ($labels === []) {
                return [''];
            }

            return $labels;
        }

        if (is_array($value) === true) {
            return [$this->reference->idOf(value: $value)];
        }

        return [(string) ($value ?? '')];
    }//end keys()
}//end class
