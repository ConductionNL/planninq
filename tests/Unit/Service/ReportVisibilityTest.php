<?php

/**
 * How many of a report's projects the viewer cannot read.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-g3-2-report-page/specs/portfolio-flow-reports/spec.md#scenario-hidden-projects-are-counted
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\Planninq\Service\ReportVisibility;
use PHPUnit\Framework\TestCase;

final class ReportVisibilityTest extends TestCase
{
    public function testOneOfThreeIsHidden(): void
    {
        $this->assertSame(
            ['hidden' => 1, 'total' => 3, 'visible' => ['a', 'c']],
            (new ReportVisibility())->split(['a', 'b', 'c'], ['a', 'c', 'z'])
        );
    }

    public function testNothingHiddenWhenAllAreReadable(): void
    {
        $this->assertSame(0, (new ReportVisibility())->split(['a'], ['a'])['hidden']);
    }

    public function testAnEmptyReportHasNothingHidden(): void
    {
        $this->assertSame(['hidden' => 0, 'total' => 0, 'visible' => []], (new ReportVisibility())->split([], ['a']));
    }
}
