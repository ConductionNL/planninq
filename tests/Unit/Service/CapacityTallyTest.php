<?php

/**
 * How the capacity tally adds up open work per person across projects.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-g3-2-portfolio/specs/people-capacity/spec.md#scenario-the-endpoint-adds-up-open-work-per-person
 */

declare(strict_types=1);

namespace Unit\Service;

use DateTimeImmutable;
use OCA\Planninq\Service\CapacityTally;
use PHPUnit\Framework\TestCase;

class CapacityTallyTest extends TestCase
{
    private CapacityTally $tally;

    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->tally = new CapacityTally();
        $this->now   = new DateTimeImmutable('2027-01-11 15:30:00');
    }

    public function testOpenWorkIsCountedPerPersonWithABreakdownPerProject(): void
    {
        $rows = $this->tally->byPerson(
            [
                ['project' => ['id' => 'p2', 'title' => 'Website'], 'tasks' => [
                    ['status' => 'todo', 'assignedTo' => 'anna', 'dueDate' => '2027-01-05', 'estimatedDuration' => 60],
                    ['status' => 'done', 'assignedTo' => 'anna'],
                ]],
                ['project' => ['id' => 'p1', 'title' => 'Archive'], 'tasks' => [
                    ['status' => 'doing', 'assignedTo' => 'anna', 'remainingEstimate' => 30, 'estimatedDuration' => 90],
                    ['status' => 'todo', 'assignedTo' => 'anna', 'dueDate' => '2027-01-20'],
                ]],
            ],
            $this->now
        );

        $this->assertCount(1, $rows);
        $anna = $rows[0];
        $this->assertSame('anna', $anna['uid']);
        $this->assertSame(3, $anna['open']);
        $this->assertSame(1, $anna['overdue']);
        $this->assertSame(90, $anna['minutes']);
        $this->assertSame(1, $anna['withoutEstimate']);
        $this->assertSame(1, $anna['dueSoon']);
        $this->assertSame(['Archive', 'Website'], array_column($anna['projects'], 'title'));
        $this->assertSame([2, 1], array_column($anna['projects'], 'open'));
        $this->assertSame([0, 1], array_column($anna['projects'], 'overdue'));
        $this->assertSame([30, 60], array_column($anna['projects'], 'minutes'));
    }

    public function testSharedTasksCountOnTheSharedPersonButNotTheOwner(): void
    {
        $rows = $this->tally->byPerson(
            [['project' => ['id' => 'p1', 'title' => 'Archive'], 'tasks' => [
                ['status' => 'todo', 'assignedTo' => 'anna', 'sharedWith' => ['anna', 'bram', 'bram', '', 7]],
            ]]],
            $this->now
        );

        $byUid = array_column($rows, null, 'uid');
        $this->assertSame(0, $byUid['anna']['shared']);
        $this->assertSame(1, $byUid['bram']['shared']);
        $this->assertSame(0, $byUid['bram']['open']);
        $this->assertSame(1, $byUid['bram']['projects'][0]['shared']);
    }

    public function testRowsAreBusiestFirstWithUnassignedLast(): void
    {
        $rows = $this->tally->byPerson(
            [['project' => ['id' => 'p1', 'title' => 'Archive'], 'tasks' => [
                ['status' => 'todo'],
                ['status' => 'todo'],
                ['status' => 'todo'],
                ['status' => 'todo', 'assignedTo' => 'cees'],
                ['status' => 'todo', 'assignedTo' => 'bram'],
                ['status' => 'todo', 'assignedTo' => 'bram'],
                ['status' => 'todo', 'assignedTo' => 'anna'],
            ]]],
            $this->now
        );

        $this->assertSame(['bram', 'anna', 'cees', CapacityTally::UNASSIGNED], array_column($rows, 'uid'));
        $this->assertSame(3, $rows[3]['open']);
    }

    public function testTheDueSoonWindowIsTodayUpToFourteenDays(): void
    {
        $today = new DateTimeImmutable('2027-01-11');
        $this->assertSame(0, $this->tally->daysUntilDue(['dueDate' => '2027-01-11T23:00:00'], $today));
        $this->assertSame(14, $this->tally->daysUntilDue(['dueDate' => '2027-01-25'], $today));
        $this->assertNull($this->tally->daysUntilDue(['dueDate' => 'not a date'], $today));
        $this->assertNull($this->tally->daysUntilDue([], $today));

        $rows = $this->tally->byPerson(
            [['project' => ['id' => 'p1', 'title' => 'A'], 'tasks' => [
                ['status' => 'todo', 'assignedTo' => 'anna', 'dueDate' => '2027-01-25'],
                ['status' => 'todo', 'assignedTo' => 'anna', 'dueDate' => '2027-01-26'],
            ]]],
            $this->now
        );
        $this->assertSame(1, $rows[0]['dueSoon']);
    }

    public function testRemainingMinutesPrefersTheRemainingEstimateAndNeverGoesBelowZero(): void
    {
        $this->assertSame(20, $this->tally->remainingMinutes(['remainingEstimate' => 20, 'estimatedDuration' => 60]));
        $this->assertSame(60, $this->tally->remainingMinutes(['remainingEstimate' => '', 'estimatedDuration' => '60']));
        $this->assertSame(0, $this->tally->remainingMinutes(['remainingEstimate' => -5]));
        $this->assertNull($this->tally->remainingMinutes(['estimatedDuration' => 'soon']));
    }

    public function testProjectRowsCountMembersOpenAndOverdue(): void
    {
        $rows = $this->tally->byProject(
            [
                ['project' => ['id' => 'p1', 'title' => 'Archive', 'members' => ['anna', 'bram']], 'tasks' => [
                    ['status' => 'todo', 'dueDate' => '2027-01-01'],
                    ['status' => 'doing'],
                    ['status' => 'done', 'dueDate' => '2027-01-01'],
                ]],
                ['project' => ['id' => 'p2', 'title' => 'Website'], 'tasks' => []],
            ],
            $this->now
        );

        $this->assertSame(
            [
                ['id' => 'p1', 'title' => 'Archive', 'icon' => '', 'members' => 2, 'open' => 2, 'overdue' => 1, 'total' => 3],
                ['id' => 'p2', 'title' => 'Website', 'icon' => '', 'members' => 0, 'open' => 0, 'overdue' => 0, 'total' => 0],
            ],
            $rows
        );
    }
}
