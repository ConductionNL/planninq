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
    public const CLOSED_STATUSES = ['done', 'cancelled'];

    /**
     * The row key for tasks nobody is assigned to.
     */
    public const UNASSIGNED = '';

    /**
     * A task is due soon when it is due today or within this many days.
     */
    public const DUE_SOON_DAYS = 14;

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
        $today  = new DateTimeImmutable($now->format('Y-m-d'));
        $people = [];
        foreach ($tasksByProject as $entry) {
            foreach (($entry['tasks'] ?? []) as $task) {
                if (is_array($task) === false || $this->isClosed(task: $task) === true) {
                    continue;
                }

                $owner = $this->ownerOf(task: $task);
                $this->countOwned(people: $people, project: $entry['project'], task: $task, owner: $owner, today: $today);
                $this->countShared(people: $people, project: $entry['project'], task: $task, owner: $owner);
            }
        }

        return $this->sorted(people: $people);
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
        $today = new DateTimeImmutable($now->format('Y-m-d'));
        $rows  = [];
        foreach ($tasksByProject as $entry) {
            $project = (array) ($entry['project'] ?? []);
            $tasks   = array_filter((array) ($entry['tasks'] ?? []), 'is_array');
            $open    = 0;
            $overdue = 0;
            foreach ($tasks as $task) {
                if ($this->isClosed(task: $task) === true) {
                    continue;
                }

                $open++;
                $days = $this->daysUntilDue(task: $task, today: $today);
                if ($days !== null && $days < 0) {
                    $overdue++;
                }
            }

            $members = 0;
            if (is_array($project['members'] ?? null) === true) {
                $members = count($project['members']);
            }

            $rows[] = [
                'id'      => (string) ($project['id'] ?? ''),
                'title'   => (string) ($project['title'] ?? ''),
                'icon'    => (string) ($project['icon'] ?? ''),
                'members' => $members,
                'open'    => $open,
                'overdue' => $overdue,
                'total'   => count($tasks),
            ];
        }//end foreach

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
        foreach (['remainingEstimate', 'estimatedDuration'] as $field) {
            $value = $task[$field] ?? null;
            if ($value !== null && $value !== '' && is_numeric($value) === true) {
                $number = (float) $value;
                if ($number === floor($number)) {
                    return max(0, (int) $number);
                }

                return max(0, $number);
            }
        }

        return null;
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
        $raw = $task['dueDate'] ?? null;
        if (is_string($raw) === false || $raw === '') {
            return null;
        }

        $stamp = strtotime($raw);
        if ($stamp === false) {
            return null;
        }

        $due = new DateTimeImmutable(date('Y-m-d', $stamp));
        return (int) round(($due->getTimestamp() - $today->getTimestamp()) / 86400);
    }//end daysUntilDue()

    /**
     * @param array<string, mixed> $task The task.
     *
     * @return bool
     */
    private function isClosed(array $task): bool
    {
        return in_array($task['status'] ?? null, self::CLOSED_STATUSES, true);
    }//end isClosed()

    /**
     * @param array<string, mixed> $task The task.
     *
     * @return string
     */
    private function ownerOf(array $task): string
    {
        $owner = $task['assignedTo'] ?? null;
        if (is_string($owner) === true && $owner !== '') {
            return $owner;
        }

        return self::UNASSIGNED;
    }//end ownerOf()

    /**
     * Count an open task on its owner's row and project part.
     *
     * @param array<string, array<string, mixed>> $people  The rows so far, by user id.
     * @param array<string, mixed>                $project The task's project.
     * @param array<string, mixed>                $task    The task.
     * @param string                              $owner   The owner's user id.
     * @param DateTimeImmutable                   $today   Midnight of today.
     *
     * @return void
     */
    private function countOwned(array &$people, array $project, array $task, string $owner, DateTimeImmutable $today): void
    {
        $this->ensurePart(people: $people, uid: $owner, project: $project);
        $partId  = (string) ($project['id'] ?? '');
        $minutes = $this->remainingMinutes(task: $task);
        $days    = $this->daysUntilDue(task: $task, today: $today);

        $people[$owner]['open']++;
        $people[$owner]['projects'][$partId]['open']++;
        if ($days !== null && $days < 0) {
            $people[$owner]['overdue']++;
            $people[$owner]['projects'][$partId]['overdue']++;
        }

        if ($minutes === null) {
            $people[$owner]['withoutEstimate']++;
        }

        if ($minutes !== null) {
            $people[$owner]['minutes'] += $minutes;
            $people[$owner]['projects'][$partId]['minutes'] += $minutes;
        }

        if ($days !== null && $days >= 0 && $days <= self::DUE_SOON_DAYS) {
            $people[$owner]['dueSoon']++;
        }
    }//end countOwned()

    /**
     * Count an open task as shared on the row of everyone it is shared with, except its owner.
     *
     * @param array<string, array<string, mixed>> $people  The rows so far, by user id.
     * @param array<string, mixed>                $project The task's project.
     * @param array<string, mixed>                $task    The task.
     * @param string                              $owner   The owner's user id.
     *
     * @return void
     */
    private function countShared(array &$people, array $project, array $task, string $owner): void
    {
        $shared = $task['sharedWith'] ?? [];
        if (is_array($shared) === false) {
            return;
        }

        $partId = (string) ($project['id'] ?? '');
        foreach (array_unique(array_filter($shared, 'is_string')) as $uid) {
            if ($uid === '' || $uid === $owner) {
                continue;
            }

            $this->ensurePart(people: $people, uid: $uid, project: $project);
            $people[$uid]['shared']++;
            $people[$uid]['projects'][$partId]['shared']++;
        }
    }//end countShared()

    /**
     * Make sure a person's row and its part for a project exist.
     *
     * @param array<string, array<string, mixed>> $people  The rows so far, by user id.
     * @param string                              $uid     The user id.
     * @param array<string, mixed>                $project The project.
     *
     * @return void
     */
    private function ensurePart(array &$people, string $uid, array $project): void
    {
        if (isset($people[$uid]) === false) {
            $people[$uid] = [
                'uid'             => $uid,
                'open'            => 0,
                'overdue'         => 0,
                'minutes'         => 0,
                'withoutEstimate' => 0,
                'dueSoon'         => 0,
                'shared'          => 0,
                'projects'        => [],
            ];
        }

        $partId = (string) ($project['id'] ?? '');
        if (isset($people[$uid]['projects'][$partId]) === false) {
            $people[$uid]['projects'][$partId] = [
                'id'      => $partId,
                'title'   => (string) ($project['title'] ?? ''),
                'open'    => 0,
                'overdue' => 0,
                'minutes' => 0,
                'shared'  => 0,
            ];
        }
    }//end ensurePart()

    /**
     * Rows busiest first, unassigned last; each row's projects by title.
     *
     * @param array<string, array<string, mixed>> $people The rows by user id.
     *
     * @return array<int, array<string, mixed>>
     */
    private function sorted(array $people): array
    {
        $rows = [];
        foreach ($people as $row) {
            $projects = array_values($row['projects']);
            usort($projects, static fn (array $a, array $b): int => strcmp($a['title'], $b['title']));
            $row['projects'] = $projects;
            $rows[]          = $row;
        }

        usort(
            $rows,
            static function (array $a, array $b): int {
                $unassigned = (int) ($a['uid'] === self::UNASSIGNED) - (int) ($b['uid'] === self::UNASSIGNED);
                if ($unassigned !== 0) {
                    return $unassigned;
                }

                if ($a['open'] !== $b['open']) {
                    return $b['open'] <=> $a['open'];
                }

                return strcmp($a['uid'], $b['uid']);
            }
        );

        return $rows;
    }//end sorted()
}//end class
