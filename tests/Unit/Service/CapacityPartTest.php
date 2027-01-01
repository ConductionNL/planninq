<?php

/**
 * One person's share of one project.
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

    public function testAnOwnedTaskCountsOpenOverdueAndMinutes(): void
    {
        $part = new CapacityPart(['id' => 'p1', 'title' => 'Alpha']);
        $part->addOwned(new CapacityTask(['remainingEstimate' => 30, 'dueDate' => '2027-01-10'], $this->today));
        $part->addOwned(new CapacityTask(['remainingEstimate' => 45, 'dueDate' => '2027-02-01'], $this->today));

        $this->assertSame(
            ['id' => 'p1', 'title' => 'Alpha', 'open' => 2, 'overdue' => 1, 'minutes' => 75, 'shared' => 0],
            $part->toArray()
        );
    }

    public function testATaskWithoutAnEstimateAddsNoMinutes(): void
    {
        $part = new CapacityPart(['id' => 'p1', 'title' => 'Alpha']);
        $part->addOwned(new CapacityTask([], $this->today));

        $this->assertSame(1, $part->toArray()['open']);
        $this->assertSame(0, $part->toArray()['minutes']);
    }

    public function testASharedTaskOnlyRaisesTheSharedCount(): void
    {
        $part = new CapacityPart(['id' => 'p1', 'title' => 'Alpha']);
        $part->addShared();
        $part->addShared();

        $row = $part->toArray();
        $this->assertSame(2, $row['shared']);
        $this->assertSame(0, $row['open']);
    }

    public function testAMissingIdAndTitleReadAsEmptyStrings(): void
    {
        $part = new CapacityPart([]);

        $this->assertSame('', $part->title());
        $this->assertSame('', $part->toArray()['id']);
    }
}
