<?php

/**
 * Planninq CapacityPart
 *
 * One person's share of one project: open, overdue, shared and minutes left.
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
 * The counts of one person on one project.
 *
 * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
 */
final class CapacityPart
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
     * @param array<string, mixed> $project The project.
     */
    public function __construct(private readonly array $project)
    {
        $this->minutes = new CapacityMinutes();
    }//end __construct()

    /**
     * Count an open task the person owns.
     *
     * @param CapacityTask $task The task.
     *
     * @return void
     *
     * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
     */
    public function addOwned(CapacityTask $task): void
    {
        $this->open++;
        $this->overdue += (int) $task->isOverdue();
        $this->minutes->add(minutes: ($task->minutes() ?? 0));
    }//end addOwned()

    /**
     * Count an open task shared with the person.
     *
     * @return void
     *
     * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
     */
    public function addShared(): void
    {
        $this->shared++;
    }//end addShared()

    /**
     * The project's title, for ordering.
     *
     * @return string
     *
     * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
     */
    public function title(): string
    {
        return (string) ($this->project['title'] ?? '');
    }//end title()

    /**
     * The row as the endpoint answers it.
     *
     * @return array<string, mixed>
     *
     * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
     */
    public function toArray(): array
    {
        return [
            'id'      => (string) ($this->project['id'] ?? ''),
            'title'   => $this->title(),
            'open'    => $this->open,
            'overdue' => $this->overdue,
            'minutes' => $this->minutes->value(),
            'shared'  => $this->shared,
        ];
    }//end toArray()
}//end class
