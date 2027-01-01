<?php

/**
 * Planninq CapacityTally
 *
 * Adds up open work per person across projects, on the server: open tasks,
 * overdue tasks, minutes left, tasks without an estimate, tasks due within
 * fourteen days, and tasks shared with a person who does not own them, each
 * with a breakdown per project. The same counts the Portfolio page used to
 * compute in the browser (src/utils/portfolioHelpers.js), so the capacity
 * endpoint can answer them in one response.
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
 * @spec openspec/changes/declarative-pages-g3-2-portfolio/specs/people-capacity/spec.md#scenario-the-endpoint-adds-up-open-work-per-person
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Service;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * Pure tally of open work per person; reads nothing itself.
 */
class CapacityTally
{
    /**
     * Statuses that count as closed.
     */
    public const CLOSED_STATUSES = CapacityTask::CLOSED_STATUSES;

    /**
     * The row key for tasks nobody is assigned to.
     */
    public const UNASSIGNED = CapacityTask::UNASSIGNED;

    /**
     * A task is due soon when it is due today or within this many days.
     */
    public const DUE_SOON_DAYS = CapacityTask::DUE_SOON_DAYS;

    /**
     * Open work per person across the given projects.
     *
     * @param array<int, array<string, mixed>> $tasksByProject Each entry has `project` and its `tasks`.
     * @param DateTimeInterface                $now            The moment "today" is taken from.
     *
     * @return array<int, array<string, mixed>> One row per person, busiest first, unassigned last.
     *
     * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
     */
    public function byPerson(array $tasksByProject, DateTimeInterface $now): array
    {
        $today  = $this->midnight(now: $now);
        $people = new CapacityPeople();
        foreach ($tasksByProject as $entry) {
            foreach ($this->tasksOf(entry: $entry, today: $today) as $task) {
                if ($task->isClosed() === false) {
                    $people->count(task: $task, project: (array) ($entry['project'] ?? []));
                }
            }
        }

        return $people->sorted();
    }//end byPerson()

    /**
     * Open work per project: members, open, overdue and all tasks, in the order given.
     *
     * @param array<int, array<string, mixed>> $tasksByProject Each entry has `project` and its `tasks`.
     * @param DateTimeInterface                $now            The moment "today" is taken from.
     *
     * @return array<int, array<string, mixed>> One row per project.
     *
     * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
     */
    public function byProject(array $tasksByProject, DateTimeInterface $now): array
    {
        $today = $this->midnight(now: $now);
        $rows  = [];
        foreach ($tasksByProject as $entry) {
            $rows[] = $this->projectRow(entry: $entry, today: $today);
        }

        return $rows;
    }//end byProject()

    /**
     * Minutes left on a task: the remaining estimate, else the estimate, else null.
     *
     * @param array<string, mixed> $task The task.
     *
     * @return int|float|null
     *
     * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
     */
    public function remainingMinutes(array $task): int|float|null
    {
        return (new CapacityTask(task: $task, today: new DateTimeImmutable('today')))->minutes();
    }//end remainingMinutes()

    /**
     * Whole days from today to the task's due date, or null without a readable due date.
     *
     * @param array<string, mixed> $task  The task.
     * @param DateTimeImmutable    $today Midnight of today.
     *
     * @return int|null
     *
     * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
     */
    public function daysUntilDue(array $task, DateTimeImmutable $today): ?int
    {
        return (new CapacityTask(task: $task, today: $today))->days();
    }//end daysUntilDue()

    /**
     * @param DateTimeInterface $now The moment "today" is taken from.
     *
     * @return DateTimeImmutable
     */
    private function midnight(DateTimeInterface $now): DateTimeImmutable
    {
        return new DateTimeImmutable($now->format('Y-m-d'), $now->getTimezone());
    }//end midnight()

    /**
     * The entry's tasks, leaving out anything that is not a task array.
     *
     * @param array<string, mixed> $entry `project` and its `tasks`.
     * @param DateTimeImmutable    $today Midnight of today.
     *
     * @return array<int, CapacityTask>
     */
    private function tasksOf(array $entry, DateTimeImmutable $today): array
    {
        $tasks = array_filter((array) ($entry['tasks'] ?? []), 'is_array');
        return array_values(array_map(static fn (array $task): CapacityTask => new CapacityTask(task: $task, today: $today), $tasks));
    }//end tasksOf()

    /**
     * @param array<string, mixed> $project The project.
     *
     * @return int
     */
    private function memberCount(array $project): int
    {
        if (is_array($project['members'] ?? null) === true) {
            return count($project['members']);
        }

        return 0;
    }//end memberCount()

    /**
     * The per-project row: identity, members and the task counts.
     *
     * @param array<string, mixed> $entry `project` and its `tasks`.
     * @param DateTimeImmutable    $today Midnight of today.
     *
     * @return array<string, mixed>
     */
    private function projectRow(array $entry, DateTimeImmutable $today): array
    {
        $project = (array) ($entry['project'] ?? []);
        $tasks   = $this->tasksOf(entry: $entry, today: $today);
        $open    = array_filter($tasks, static fn (CapacityTask $task): bool => $task->isClosed() === false);
        return [
            'id'      => (string) ($project['id'] ?? ''),
            'title'   => (string) ($project['title'] ?? ''),
            'icon'    => (string) ($project['icon'] ?? ''),
            'members' => $this->memberCount(project: $project),
            'open'    => count($open),
            'overdue' => count(array_filter($open, static fn (CapacityTask $task): bool => $task->isOverdue())),
            'total'   => count($tasks),
        ];
    }//end projectRow()
}//end class
