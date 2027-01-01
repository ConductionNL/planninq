<?php

/**
 * Planninq ReportQuery.
 *
 * A saved report as the grouped query OpenRegister runs.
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
 * The grouped query of one project of a saved report.
 *
 * Only equality filters are built, because OpenRegister's aggregation
 * ignores any other operator.
 *
 * @spec openspec/changes/declarative-pages-g3-2-report-page/tasks.md#task-2.1
 */
final class ReportQuery
{
    public const FILTER_FIELDS = ['status', 'priority', 'assignedTo', 'labels', 'column', 'issueType'];

    public const GROUP_BY = ['status', 'priority', 'assignedTo', 'labels', 'project', 'column'];

    public const SUM_FIELDS = ['storyPoints', 'estimatedDuration'];

    /**
     * @param array<string, mixed> $report The saved report: filters, groupBy, metric, sumField.
     */
    public function __construct(private readonly array $report)
    {
    }//end __construct()

    /**
     * The known fields of the report's filters with a scalar value.
     *
     * @return array<string, string|int|float|bool>
     *
     * @spec openspec/changes/declarative-pages-g3-2-report-page/tasks.md#task-2.1
     */
    public function equalityFilters(): array
    {
        $filters = $this->report['filters'] ?? [];
        if (is_array($filters) === false) {
            return [];
        }

        $known = array_intersect_key($filters, array_flip(self::FILTER_FIELDS));

        return array_filter($known, fn ($value): bool => $this->isUsable(value: $value));
    }//end equalityFilters()

    /**
     * The query parameters of OpenRegister's grouped aggregation for one project.
     *
     * @param string $projectId One project the viewer can read.
     *
     * @return array<string, string|int|float|bool>
     *
     * @spec openspec/changes/declarative-pages-g3-2-report-page/tasks.md#task-2.1
     */
    public function parametersFor(string $projectId): array
    {
        $params  = $this->groupParameters();
        $filters = [...$this->equalityFilters(), ...['project' => $projectId]];
        foreach ($filters as $field => $value) {
            $params['filter['.$field.']'] = $value;
        }

        return $params;
    }//end parametersFor()

    /**
     * Whether a filter value can be matched by equality.
     *
     * @param mixed $value The filter value.
     *
     * @return bool
     */
    private function isUsable(mixed $value): bool
    {
        if (is_string($value) === true) {
            return $value !== '';
        }

        return is_scalar($value);
    }//end isUsable()

    /**
     * The grouping, metric and sum field of the report.
     *
     * @return array<string, string>
     */
    private function groupParameters(): array
    {
        $groupBy = (string) ($this->report['groupBy'] ?? '');
        $params  = ['groupBy' => $this->pick(value: $groupBy, allowed: self::GROUP_BY, fallback: 'status'), 'metric' => 'count'];
        if (($this->report['metric'] ?? '') === 'sum') {
            $field = (string) ($this->report['sumField'] ?? '');
            $params['metric'] = 'sum';
            $params['field']  = $this->pick(value: $field, allowed: self::SUM_FIELDS, fallback: 'storyPoints');
        }

        return $params;
    }//end groupParameters()

    /**
     * A value when it is allowed, else the fallback.
     *
     * @param string             $value    The value.
     * @param array<int, string> $allowed  The allowed values.
     * @param string             $fallback The fallback.
     *
     * @return string
     */
    private function pick(string $value, array $allowed, string $fallback): string
    {
        if (in_array($value, $allowed, true) === true) {
            return $value;
        }

        return $fallback;
    }//end pick()
}//end class
