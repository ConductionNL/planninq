<?php

/**
 * One person's row of the capacity report.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-g3-2-portfolio/specs/people-capacity/spec.md#scenario-the-endpoint-adds-up-open-work-per-person
 */

declare(strict_types=1);

namespace Unit\Service;

use DateTimeImmutable;
use OCA\Planninq\Service\CapacityPerson;
use OCA\Planninq\Service\CapacityTask;
use PHPUnit\Framework\TestCase;

class CapacityPersonTest extends TestCase
{
    private DateTimeImmutable $today;

    protected function setUp(): void
    {
        $this->today = new DateTimeImmutable('2027-01-11');
    }

    public function testOwnedTasksAddUpAcrossProjects(): void
    {
        $person = new CapacityPerson('anna');
        $person->addOwned(new CapacityTask(['remainingEstimate' => 60, 'dueDate' => '2027-01-10'], $this->today), ['id' => 'p1', 'title' => 'Alpha']);
        $person->addOwned(new CapacityTask(['remainingEstimate' => 30, 'dueDate' => '2027-01-20'], $this->today), ['id' => 'p2', 'title' => 'Beta']);

        $row = $person->toArray();
        $this->assertSame('anna', $row['uid']);
        $this->assertSame(2, $row['open']);
        $this->assertSame(1, $row['overdue']);
        $this->assertSame(1, $row['dueSoon']);
        $this->assertSame(90, $row['minutes']);
        $this->assertSame(0, $row['withoutEstimate']);
    }

    public function testATaskWithoutAnEstimateIsCountedApart(): void
    {
        $person = new CapacityPerson('anna');
        $person->addOwned(new CapacityTask([], $this->today), ['id' => 'p1', 'title' => 'Alpha']);

        $row = $person->toArray();
        $this->assertSame(1, $row['withoutEstimate']);
        $this->assertSame(0, $row['minutes']);
    }

    public function testTheProjectLinesAreOrderedByTitleAndMergePerProject(): void
    {
        $person = new CapacityPerson('anna');
        $person->addOwned(new CapacityTask([], $this->today), ['id' => 'p2', 'title' => 'Beta']);
        $person->addOwned(new CapacityTask([], $this->today), ['id' => 'p1', 'title' => 'Alpha']);
        $person->addShared(['id' => 'p2', 'title' => 'Beta']);

        $lines = $person->toArray()['projects'];
        $this->assertSame(['Alpha', 'Beta'], array_column($lines, 'title'));
        $this->assertSame([0, 1], array_column($lines, 'shared'));
        $this->assertSame([1, 1], array_column($lines, 'open'));
        $this->assertSame(1, $person->toArray()['shared']);
    }
}
