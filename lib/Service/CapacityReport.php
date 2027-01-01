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
use OCP\IL10N;
use OCP\IUserManager;

/**
 * Reads the caller's projects and tasks and hands them to the tally.
 */
class CapacityReport
{
    /**
     * @param OpenRegisterObjects $objects The OpenRegister object service, when installed.
     * @param CapacityTally       $tally   The counts.
     * @param IUserManager        $users   For each person's display name.
     * @param IL10N               $l10n    For the "Unassigned" row's name.
     * @param CapacityReference   $reference Reads the project id of a task.
     */
    public function __construct(
        private readonly OpenRegisterObjects $objects,
        private readonly CapacityTally $tally,
        private readonly IUserManager $users,
        private readonly IL10N $l10n,
        private readonly CapacityReference $reference = new CapacityReference(),
    ) {
    }//end __construct()

    /**
     * The report for one scope of projects.
     *
     * @param CapacityScope     $scope The portfolio and chosen projects.
     * @param DateTimeInterface $now   The moment "today" is taken from.
     *
     * @return array{people: array<int, array<string, mixed>>, projects: array<int, array<string, mixed>>}
     *
     * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
     */
    public function report(CapacityScope $scope, DateTimeInterface $now): array
    {
        $service = $this->objects->objectService();
        if ($service === null) {
            return ['people' => [], 'projects' => []];
        }

        $rows     = new CapacityRows(service: $service);
        $projects = array_values(array_filter($rows->read(schema: 'project', filters: ['status' => 'active']), [$scope, 'includes']));
        $grouped  = $this->tasksByProject(rows: $rows, projects: $projects);
        return [
            'people'   => array_map([$this, 'named'], $this->tally->byPerson(tasksByProject: $grouped, now: $now)),
            'projects' => $this->tally->byProject(tasksByProject: $grouped, now: $now),
        ];
    }//end report()

    /**
     * Each project with its tasks, read in one query over all the projects.
     *
     * @param CapacityRows                     $rows     The reader.
     * @param array<int, array<string, mixed>> $projects The chosen projects.
     *
     * @return array<int, array<string, mixed>>
     */
    private function tasksByProject(CapacityRows $rows, array $projects): array
    {
        if ($projects === []) {
            return [];
        }

        $ids     = array_map(static fn (array $project): string => (string) $project['id'], $projects);
        $grouped = array_fill_keys($ids, []);
        foreach ($rows->read(schema: 'task', filters: ['project' => $ids]) as $task) {
            $grouped[$this->reference->idOf(value: $task['project'] ?? null)][] = $task;
        }

        return array_map(
            static fn (array $project): array => ['project' => $project, 'tasks' => $grouped[(string) $project['id']]],
            $projects
        );
    }//end tasksByProject()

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
        if ($uid !== CapacityTask::UNASSIGNED) {
            $row['name'] = $this->users->getDisplayName($uid) ?? $uid;
        }

        $row['hours'] = (int) round(((float) $row['minutes']) / 60.0);
        return $row;
    }//end named()
}//end class
