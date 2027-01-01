<?php

/**
 * Planninq CapacityTask
 *
 * One task as the capacity report reads it: owner, minutes left and due date.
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

use DateTimeImmutable;

/**
 * One task read against a fixed "today".
 *
 * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
 */
final class CapacityTask
{
    /**
     * Statuses that count as closed.
     */
    public const CLOSED_STATUSES = ['done', 'cancelled'];

    /**
     * The owner key for a task nobody is assigned to.
     */
    public const UNASSIGNED = '';

    /**
     * A task is due soon when it is due today or within this many days.
     */
    public const DUE_SOON_DAYS = 14;

    /**
     * @param array<string, mixed> $task  The task.
     * @param DateTimeImmutable    $today Midnight of today.
     */
    public function __construct(
        private readonly array $task,
        private readonly DateTimeImmutable $today,
    ) {
    }//end __construct()

    /**
     * Whether the task is done or cancelled.
     *
     * @return bool
     *
     * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
     */
    public function isClosed(): bool
    {
        return in_array($this->task['status'] ?? null, self::CLOSED_STATUSES, true);
    }//end isClosed()

    /**
     * The user id the task is assigned to, or the unassigned key.
     *
     * @return string
     *
     * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
     */
    public function owner(): string
    {
        $owner = $this->task['assignedTo'] ?? null;
        if (is_string($owner) === true) {
            return $owner;
        }

        return self::UNASSIGNED;
    }//end owner()

    /**
     * The distinct user ids the task is shared with, leaving out its owner.
     *
     * @return array<int, string>
     *
     * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
     */
    public function sharedWithoutOwner(): array
    {
        $shared = $this->task['sharedWith'] ?? [];
        if (is_array($shared) === false) {
            return [];
        }

        $others = array_unique(array_filter($shared, 'is_string'));
        return array_values(array_diff($others, [self::UNASSIGNED, $this->owner()]));
    }//end sharedWithoutOwner()

    /**
     * Minutes left: the remaining estimate, else the estimate, else null; never below zero.
     *
     * @return int|float|null
     *
     * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
     */
    public function minutes(): int|float|null
    {
        foreach (['remainingEstimate', 'estimatedDuration'] as $field) {
            if ($this->isNumber(value: $this->task[$field] ?? null) === true) {
                return $this->clamped(number: (float) $this->task[$field]);
            }
        }

        return null;
    }//end minutes()

    /**
     * Whole days from today to the due date, counted in the date's own time zone; null without a readable one.
     *
     * @return int|null
     *
     * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
     */
    public function days(): ?int
    {
        $raw = $this->task['dueDate'] ?? null;
        if (is_string($raw) === false || $raw === '') {
            return null;
        }

        try {
            $due = new DateTimeImmutable((new DateTimeImmutable($raw))->format('Y-m-d'), $this->today->getTimezone());
        } catch (\Exception) {
            return null;
        }

        return (int) $this->today->diff($due)->format('%r%a');
    }//end days()

    /**
     * Whether the due date is before today.
     *
     * @return bool
     *
     * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
     */
    public function isOverdue(): bool
    {
        $days = $this->days();
        return $days !== null && $days < 0;
    }//end isOverdue()

    /**
     * Whether the due date is today or within the due-soon window.
     *
     * @return bool
     *
     * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
     */
    public function isDueSoon(): bool
    {
        $days = $this->days();
        return $days !== null && $days >= 0 && $days <= self::DUE_SOON_DAYS;
    }//end isDueSoon()

    /**
     * @param mixed $value A field value.
     *
     * @return bool
     */
    private function isNumber(mixed $value): bool
    {
        return $value !== null && $value !== '' && is_numeric($value) === true;
    }//end isNumber()

    /**
     * A whole number stays an int; nothing goes below zero.
     *
     * @param float $number The value.
     *
     * @return int|float
     */
    private function clamped(float $number): int|float
    {
        if ($number === floor($number)) {
            return max(0, (int) $number);
        }

        return max(0, $number);
    }//end clamped()
}//end class
