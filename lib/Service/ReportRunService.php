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
use Psr\Container\ContainerInterface;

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

    private const OR_OBJECT_SERVICE = 'OCA\\OpenRegister\\Service\\ObjectService';

    /**
     * @param FlowHistoryService $rows       Reads rows and checks readability.
     * @param ContainerInterface $container  Resolves OpenRegister's ObjectService.
     * @param ReportBuckets      $buckets    Adds the per-project answers up.
     * @param ReportTally        $tally      Groups one project's tasks.
     * @param ReportVisibility   $visibility Splits the projects by readability.
     */
    public function __construct(
        private readonly FlowHistoryService $rows,
        private readonly ContainerInterface $container,
        private readonly ReportBuckets $buckets = new ReportBuckets(),
        private readonly ReportTally $tally = new ReportTally(),
        private readonly ReportVisibility $visibility = new ReportVisibility(),
    ) {
    }//end __construct()

    /**
     * OpenRegister's ObjectService, cleared of any register an earlier caller left on it.
     *
     * @return object|null Null when OpenRegister is not available.
     *
     * @spec openspec/changes/declarative-pages-g3-2-report-page/tasks.md#task-2.4
     */
    public function objects(): ?object
    {
        try {
            $service = $this->container->get(self::OR_OBJECT_SERVICE);
        } catch (\Throwable) {
            return null;
        }

        if (method_exists($service, 'clearCurrents') === true) {
            $service->clearCurrents();
        }

        return $service;
    }//end objects()

    /**
     * Check the caller may read a saved report (RBAC find), then run it.
     *
     * @param object                    $objectService OpenRegister's ObjectService.
     * @param array{id: string, user: string} $caller        The report's UUID and the caller, to tell whether they own it.
     *
     * @return array<string, mixed>|null The report, its buckets and visibility; null when it is not readable.
     *
     * @spec openspec/changes/declarative-pages-g3-2-report-page/tasks.md#task-2.4
     */
    public function checkReadAndRun(object $objectService, array $caller): ?array
    {
        $report = $this->readReport(objectService: $objectService, reportId: $caller['id']);
        if ($report === null) {
            return null;
        }

        $visibility = $this->visibility(objectService: $objectService, report: $report);
        $job        = ['query' => new ReportQuery(report: $report), 'projects' => $visibility['visible']];

        return [
            'report'     => $this->header(report: $report, caller: $caller),
            'buckets'    => $this->buckets->merge(perProject: $this->perProject(objectService: $objectService, job: $job)),
            'visibility' => ['hidden' => $visibility['hidden'], 'total' => $visibility['total']],
        ];
    }//end checkReadAndRun()

    /**
     * The report's projects split by what the caller may read.
     *
     * @param object               $objectService OpenRegister's ObjectService.
     * @param array<string, mixed> $report        The report.
     *
     * @return array{hidden: int, total: int, visible: array<int, string>}
     */
    private function visibility(object $objectService, array $report): array
    {
        $projects = array_map('strval', array_values((array) ($report['projects'] ?? [])));
        $readable = array_filter(
            $projects,
            fn (string $id): bool => $this->rows->canRead(objectService: $objectService, schema: 'project', id: $id)
        );

        return $this->visibility->split(reportProjects: $projects, readable: array_values($readable));
    }//end visibility()

    /**
     * The report's own fields the page shows.
     *
     * @param array<string, mixed>            $report The report.
     * @param array{id: string, user: string} $caller The report's UUID and the caller.
     *
     * @return array<string, mixed>
     */
    private function header(array $report, array $caller): array
    {
        return [
            'id'          => $caller['id'],
            'title'       => (string) ($report['title'] ?? ''),
            'description' => (string) ($report['description'] ?? ''),
            'display'     => (string) ($report['display'] ?? 'bar'),
            'metric'      => (string) ($report['metric'] ?? 'count'),
            'groupBy'     => (string) ($report['groupBy'] ?? 'status'),
            'isOwner'     => $caller['user'] !== '' && ($report['owner'] ?? '') === $caller['user'],
        ];
    }//end header()

    /**
     * The groups each readable project answers.
     *
     * @param object                                                $objectService OpenRegister's ObjectService.
     * @param array{query: ReportQuery, projects: array<int, string>} $job           The report's query and the projects the caller can read.
     *
     * @return array<int, array<int, array{key: string, value: float}>>
     */
    private function perProject(object $objectService, array $job): array
    {
        $groups = [];
        foreach ($job['projects'] as $projectId) {
            $tasks    = $this->tasks(objectService: $objectService, filters: $job['query']->equalityFilters() + ['project' => $projectId]);
            $params   = $job['query']->parametersFor(projectId: $projectId) + ['projectId' => $projectId];
            $groups[] = $this->tally->group(tasks: $tasks, query: $params);
        }

        return $groups;
    }//end perProject()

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
            filters: $filters + ['_limit' => FlowHistoryService::MAX_ROWS],
            _rbac: true
        );
        if (is_array($results) === true && array_key_exists('results', $results) === true) {
            $results = (array) $results['results'];
        }

        return array_map(fn ($row): array => $this->rows->plainRow(result: $row), (array) $results);
    }//end tasks()
}//end class
