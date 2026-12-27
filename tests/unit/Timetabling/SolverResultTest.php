<?php

/**
 * Unit tests for SolverResult: the scenario view and the kept figures.
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Timetabling
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Timetabling;

use OCA\Planninq\Timetabling\SolverResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Planninq\Timetabling\SolverResult::class)]
class SolverResultTest extends TestCase {

	/**
	 * The scenario view carries the four lists a scenario stores and leaves out the cost and the iterations.
	 *
	 * @return void
	 */
	public function testTheScenarioViewHoldsOnlyTheStoredLists(): void {
		$result = new SolverResult(
			placements: [['lesson' => 'a', 'period' => 'mon-1']],
			unplaced: ['b'],
			brokenWishes: [['wish' => 'w1']],
			metrics: ['gaps' => 2],
			cost: 17,
			iterations: 400
		);

		self::assertSame(expected: [
				'placements'   => [['lesson' => 'a', 'period' => 'mon-1']],
				'unplaced'     => ['b'],
				'brokenWishes' => [['wish' => 'w1']],
				'metrics'      => ['gaps' => 2],
			], actual: $result->toScenario());
	}//end testTheScenarioViewHoldsOnlyTheStoredLists()

	/**
	 * The cost and the iteration count stay readable on the result itself.
	 *
	 * @return void
	 */
	public function testTheCostAndIterationsAreKept(): void {
		$result = new SolverResult(placements: [], unplaced: [], brokenWishes: [], metrics: [], cost: 17, iterations: 400);

		self::assertSame(expected: 17, actual: $result->cost);
		self::assertSame(expected: 400, actual: $result->iterations);
		self::assertSame(expected: ['placements' => [], 'unplaced' => [], 'brokenWishes' => [], 'metrics' => []], actual: $result->toScenario());
	}//end testTheCostAndIterationsAreKept()
}//end class
