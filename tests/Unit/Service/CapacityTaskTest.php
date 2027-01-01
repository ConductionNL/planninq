<?php

/**
 * How one task reads its owner, minutes left and due date.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-g3-2-portfolio/specs/people-capacity/spec.md#scenario-the-endpoint-adds-up-open-work-per-person
 */

declare(strict_types=1);

namespace Unit\Service;

use DateTimeImmutable;
use OCA\Planninq\Service\CapacityTask;
use PHPUnit\Framework\TestCase;

class CapacityTaskTest extends TestCase
{
    private DateTimeImmutable $today;

    protected function setUp(): void
    {
        $this->today = new DateTimeImmutable('2027-01-11');
    }

    public function testClosedStatusesAreClosed(): void
    {
        $this->assertTrue((new CapacityTask(['status' => 'done'], $this->today))->isClosed());
        $this->assertTrue((new CapacityTask(['status' => 'cancelled'], $this->today))->isClosed());
        $this->assertFalse((new CapacityTask(['status' => 'doing'], $this->today))->isClosed());
    }

    public function testTheOwnerIsTheAssigneeOrUnassigned(): void
    {
        $this->assertSame('anna', (new CapacityTask(['assignedTo' => 'anna'], $this->today))->owner());
        $this->assertSame(CapacityTask::UNASSIGNED, (new CapacityTask(['assignedTo' => null], $this->today))->owner());
    }

    public function testSharedWithLeavesOutTheOwnerDuplicatesAndNonStrings(): void
    {
        $task = new CapacityTask(['assignedTo' => 'anna', 'sharedWith' => ['anna', 'bram', 'bram', '', 7]], $this->today);
        $this->assertSame(['bram'], $task->sharedWithoutOwner());
        $this->assertSame([], (new CapacityTask(['sharedWith' => 'bram'], $this->today))->sharedWithoutOwner());
    }

    public function testMinutesPreferTheRemainingEstimateAndStayAboveZero(): void
    {
        $this->assertSame(30, (new CapacityTask(['remainingEstimate' => 30, 'estimatedDuration' => 90], $this->today))->minutes());
        $this->assertSame(90, (new CapacityTask(['remainingEstimate' => '', 'estimatedDuration' => '90'], $this->today))->minutes());
        $this->assertSame(0, (new CapacityTask(['estimatedDuration' => -5], $this->today))->minutes());
        $this->assertSame(1.5, (new CapacityTask(['estimatedDuration' => 1.5], $this->today))->minutes());
        $this->assertNull((new CapacityTask(['estimatedDuration' => 'soon'], $this->today))->minutes());
    }

    public function testOverdueAndDueSoonFollowTheDueDate(): void
    {
        $this->assertTrue((new CapacityTask(['dueDate' => '2027-01-10'], $this->today))->isOverdue());
        $this->assertFalse((new CapacityTask(['dueDate' => '2027-01-11'], $this->today))->isOverdue());
        $this->assertTrue((new CapacityTask(['dueDate' => '2027-01-11'], $this->today))->isDueSoon());
        $this->assertTrue((new CapacityTask(['dueDate' => '2027-01-25'], $this->today))->isDueSoon());
        $this->assertFalse((new CapacityTask(['dueDate' => '2027-01-26'], $this->today))->isDueSoon());
        $this->assertFalse((new CapacityTask([], $this->today))->isDueSoon());
    }

    public function testADueDateIsReadInItsOwnTimeZone(): void
    {
        $today = new DateTimeImmutable('2027-01-11', new \DateTimeZone('Europe/Amsterdam'));
        $this->assertSame(0, (new CapacityTask(['dueDate' => '2027-01-11T23:30:00+00:00'], $today))->days());
        $this->assertSame(-1, (new CapacityTask(['dueDate' => '2027-01-10T23:30:00+00:00'], $today))->days());
    }

    public function testAnUnreadableDueDateHasNoDays(): void
    {
        $this->assertNull((new CapacityTask(['dueDate' => 'not a date'], $this->today))->days());
        $this->assertNull((new CapacityTask(['dueDate' => ''], $this->today))->days());
    }
}
