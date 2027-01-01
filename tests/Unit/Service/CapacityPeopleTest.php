<?php

/**
 * How the people collection counts tasks on owners and sharers and orders the rows.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-g3-2-portfolio/specs/people-capacity/spec.md#scenario-the-endpoint-adds-up-open-work-per-person
 */

declare(strict_types=1);

namespace Unit\Service;

use DateTimeImmutable;
use OCA\Planninq\Service\CapacityPeople;
use OCA\Planninq\Service\CapacityTask;
use PHPUnit\Framework\TestCase;

class CapacityPeopleTest extends TestCase
{
    private function task(array $task): CapacityTask
    {
        return new CapacityTask($task, new DateTimeImmutable('2027-01-11'));
    }

    public function testAnOwnerAndASharerAreCountedOnTheirOwnRows(): void
    {
        $people = new CapacityPeople();
        $people->count($this->task(['assignedTo' => 'anna', 'sharedWith' => ['bram'], 'estimatedDuration' => 60]), ['id' => 'p1', 'title' => 'Archive']);

        $rows = $people->sorted();
        $this->assertSame(['anna', 'bram'], array_column($rows, 'uid'));
        $this->assertSame([1, 0], array_column($rows, 'open'));
        $this->assertSame([0, 1], array_column($rows, 'shared'));
        $this->assertSame([60, 0], array_column($rows, 'minutes'));
        $this->assertSame([['id' => 'p1', 'title' => 'Archive', 'open' => 0, 'overdue' => 0, 'minutes' => 0, 'shared' => 1]], $rows[1]['projects']);
    }

    public function testRowsAreBusiestFirstThenByUserIdAndUnassignedLast(): void
    {
        $people  = new CapacityPeople();
        $project = ['id' => 'p1', 'title' => 'Archive'];
        foreach (['', 'zoe', 'zoe', 'bram', 'anna'] as $owner) {
            $people->count($this->task(['assignedTo' => $owner]), $project);
        }

        $this->assertSame(['zoe', 'anna', 'bram', ''], array_column($people->sorted(), 'uid'));
    }

    public function testAPersonsProjectsAreOrderedByTitle(): void
    {
        $people = new CapacityPeople();
        $people->count($this->task(['assignedTo' => 'anna', 'dueDate' => '2027-01-01']), ['id' => 'p2', 'title' => 'Website']);
        $people->count($this->task(['assignedTo' => 'anna']), ['id' => 'p1', 'title' => 'Archive']);

        $row = $people->sorted()[0];
        $this->assertSame(['Archive', 'Website'], array_column($row['projects'], 'title'));
        $this->assertSame([0, 1], array_column($row['projects'], 'overdue'));
        $this->assertSame(2, $row['withoutEstimate']);
    }
}
