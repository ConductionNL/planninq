<?php

/**
 * How one project's tasks are counted or summed per group.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-g3-2-report-page/specs/portfolio-flow-reports/spec.md#scenario-buckets-are-added-up-across-projects
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\Planninq\Service\ReportTally;
use PHPUnit\Framework\TestCase;

class ReportTallyTest extends TestCase
{
    public function testTasksAreCountedPerStatus(): void
    {
        $tasks  = [['status' => 'open'], ['status' => 'open'], ['status' => 'done']];
        $groups = (new ReportTally())->group($tasks, ['groupBy' => 'status', 'metric' => 'count'], 'p1');
        $this->assertEquals([['key' => 'open', 'value' => 2], ['key' => 'done', 'value' => 1]], $groups);
    }

    public function testASumAddsTheChosenField(): void
    {
        $tasks  = [['priority' => 'high', 'storyPoints' => 3], ['priority' => 'high', 'storyPoints' => '2'], ['priority' => 'low']];
        $groups = (new ReportTally())->group($tasks, ['groupBy' => 'priority', 'metric' => 'sum', 'field' => 'storyPoints'], 'p1');
        $this->assertEquals([['key' => 'high', 'value' => 5], ['key' => 'low', 'value' => 0]], $groups);
    }

    public function testATaskWithTwoLabelsIsInEach(): void
    {
        $tasks  = [['labels' => ['a', ['id' => 'b']]], ['labels' => []]];
        $groups = (new ReportTally())->group($tasks, ['groupBy' => 'labels', 'metric' => 'count'], 'p1');
        $this->assertEquals([['key' => 'a', 'value' => 1], ['key' => 'b', 'value' => 1], ['key' => '', 'value' => 1]], $groups);
    }

    public function testGroupingByProjectUsesTheProjectId(): void
    {
        $groups = (new ReportTally())->group([['status' => 'x'], ['status' => 'y']], ['groupBy' => 'project'], 'p7');
        $this->assertEquals([['key' => 'p7', 'value' => 2]], $groups);
    }

    public function testAReferenceColumnIsGroupedByItsId(): void
    {
        $groups = (new ReportTally())->group([['column' => ['id' => 'c1']], ['column' => null]], ['groupBy' => 'column'], 'p1');
        $this->assertEquals([['key' => 'c1', 'value' => 1], ['key' => '', 'value' => 1]], $groups);
    }
}
