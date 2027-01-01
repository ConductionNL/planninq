<?php

/**
 * What one person adds up from the tasks they own and share, with the split per project.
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

    public function testAPersonWithNoTasksReportsZeroes(): void
    {
        $this->assertSame(
            [
                'uid'             => 'anna',
                'open'            => 0,
                'overdue'         => 0,
                'minutes'         => 0,
                'withoutEstimate' => 0,
                'dueSoon'         => 0,
                'shared'          => 0,
                'projects'        => [],
            ],
            (new CapacityPerson('anna'))->toArray()
        );
    }

    public function testOwnedTasksAreCountedPerFigure(): void
    {
        $person = new CapacityPerson('anna');
        $project = ['id' => 'p-1', 'title' => 'Website'];
        $person->addOwned(new CapacityTask(['remainingEstimate' => 30, 'dueDate' => '2027-01-10'], $this->today), $project);
        $person->addOwned(new CapacityTask(['estimatedDuration' => 60, 'dueDate' => '2027-01-15'], $this->today), $project);
        $person->addOwned(new CapacityTask(['dueDate' => '2027-03-01'], $this->today), $project);

        $result = $person->toArray();

        $this->assertSame(3, $result['open']);
        $this->assertSame(1, $result['overdue']);
        $this->assertSame(1, $result['dueSoon']);
        $this->assertSame(90, $result['minutes']);
        $this->assertSame(1, $result['withoutEstimate']);
    }

    public function testProjectsAreSplitAndSortedByTitle(): void
    {
        $person = new CapacityPerson('anna');
        $person->addOwned(new CapacityTask(['estimatedDuration' => 10], $this->today), ['id' => 'p-2', 'title' => 'Zebra']);
        $person->addOwned(new CapacityTask(['estimatedDuration' => 20], $this->today), ['id' => 'p-1', 'title' => 'Apple']);
        $person->addOwned(new CapacityTask(['estimatedDuration' => 5], $this->today), ['id' => 'p-2', 'title' => 'Zebra']);

        $projects = $person->toArray()['projects'];

        $this->assertSame(['Apple', 'Zebra'], array_column($projects, 'title'));
        $this->assertSame([1, 2], array_column($projects, 'open'));
        $this->assertSame([20, 15], array_column($projects, 'minutes'));
    }

    public function testASharedTaskCountsAsSharedAndNotAsOpenWork(): void
    {
        $person = new CapacityPerson('bram');
        $person->addShared(['id' => 'p-1', 'title' => 'Website']);

        $result = $person->toArray();

        $this->assertSame(1, $result['shared']);
        $this->assertSame(0, $result['open']);
        $this->assertSame(1, $result['projects'][0]['shared']);
    }
}
