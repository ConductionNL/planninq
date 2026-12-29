<?php

/**
 * Planninq Solver Input Test
 *
 * What the timetable generator is asked to place: an input with no lessons is
 * empty, and the scenario shape keeps the data but not the reason.
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Timetabling
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Timetabling;

use OCA\Planninq\Timetabling\SolverInput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Planninq\Timetabling\SolverInput::class)]
class SolverInputTest extends TestCase {

	/**
	 * An input with lessons has something to place; one without lessons does not.
	 *
	 * @return void
	 */
	public function testAnInputIsEmptyOnlyWithoutLessons(): void {
		$empty = new SolverInput(periods: ['mon-1'], rooms: [], lessons: [], wishes: [], source: 'none', reason: 'No activities.');
		$full  = new SolverInput(periods: ['mon-1'], rooms: [], lessons: [['key' => 'l1']], wishes: [], source: 'csv');

		self::assertTrue(condition: $empty->isEmpty());
		self::assertFalse(condition: $full->isEmpty());
		self::assertSame(expected: 'No activities.', actual: $empty->reason);
		self::assertNull(actual: $full->reason);
	}//end testAnInputIsEmptyOnlyWithoutLessons()

	/**
	 * The scenario shape carries the five data fields and leaves the reason out.
	 *
	 * @return void
	 */
	public function testTheScenarioShapeLeavesTheReasonOut(): void {
		$input = new SolverInput(
			periods: ['mon-1', 'mon-2'],
			rooms: [['reference' => 'r1', 'capacity' => 30]],
			lessons: [['key' => 'l1', 'length' => 1]],
			wishes: [['id' => 'w1', 'kind' => 'avoid']],
			source: 'csv',
			reason: 'ignored',
		);

		self::assertSame(
			expected: [
				'periods' => ['mon-1', 'mon-2'],
				'rooms'   => [['reference' => 'r1', 'capacity' => 30]],
				'lessons' => [['key' => 'l1', 'length' => 1]],
				'wishes'  => [['id' => 'w1', 'kind' => 'avoid']],
				'source'  => 'csv',
			],
			actual: $input->toArray(),
		);
	}//end testTheScenarioShapeLeavesTheReasonOut()
}//end class
