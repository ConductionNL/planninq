<?php

/**
 * Unit tests for ScoringRun: the lesson, room and period lookups of one score() call.
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Timetabling
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Timetabling;

use OCA\Planninq\Timetabling\ScoringRun;
use OCA\Planninq\Timetabling\SolverInput;
use OCA\Planninq\Timetabling\WeekGrid;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ScoringRun::class)]
#[UsesClass(SolverInput::class)]
#[UsesClass(WeekGrid::class)]
class ScoringRunTest extends TestCase {

	/**
	 * A run over two lessons, two rooms and three periods over two days.
	 *
	 * @return ScoringRun
	 */
	private function scoringRun(): ScoringRun {
		$input = new SolverInput(
			periods: ['mon-1', 'mon-2', 'tue-1'],
			rooms: [
				['reference' => 'r-101', 'capacity' => 30],
				['reference' => 'r-gym', 'capacity' => 60],
			],
			lessons: [
				['key' => 'math-1', 'length' => 1],
				['key' => 'pe-1', 'length' => 2],
			],
			wishes: [],
			source: 'test'
		);

		return new ScoringRun(input: $input);
	}//end scoringRun()

	/**
	 * A lesson is found by its key, and an unknown key gives null.
	 *
	 * @return void
	 */
	public function testALessonIsFoundByItsKey(): void {
		$run = $this->scoringRun();

		$this->assertSame(expected: ['key' => 'pe-1', 'length' => 2], actual: $run->lesson(key: 'pe-1'));
		$this->assertNull(actual: $run->lesson(key: 'art-1'));
	}//end testALessonIsFoundByItsKey()

	/**
	 * A room is found by its reference, and an unknown reference gives null.
	 *
	 * @return void
	 */
	public function testARoomIsFoundByItsReference(): void {
		$run = $this->scoringRun();

		$this->assertSame(expected: ['reference' => 'r-gym', 'capacity' => 60], actual: $run->room(reference: 'r-gym'));
		$this->assertNull(actual: $run->room(reference: 'r-lab'));
	}//end testARoomIsFoundByItsReference()

	/**
	 * A period's order is its position in the grid, and the grid and input stay reachable.
	 *
	 * @return void
	 */
	public function testAPeriodsOrderIsItsPositionInTheGrid(): void {
		$run = $this->scoringRun();

		$this->assertSame(expected: [0, 1, 2], actual: [$run->order(period: 'mon-1'), $run->order(period: 'mon-2'), $run->order(period: 'tue-1')]);
		$this->assertSame(expected: ['mon-1', 'mon-2', 'tue-1'], actual: $run->grid->keys());
		$this->assertSame(expected: 'test', actual: $run->input->source);
	}//end testAPeriodsOrderIsItsPositionInTheGrid()

	/**
	 * With two lessons under one key, the later one is the one found.
	 *
	 * @return void
	 */
	public function testALaterLessonWithTheSameKeyWins(): void {
		$input = new SolverInput(
			periods: ['mon-1'],
			rooms: [],
			lessons: [
				['key' => 'math-1', 'length' => 1],
				['key' => 'math-1', 'length' => 3],
			],
			wishes: [],
			source: 'test'
		);

		$this->assertSame(expected: 3, actual: (new ScoringRun(input: $input))->lesson(key: 'math-1')['length']);
		$this->assertNull(actual: (new ScoringRun(input: $input))->room(reference: 'r-101'));
	}//end testALaterLessonWithTheSameKeyWins()
}//end class
