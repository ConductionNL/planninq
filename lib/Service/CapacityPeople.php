<?php

/**
 * Planninq CapacityPeople
 *
 * The rows of the capacity report, one per person, busiest first.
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
 * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Service;

/**
 * Collects open tasks onto their owners' and sharers' rows.
 *
 * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
 */
final class CapacityPeople
{
    /**
     * @var array<string, CapacityPerson>
     */
    private array $people = [];

    /**
     * Count an open task on its owner's row and on the row of everyone it is shared with.
     *
     * @param CapacityTask         $task    The open task.
     * @param array<string, mixed> $project The task's project.
     *
     * @return void
     *
     * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
     */
    public function count(CapacityTask $task, array $project): void
    {
        $this->person(uid: $task->owner())->addOwned(task: $task, project: $project);
        foreach ($task->sharedWithoutOwner() as $uid) {
            $this->person(uid: $uid)->addShared(project: $project);
        }
    }//end count()

    /**
     * The rows busiest first, unassigned last.
     *
     * @return array<int, array<string, mixed>>
     *
     * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
     */
    public function sorted(): array
    {
        $rows = array_values(array_map(static fn (CapacityPerson $person): array => $person->toArray(), $this->people));
        usort($rows, self::compare(...));
        return $rows;
    }//end sorted()

    /**
     * @param string $uid The user id, or the unassigned key.
     *
     * @return CapacityPerson
     */
    private function person(string $uid): CapacityPerson
    {
        if (isset($this->people[$uid]) === false) {
            $this->people[$uid] = new CapacityPerson(person: $uid);
        }

        return $this->people[$uid];
    }//end person()

    /**
     * Unassigned last, then most open first, then by user id.
     *
     * @param array<string, mixed> $a A row.
     * @param array<string, mixed> $b Another row.
     *
     * @return int
     */
    private static function compare(array $a, array $b): int
    {
        $unassigned = (int) ($a['uid'] === CapacityTask::UNASSIGNED) - (int) ($b['uid'] === CapacityTask::UNASSIGNED);
        if ($unassigned !== 0) {
            return $unassigned;
        }

        if ($a['open'] !== $b['open']) {
            return $b['open'] <=> $a['open'];
        }

        return strcmp($a['uid'], $b['uid']);
    }//end compare()
}//end class
