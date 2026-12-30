<?php

/**
 * Unit tests for ScoringRun: the lesson, room and period lookups one scoring pass reads.
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Timetabling
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Timetabling;

use OCA\Planninq\Timetabling\ScoringRun;
use OCA\Planninq\Timetabling\SolverInput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Planninq\Timetabling\ScoringRun::class)]
#[UsesClass(\OCA\Planninq\Timetabling\SolverInput::class)]
#[UsesClass(\OCA\Planninq\Timetabling\WeekGrid::class)]
class ScoringRunTest extends TestCase {

	/**
	 * A scoring run over two periods, two lessons and one room.
	 *
	 * @return ScoringRun
	 */
	private function scoringRun(): ScoringRun {
		return new ScoringRun(
			input: new SolverInput(
				periods: ['mon-1', 'mon-2'],
				rooms: [['reference' => 'R1', 'capacity' => 30]],
				lessons: [['key' => 'L1', 'subject' => 'maths'], ['key' => 'L2', 'subject' => 'art']],
				wishes: [],
				source: 'csv'
			)
		);
	}//end scoringRun()

	/**
	 * A lesson is found by its key, and an unknown key reads as null.
	 *
	 * @return void
	 */
	public function testALessonIsFoundByItsKey(): void {
		$run = $this->scoringRun();

		$this->assertSame(expected: 'art', actual: $run->lesson('L2')['subject']);
		$this->assertNull(actual: $run->lesson('L9'));
	}//end testALessonIsFoundByItsKey()

	/**
	 * A room is found by its reference, and an unknown reference reads as null.
	 *
	 * @return void
	 */
	public function testARoomIsFoundByItsReference(): void {
		$run = $this->scoringRun();

		$this->assertSame(expected: 30, actual: $run->room('R1')['capacity']);
		$this->assertNull(actual: $run->room('R2'));
	}//end testARoomIsFoundByItsReference()

	/**
	 * A period's order is its position in the grid, and the grid holds the input's periods.
	 *
	 * @return void
	 */
	public function testAPeriodsOrderIsItsPositionInTheGrid(): void {
		$run = $this->scoringRun();

		$this->assertSame(expected: 0, actual: $run->order('mon-1'));
		$this->assertSame(expected: 1, actual: $run->order('mon-2'));
		$this->assertSame(expected: ['mon-1', 'mon-2'], actual: $run->grid->keys());
	}//end testAPeriodsOrderIsItsPositionInTheGrid()
}//end class
