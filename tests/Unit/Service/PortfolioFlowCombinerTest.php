<?php

/**
 * The flow of several projects added up into one.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-g3-2-portfolio-flow/specs/flow-metrics/spec.md#scenario-the-endpoint-adds-the-projects-flow-up
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\Planninq\Service\FlowReplay;
use OCA\Planninq\Service\PortfolioFlowCombiner;
use PHPUnit\Framework\TestCase;

class PortfolioFlowCombinerTest extends TestCase
{
    private function combiner(): PortfolioFlowCombiner
    {
        return new PortfolioFlowCombiner(replay: new FlowReplay());
    }

    /**
     * @return array<string,mixed>
     */
    private function projectA(): array
    {
        return [
            'columns'        => [['id' => 'a-todo', 'title' => 'To do'], ['id' => 'a-done', 'title' => 'Done']],
            'days'           => [
                ['date' => '2027-01-02', 'counts' => ['a-todo' => 2, 'a-done' => 1]],
                ['date' => '2027-01-01', 'counts' => ['a-todo' => 3, 'a-done' => 0]],
            ],
            'finished'       => [
                ['id' => 't1', 'leadDays' => 4, 'cycleDays' => 2, 'estimated' => true],
                ['id' => 't2', 'leadDays' => 6, 'cycleDays' => 5, 'estimated' => false],
                ['id' => 't3', 'leadDays' => 2, 'cycleDays' => 1, 'estimated' => true],
            ],
            'withoutHistory' => 1,
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private function projectB(): array
    {
        return [
            'columns'        => [['id' => 'b-todo', 'title' => 'To do'], ['id' => 'b-review', 'title' => 'Review']],
            'days'           => [['date' => '2027-01-02', 'counts' => ['b-todo' => 4, 'b-review' => 1, 'gone' => 2]]],
            'finished'       => [['id' => 't4', 'leadDays' => 8, 'cycleDays' => 3, 'estimated' => true], ['id' => 't5', 'leadDays' => 3, 'cycleDays' => 2, 'estimated' => false]],
            'withoutHistory' => 2,
        ];
    }

    public function testColumnsAreUnitedByTitleInTheOrderTheyComeIn(): void
    {
        $flow = $this->combiner()->combine(projects: [$this->projectA(), $this->projectB()]);

        $this->assertSame(['To do', 'Done', 'Review'], array_column($flow['columns'], 'title'));
        $this->assertSame(['To do', 'Done', 'Review'], array_column($flow['columns'], 'id'));
    }

    public function testDaysAreSortedAndCountsAreAddedPerColumnTitle(): void
    {
        $flow = $this->combiner()->combine(projects: [$this->projectA(), $this->projectB()]);

        $this->assertSame('2027-01-01', $flow['days'][0]['date']);
        $this->assertSame(['To do' => 3, 'Done' => 0], $flow['days'][0]['counts']);
        $this->assertSame(['To do' => 6, 'Done' => 1, 'Review' => 1, 'gone' => 2], $flow['days'][1]['counts']);
    }

    public function testTheChartSeriesHaveOneEntryPerColumnAlongTheSortedDates(): void
    {
        $flow = $this->combiner()->combine(projects: [$this->projectA(), $this->projectB()]);

        $this->assertSame(['2027-01-01', '2027-01-02'], $flow['dates']);
        $this->assertSame(
            [
                ['name' => 'To do', 'data' => [3, 6]],
                ['name' => 'Done', 'data' => [0, 1]],
                ['name' => 'Review', 'data' => [0, 1]],
            ],
            $flow['series']
        );
    }

    public function testFinishedTasksAndTheSummaryCoverEveryProject(): void
    {
        $flow = $this->combiner()->combine(projects: [$this->projectA(), $this->projectB()]);

        $this->assertCount(5, $flow['finished']);
        $this->assertSame(5, $flow['summary']['finished']);
        $this->assertSame(3, $flow['summary']['estimated']);
        $this->assertSame(4.6, $flow['summary']['lead']['average']);
        $this->assertSame(2.6, $flow['summary']['cycle']['average']);
        $this->assertSame('t2', $flow['summary']['slowest'][0]['id']);
        $this->assertSame(3, $flow['withoutHistory']);
    }

    public function testNoProjectsGiveAnEmptyFlow(): void
    {
        $flow = $this->combiner()->combine(projects: []);

        $this->assertSame([], $flow['columns']);
        $this->assertSame([], $flow['days']);
        $this->assertSame([], $flow['finished']);
        $this->assertSame(0, $flow['summary']['finished']);
        $this->assertSame(0, $flow['withoutHistory']);
    }
}
