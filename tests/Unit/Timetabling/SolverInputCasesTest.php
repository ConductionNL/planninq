<?php

/**
 * Unit tests for the timetabling solver input.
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

use OCA\Planninq\Timetabling\SolverInput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins what a generator run's input reports as empty and what it stores.
 */
#[CoversClass(\OCA\Planninq\Timetabling\SolverInput::class)]
class SolverInputCasesTest extends TestCase {

	/**
	 * An input without lessons has nothing to place.
	 *
	 * @return void
	 */
	public function testInputWithoutLessonsIsEmpty(): void {
		$input = new SolverInput(periods: ['mon-1'], rooms: [['reference' => 'r1']], lessons: [], wishes: [], source: 'none', reason: 'No activities.');

		$this->assertTrue($input->isEmpty());
		$this->assertSame('No activities.', $input->reason);
	}//end testInputWithoutLessonsIsEmpty()

	/**
	 * An input with a lesson is not empty, even when rooms and periods are missing.
	 *
	 * @return void
	 */
	public function testInputWithALessonIsNotEmpty(): void {
		$input = new SolverInput(periods: [], rooms: [], lessons: [['key' => 'l1']], wishes: [], source: 'csv');

		$this->assertFalse($input->isEmpty());
		$this->assertNull($input->reason);
	}//end testInputWithALessonIsNotEmpty()

	/**
	 * The stored shape keeps the five lists and leaves the reason out.
	 *
	 * @return void
	 */
	public function testToArrayKeepsTheStoredShapeWithoutReason(): void {
		$input = new SolverInput(
			periods: ['mon-1', 'mon-2'],
			rooms: [['reference' => 'r1', 'capacity' => 30]],
			lessons: [['key' => 'l1', 'length' => 1]],
			wishes: [['id' => 'w1', 'kind' => 'avoid']],
			source: 'planninq',
			reason: 'ignored in storage'
		);

		$this->assertSame(
			[
				'periods' => ['mon-1', 'mon-2'],
				'rooms'   => [['reference' => 'r1', 'capacity' => 30]],
				'lessons' => [['key' => 'l1', 'length' => 1]],
				'wishes'  => [['id' => 'w1', 'kind' => 'avoid']],
				'source'  => 'planninq',
			],
			$input->toArray()
		);
	}//end testToArrayKeepsTheStoredShapeWithoutReason()
}//end class
