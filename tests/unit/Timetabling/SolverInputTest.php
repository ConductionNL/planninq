<?php

/**
 * Unit tests for SolverInput: whether a solve has lessons and how it is handed to the solver.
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

use OCA\Planninq\Timetabling\SolverInput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Planninq\Timetabling\SolverInput::class)]
class SolverInputTest extends TestCase {

	/**
	 * An input without lessons is empty and keeps its reason, and one with a lesson is not.
	 *
	 * @return void
	 */
	public function testAnInputWithoutLessonsIsEmpty(): void {
		$empty = new SolverInput(periods: ['mon-1'], rooms: [], lessons: [], wishes: [], source: 'csv', reason: 'none');
		$full  = new SolverInput(periods: ['mon-1'], rooms: [], lessons: [['key' => 'L1']], wishes: [], source: 'csv');

		$this->assertTrue(condition: $empty->isEmpty());
		$this->assertFalse(condition: $full->isEmpty());
		$this->assertSame(expected: 'none', actual: $empty->reason);
		$this->assertNull(actual: $full->reason);
	}//end testAnInputWithoutLessonsIsEmpty()

	/**
	 * The array form carries the five solver fields and leaves the reason out.
	 *
	 * @return void
	 */
	public function testTheArrayFormCarriesTheSolverFieldsWithoutTheReason(): void {
		$input = new SolverInput(
			periods: ['mon-1'],
			rooms: [['reference' => 'R1']],
			lessons: [['key' => 'L1']],
			wishes: [['lesson' => 'L1']],
			source: 'orr',
			reason: 'because'
		);

		$this->assertSame(
			expected: [
				'periods' => ['mon-1'],
				'rooms'   => [['reference' => 'R1']],
				'lessons' => [['key' => 'L1']],
				'wishes'  => [['lesson' => 'L1']],
				'source'  => 'orr',
			],
			actual: $input->toArray()
		);
	}//end testTheArrayFormCarriesTheSolverFieldsWithoutTheReason()
}//end class
