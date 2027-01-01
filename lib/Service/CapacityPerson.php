<?php

/**
 * Planninq CapacityPerson
 *
 * One person's row of the capacity report.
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
 * The counts of one person across projects.
 *
 * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
 */
final class CapacityPerson
{
    /**
     * Open tasks.
     *
     * @var int
     */
    private int $open = 0;

    /**
     * Open tasks due before today.
     *
     * @var int
     */
    private int $overdue = 0;

    /**
     * Open tasks without an estimate.
     *
     * @var int
     */
    private int $withoutEstimate = 0;

    /**
     * Open tasks due within the window.
     *
     * @var int
     */
    private int $dueSoon = 0;

    /**
     * Open tasks shared with the person.
     *
     * @var int
     */
    private int $shared = 0;

    /**
     * Minutes left on open tasks.
     *
     * @var CapacityMinutes
     */
    private CapacityMinutes $minutes;

    /**
     * @var array<string, CapacityPart>
     */
    private array $parts = [];

    /**
     * @param string $person The user id, or the unassigned key.
     */
    public function __construct(private readonly string $person)
    {
        $this->minutes = new CapacityMinutes();
    }//end __construct()

    /**
     * Count an open task the person owns.
     *
     * @param CapacityTask         $task    The task.
     * @param array<string, mixed> $project The task's project.
     *
     * @return void
     *
     * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
     */
    public function addOwned(CapacityTask $task, array $project): void
    {
        $this->open++;
        $this->overdue += (int) $task->isOverdue();
        $this->dueSoon += (int) $task->isDueSoon();
        $this->addMinutes(minutes: $task->minutes());
        $this->part(project: $project)->addOwned(task: $task);
    }//end addOwned()

    /**
     * Count an open task shared with the person.
     *
     * @param array<string, mixed> $project The task's project.
     *
     * @return void
     *
     * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
     */
    public function addShared(array $project): void
    {
        $this->shared++;
        $this->part(project: $project)->addShared();
    }//end addShared()

    /**
     * The row as the endpoint answers it, its projects by title.
     *
     * @return array<string, mixed>
     *
     * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
     */
    public function toArray(): array
    {
        return [
            'uid'             => $this->person,
            'open'            => $this->open,
            'overdue'         => $this->overdue,
            'minutes'         => $this->minutes->value(),
            'withoutEstimate' => $this->withoutEstimate,
            'dueSoon'         => $this->dueSoon,
            'shared'          => $this->shared,
            'projects'        => $this->projects(),
        ];
    }//end toArray()

    /**
     * @param int|float|null $minutes The task's minutes left.
     *
     * @return void
     */
    private function addMinutes(int|float|null $minutes): void
    {
        if ($minutes === null) {
            $this->withoutEstimate++;
            return;
        }

        $this->minutes->add(minutes: $minutes);
    }//end addMinutes()

    /**
     * @param array<string, mixed> $project The project.
     *
     * @return CapacityPart
     */
    private function part(array $project): CapacityPart
    {
        $id = (string) ($project['id'] ?? '');
        if (isset($this->parts[$id]) === false) {
            $this->parts[$id] = new CapacityPart(project: $project);
        }

        return $this->parts[$id];
    }//end part()

    /**
     * @return array<int, array<string, mixed>>
     */
    private function projects(): array
    {
        $parts = array_values($this->parts);
        usort($parts, static fn (CapacityPart $a, CapacityPart $b): int => strcmp($a->title(), $b->title()));
        return array_map(static fn (CapacityPart $part): array => $part->toArray(), $parts);
    }//end projects()
}//end class
