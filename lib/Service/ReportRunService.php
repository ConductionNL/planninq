<?php

/**
 * Planninq ReportRunService.
 *
 * Runs one saved report with the caller's rights.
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
use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;

/**
 * A saved report run over the projects the caller may read.
 *
 * The report is read with RBAC on, so an unknown or unreadable report is
 * null. Only the report's projects the caller can read are counted, and the
 * answer says how many were left out.
 *
 * @spec openspec/changes/declarative-pages-g3-2-report-page/tasks.md#task-2.4
 */
class ReportRunService
{
    private const REGISTER = 'planninq';

    /**
     * @param FlowHistoryService $rows       Reads rows and checks readability.
     * @param ReportBuckets      $buckets    Adds the per-project answers up.
     * @param ReportTally        $tally      Groups one project's tasks.
     * @param ReportVisibility   $visibility Splits the projects by readability.
     */
    public function __construct(
        private readonly FlowHistoryService $rows,
        private readonly ReportBuckets $buckets = new ReportBuckets(),
        private readonly ReportTally $tally = new ReportTally(),
        private readonly ReportVisibility $visibility = new ReportVisibility(),
    ) {
    }//end __construct()

    /**
     * Run a saved report.
     *
     * @param object $objectService OpenRegister's ObjectService.
     * @param string $reportId      The report's UUID.
     * @param string $userId        The caller, to tell whether they own the report.
     *
     * @return array<string, mixed>|null The report, its buckets and visibility; null when it is not readable.
     *
     * @spec openspec/changes/declarative-pages-g3-2-report-page/tasks.md#task-2.4
     */
    public function run(object $objectService, string $reportId, string $userId): ?array
    {
        $report = $this->readReport(objectService: $objectService, reportId: $reportId);
        if ($report === null) {
            return null;
        }

        $reportProjects = array_map('strval', array_values((array) ($report['projects'] ?? [])));
        $readable       = array_values(array_filter(
            $reportProjects,
            fn (string $id): bool => $this->rows->canRead(objectService: $objectService, schema: 'project', id: $id)
        ));
        $visibility     = $this->visibility->split(reportProjects: $reportProjects, readable: $readable);
        $query          = new ReportQuery(report: $report);
        $perProject     = [];
        foreach ($visibility['visible'] as $projectId) {
            $params       = $query->parametersFor(projectId: $projectId);
            $tasks        = $this->tasks(objectService: $objectService, filters: $query->equalityFilters() + ['project' => $projectId]);
            $perProject[] = $this->tally->group(tasks: $tasks, query: $params, projectId: $projectId);
        }

        return [
            'report'     => [
                'id'          => $reportId,
                'title'       => (string) ($report['title'] ?? ''),
                'description' => (string) ($report['description'] ?? ''),
                'display'     => (string) ($report['display'] ?? 'bar'),
                'metric'      => (string) ($report['metric'] ?? 'count'),
                'groupBy'     => (string) ($report['groupBy'] ?? 'status'),
                'isOwner'     => $userId !== '' && ($report['owner'] ?? '') === $userId,
            ],
            'buckets'    => $this->buckets->merge(perProject: $perProject),
            'visibility' => ['hidden' => $visibility['hidden'], 'total' => $visibility['total']],
        ];
    }//end run()

    /**
     * The saved report as a plain array, or null when it is not readable.
     *
     * @param object $objectService OpenRegister's ObjectService.
     * @param string $reportId      The report's UUID.
     *
     * @return array<string, mixed>|null
     */
    private function readReport(object $objectService, string $reportId): ?array
    {
        try {
            $found = $objectService->find(id: $reportId, options: new ObjectFindOptions(register: self::REGISTER, schema: 'taskReport'), _rbac: true);
        } catch (\Throwable) {
            return null;
        }

        if ($found === null) {
            return null;
        }

        return $this->rows->plainRow(result: $found);
    }//end readReport()

    /**
     * One project's tasks for the report's equality filters, read with RBAC on.
     *
     * @param object               $objectService OpenRegister's ObjectService.
     * @param array<string, mixed> $filters       The filters, with the project.
     *
     * @return array<int, array<string, mixed>>
     */
    private function tasks(object $objectService, array $filters): array
    {
        $results = $objectService->searchObjectsBySlug(
            target: new RegisterSchemaSlugs(register: self::REGISTER, schema: 'task'),
            filters: $filters + ['_limit' => FlowHistoryService::MAX_ROWS]
        );
        if (is_array($results) === true && array_key_exists('results', $results) === true) {
            $results = (array) $results['results'];
        }

        return array_map(fn ($row): array => $this->rows->plainRow(result: $row), (array) $results);
    }//end tasks()
}//end class
