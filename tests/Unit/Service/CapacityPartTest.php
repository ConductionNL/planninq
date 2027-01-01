<?php

/**
 * What one project adds up from the tasks it owns and shares.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-g3-2-portfolio/specs/people-capacity/spec.md#scenario-the-endpoint-adds-up-open-work-per-person
 */

declare(strict_types=1);

namespace Unit\Service;

use DateTimeImmutable;
use OCA\Planninq\Service\CapacityPart;
use OCA\Planninq\Service\CapacityTask;
use PHPUnit\Framework\TestCase;

class CapacityPartTest extends TestCase
{
    private DateTimeImmutable $today;

    protected function setUp(): void
    {
        $this->today = new DateTimeImmutable('2027-01-11');
    }

    public function testAProjectWithNoTasksReportsZeroes(): void
    {
        $part = new CapacityPart(['id' => 'p-1', 'title' => 'Website']);

        $this->assertSame(
            ['id' => 'p-1', 'title' => 'Website', 'open' => 0, 'overdue' => 0, 'minutes' => 0, 'shared' => 0],
            $part->toArray()
        );
    }

    public function testOwnedTasksCountOpenOverdueAndMinutes(): void
    {
        $part = new CapacityPart(['id' => 'p-1', 'title' => 'Website']);
        $part->addOwned(new CapacityTask(['remainingEstimate' => 30, 'dueDate' => '2027-01-10'], $this->today));
        $part->addOwned(new CapacityTask(['estimatedDuration' => 60, 'dueDate' => '2027-01-20'], $this->today));
        $part->addOwned(new CapacityTask(['dueDate' => '2027-01-01'], $this->today));

        $this->assertSame(
            ['id' => 'p-1', 'title' => 'Website', 'open' => 3, 'overdue' => 2, 'minutes' => 90, 'shared' => 0],
            $part->toArray()
        );
    }

    public function testASharedTaskOnlyRaisesTheSharedCount(): void
    {
        $part = new CapacityPart(['id' => 'p-1', 'title' => 'Website']);
        $part->addShared();
        $part->addShared();

        $this->assertSame(2, $part->toArray()['shared']);
        $this->assertSame(0, $part->toArray()['open']);
        $this->assertSame(0, $part->toArray()['minutes']);
    }

    public function testAMissingTitleAndIdReadAsEmptyStrings(): void
    {
        $part = new CapacityPart([]);

        $this->assertSame('', $part->title());
        $this->assertSame('', $part->toArray()['id']);
    }
}
