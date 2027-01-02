<?php

/**
 * How a saved report becomes its grouped query.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-g3-2-report-page/specs/portfolio-flow-reports/spec.md#scenario-only-equality-filters-are-applied
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\Planninq\Service\ReportQuery;
use PHPUnit\Framework\TestCase;

final class ReportQueryTest extends TestCase
{
    public function testOnlyKnownScalarFiltersAreKept(): void
    {
        $query = new ReportQuery(['filters' => ['status' => 'open', 'bogus' => 'x', 'priority' => '', 'column' => ['a'], 'issueType' => 3, 'labels' => true]]);
        $this->assertSame(['status' => 'open', 'issueType' => 3, 'labels' => true], $query->equalityFilters());
    }

    public function testMissingFiltersGiveNone(): void
    {
        $this->assertSame([], (new ReportQuery([]))->equalityFilters());
        $this->assertSame([], (new ReportQuery(['filters' => 'x']))->equalityFilters());
    }

    public function testACountReportGroupsByTheChosenFieldInOneProject(): void
    {
        $query = new ReportQuery(['groupBy' => 'priority', 'metric' => 'count', 'filters' => ['status' => 'open']]);
        $this->assertSame(
            ['groupBy' => 'priority', 'metric' => 'count', 'filter[status]' => 'open', 'filter[project]' => 'p1'],
            $query->parametersFor('p1')
        );
    }

    public function testASumReportNamesItsFieldAndFallsBackToStoryPoints(): void
    {
        $this->assertSame('estimatedDuration', (new ReportQuery(['metric' => 'sum', 'sumField' => 'estimatedDuration']))->parametersFor('p')['field']);
        $this->assertSame('storyPoints', (new ReportQuery(['metric' => 'sum', 'sumField' => 'nope']))->parametersFor('p')['field']);
    }

    public function testUnknownGroupingFallsBackToStatusAndProjectCannotBeOverridden(): void
    {
        $params = (new ReportQuery(['groupBy' => 'nope', 'filters' => ['status' => 'x']]))->parametersFor('p9');
        $this->assertSame('status', $params['groupBy']);
        $this->assertSame('count', $params['metric']);
        $this->assertSame('p9', $params['filter[project]']);
        $this->assertArrayNotHasKey('field', $params);
    }
}
