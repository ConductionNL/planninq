<?php

/**
 * How the answers of several projects are added up.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-g3-2-report-page/specs/portfolio-flow-reports/spec.md#scenario-buckets-are-added-up-across-projects
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\Planninq\Service\ReportBuckets;
use PHPUnit\Framework\TestCase;

final class ReportBucketsTest extends TestCase
{
    public function testBucketsOfTwoProjectsAreAddedAndLargestFirst(): void
    {
        $buckets = (new ReportBuckets())->merge([
            [['key' => 'open', 'value' => 2], ['key' => 'done', 'value' => 5]],
            [['key' => 'open', 'value' => 4]],
        ]);
        $this->assertSame([['key' => 'open', 'value' => 6], ['key' => 'done', 'value' => 5]], $buckets);
    }

    public function testNoProjectsGiveNoBuckets(): void
    {
        $this->assertSame([], (new ReportBuckets())->merge([]));
        $this->assertSame([], (new ReportBuckets())->merge([[]]));
    }

    public function testAnEmptyKeyStaysABucket(): void
    {
        $this->assertSame([['key' => '', 'value' => 3]], (new ReportBuckets())->merge([[['key' => '', 'value' => 3]]]));
    }
}
