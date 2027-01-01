<?php

/**
 * Planninq CapacityReport
 *
 * Answers the capacity report in one response: open work per person and per
 * project, over the caller's active projects, narrowed to one portfolio or to
 * chosen projects. Projects and tasks are read through OpenRegister's object
 * service, so the caller counts only what they may read; CapacityTally adds
 * them up.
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
 * @spec openspec/changes/declarative-pages-g3-2-portfolio/specs/people-capacity/spec.md#scenario-the-endpoint-counts-only-what-the-caller-may-read
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Service;

use DateTimeInterface;
use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCP\IL10N;
use OCP\IUserManager;

/**
 * Reads the caller's projects and tasks and hands them to the tally.
 */
class CapacityReport
{
    /**
     * The register the projects and tasks live in.
     */
    private const REGISTER = 'planninq';

    /**
     * The portfolio filter value for projects without a portfolio.
     */
    public const NO_PORTFOLIO = 'none';

    /**
     * The most rows read per schema in one report.
     */
    private const MAX_ROWS = 5000;

    /**
     * @param OpenRegisterObjects $objects The OpenRegister object service, when installed.
     * @param CapacityTally       $tally   The counts.
     * @param IUserManager        $users   For each person's display name.
     * @param IL10N               $l10n    For the "Unassigned" row's name.
     */
    public function __construct(
        private readonly OpenRegisterObjects $objects,
        private readonly CapacityTally $tally,
        private readonly IUserManager $users,
        private readonly IL10N $l10n,
    ) {
    }//end __construct()

    /**
     * The report for one portfolio and optionally chosen projects.
     *
     * @param string            $portfolio  A portfolio id, `none`, or '' for every project.
     * @param array<int,string> $projectIds Chosen project ids; empty for every project of the portfolio.
     * @param DateTimeInterface $now        The moment "today" is taken from.
     *
     * @return array{people: array<int, array<string, mixed>>, projects: array<int, array<string, mixed>>}
     *
     * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
     */
    public function report(string $portfolio, array $projectIds, DateTimeInterface $now): array
    {
        $service = $this->objects->objectService();
        if ($service === null) {
            return ['people' => [], 'projects' => []];
        }

        $projects = $this->rows(service: $service, schema: 'project', filters: ['status' => 'active']);
        $projects = array_values(
            array_filter(
                $projects,
                fn (array $project): bool => $this->isChosen(project: $project, portfolio: $portfolio, projectIds: $projectIds)
            )
        );

        $tasksByProject = [];
        foreach ($projects as $project) {
            $tasksByProject[] = [
                'project' => $project,
                'tasks'   => $this->rows(service: $service, schema: 'task', filters: ['project' => (string) $project['id']]),
            ];
        }

        return [
            'people'   => array_map(
                fn (array $row): array => $this->named(row: $row),
                $this->tally->byPerson(tasksByProject: $tasksByProject, now: $now)
            ),
            'projects' => $this->tally->byProject(tasksByProject: $tasksByProject, now: $now),
        ];
    }//end report()

    /**
     * A person row with their display name and the time left in whole hours.
     *
     * @param array<string, mixed> $row The tally row.
     *
     * @return array<string, mixed>
     */
    private function named(array $row): array
    {
        $uid         = (string) $row['uid'];
        $row['name'] = $this->l10n->t('Unassigned');
        if ($uid !== CapacityTally::UNASSIGNED) {
            $row['name'] = $this->users->getDisplayName($uid) ?? $uid;
        }

        $row['hours'] = (int) round(((float) $row['minutes']) / 60.0);
        return $row;
    }//end named()

    /**
     * The portfolio id a project belongs to, or ''.
     *
     * @param array<string, mixed> $project The project.
     *
     * @return string
     *
     * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
     */
    public function portfolioOf(array $project): string
    {
        $value = $project['portfolio'] ?? null;
        if (is_array($value) === true) {
            return (string) ($value['id'] ?? ($value['@self']['id'] ?? ''));
        }

        if (is_string($value) === true) {
            return $value;
        }

        return '';
    }//end portfolioOf()

    /**
     * @param array<string, mixed> $project    The project.
     * @param string               $portfolio  The portfolio filter.
     * @param array<int,string>    $projectIds The chosen project ids.
     *
     * @return bool
     */
    private function isChosen(array $project, string $portfolio, array $projectIds): bool
    {
        if ((string) ($project['id'] ?? '') === '') {
            return false;
        }

        if ($portfolio === self::NO_PORTFOLIO && $this->portfolioOf(project: $project) !== '') {
            return false;
        }

        if ($portfolio !== '' && $portfolio !== self::NO_PORTFOLIO && $this->portfolioOf(project: $project) !== $portfolio) {
            return false;
        }

        return $projectIds === [] || in_array((string) $project['id'], $projectIds, true);
    }//end isChosen()

    /**
     * Rows of one schema as plain arrays, read through the object service with the caller's read rights.
     *
     * @param object               $service The OpenRegister ObjectService.
     * @param string               $schema  `project` or `task`.
     * @param array<string, mixed> $filters The filters.
     *
     * @return array<int, array<string, mixed>>
     */
    private function rows(object $service, string $schema, array $filters): array
    {
        $results = $service->searchObjectsBySlug(
            target: new RegisterSchemaSlugs(register: self::REGISTER, schema: $schema),
            filters: array_merge($filters, ['_limit' => self::MAX_ROWS]),
            _rbac: true
        );
        if (is_array($results) === true && array_key_exists('results', $results) === true) {
            $results = (array) $results['results'];
        }

        $rows = [];
        foreach ((array) $results as $result) {
            if (is_object($result) === true && is_callable([$result, 'jsonSerialize']) === true) {
                $result = $result->jsonSerialize();
            }

            if (is_array($result) === false) {
                continue;
            }

            if (isset($result['id']) === false && isset($result['@self']['id']) === true) {
                $result['id'] = $result['@self']['id'];
            }

            $rows[] = $result;
        }

        return $rows;
    }//end rows()
}//end class
