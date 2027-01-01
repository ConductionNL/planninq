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
        $out     = [];
        if (is_array($filters) === false) {
            return $out;
        }

        foreach ($filters as $field => $value) {
            if (in_array($field, self::FILTER_FIELDS, true) === false) {
                continue;
            }

            if (is_string($value) === true && $value !== '') {
                $out[$field] = $value;
            } elseif (is_int($value) === true || is_float($value) === true || is_bool($value) === true) {
                $out[$field] = $value;
            }
        }

        return $out;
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
        $params  = ['groupBy' => 'status', 'metric' => 'count'];
        $groupBy = (string) ($this->report['groupBy'] ?? '');
        if (in_array($groupBy, self::GROUP_BY, true) === true) {
            $params['groupBy'] = $groupBy;
        }

        if (($this->report['metric'] ?? '') === 'sum') {
            $params['metric'] = 'sum';
            $params['field']  = 'storyPoints';
            $field            = (string) ($this->report['sumField'] ?? '');
            if (in_array($field, self::SUM_FIELDS, true) === true) {
                $params['field'] = $field;
            }
        }

        foreach ([...$this->equalityFilters(), ...['project' => $projectId]] as $field => $value) {
            $params['filter['.$field.']'] = $value;
        }

        return $params;
    }//end parametersFor()
}//end class
