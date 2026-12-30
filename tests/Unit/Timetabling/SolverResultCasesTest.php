<?php

/**
 * What a solver result keeps of a run when it is stored as a timetable scenario.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of a result value, no requirement of its own.
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Timetabling;

use OCA\Planninq\Timetabling\SolverResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The scenario fields of SolverResult.
 */
#[CoversClass(SolverResult::class)]
class SolverResultCasesTest extends TestCase {

	/**
	 * The scenario holds the placements, the unplaced lessons, the broken wishes and the metrics, and nothing of the search itself.
	 *
	 * @return void
	 */
	public function testTheScenarioKeepsTheOutcomeAndNotTheSearchCounters(): void {
		$placements = [['lesson' => 'maths-1', 'period' => 'mon-1', 'room' => 'r1']];
		$unplaced   = [['lesson' => 'art-1', 'wish' => 'no-friday', 'reason' => 'blocked']];
		$broken     = [['wish' => 'soft-1']];
		$metrics    = ['gaps' => 2];

		$result = new SolverResult(
			placements: $placements,
			unplaced: $unplaced,
			brokenWishes: $broken,
			metrics: $metrics,
			cost: 42,
			iterations: 1000
		);

		$this->assertSame(
			['placements' => $placements, 'unplaced' => $unplaced, 'brokenWishes' => $broken, 'metrics' => $metrics],
			$result->toScenario()
		);
		$this->assertSame(42, $result->cost);
		$this->assertSame(1000, $result->iterations);
	}//end testTheScenarioKeepsTheOutcomeAndNotTheSearchCounters()

	/**
	 * An empty run gives an empty scenario with all four fields present.
	 *
	 * @return void
	 */
	public function testAnEmptyRunGivesAnEmptyScenario(): void {
		$result = new SolverResult(placements: [], unplaced: [], brokenWishes: [], metrics: [], cost: 0, iterations: 0);

		$this->assertSame(['placements' => [], 'unplaced' => [], 'brokenWishes' => [], 'metrics' => []], $result->toScenario());
	}//end testAnEmptyRunGivesAnEmptyScenario()
}//end class
