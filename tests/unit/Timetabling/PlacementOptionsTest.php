<?php

/**
 * Unit tests for PlacementOptions: the room and period options of each lesson, and the hard wishes that block some.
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

use OCA\Planninq\Timetabling\PlacementOptions;
use OCA\Planninq\Timetabling\SolverInput;
use OCA\Planninq\Timetabling\WeekGrid;
use OCA\Planninq\Timetabling\WishChecker;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PlacementOptions::class)]
#[UsesClass(SolverInput::class)]
#[UsesClass(WeekGrid::class)]
#[UsesClass(WishChecker::class)]
class PlacementOptionsTest extends TestCase {

	/**
	 * An input over Monday 1-2 and Tuesday 1, a classroom and a gym.
	 *
	 * @param array<int,array<string,mixed>> $lessons The lessons.
	 * @param array<int,array<string,mixed>> $wishes  The wishes.
	 *
	 * @return SolverInput
	 */
	private static function input(array $lessons, array $wishes=[]): SolverInput {
		return new SolverInput(
			periods: ['mon-1', 'mon-2', 'tue-1'],
			rooms: [
				['reference' => 'r1', 'type' => 'class'],
				['reference' => 'gym', 'type' => 'gym'],
			],
			lessons: $lessons,
			wishes: $wishes,
			source: 'test'
		);
	}//end input()

	/**
	 * A lesson without a room type may go in every room, at every start, rooms first.
	 *
	 * @return void
	 */
	public function testALessonWithoutARoomTypeGetsEveryRoomAndStart(): void {
		$built = (new PlacementOptions())->build(input: self::input(lessons: [['key' => 'math-1']]));

		$this->assertSame(
			expected: [
				['period' => 'mon-1', 'room' => 'r1', 'periods' => ['mon-1']],
				['period' => 'mon-2', 'room' => 'r1', 'periods' => ['mon-2']],
				['period' => 'tue-1', 'room' => 'r1', 'periods' => ['tue-1']],
				['period' => 'mon-1', 'room' => 'gym', 'periods' => ['mon-1']],
				['period' => 'mon-2', 'room' => 'gym', 'periods' => ['mon-2']],
				['period' => 'tue-1', 'room' => 'gym', 'periods' => ['tue-1']],
			],
			actual: $built['options']['math-1']
		);
		$this->assertSame(expected: [], actual: $built['blockers']['math-1']);
	}//end testALessonWithoutARoomTypeGetsEveryRoomAndStart()

	/**
	 * A room type keeps only rooms of that type, and a long lesson only starts that fit in the day.
	 *
	 * @return void
	 */
	public function testARoomTypeAndALengthNarrowTheOptions(): void {
		$built = (new PlacementOptions())->build(input: self::input(lessons: [['key' => 'pe-1', 'roomType' => 'gym', 'length' => 2]]));

		$this->assertSame(
			expected: [['period' => 'mon-1', 'room' => 'gym', 'periods' => ['mon-1', 'mon-2']]],
			actual: $built['options']['pe-1']
		);
	}//end testARoomTypeAndALengthNarrowTheOptions()

	/**
	 * A hard wish removes the options it forbids and is named once as a blocker; a soft wish removes nothing.
	 *
	 * @return void
	 */
	public function testAHardWishBlocksOptionsAndASoftOneDoesNot(): void {
		$wishes = [
			['id' => 'w-hard', 'strength' => 'hard', 'kind' => 'unavailable', 'appliesTo' => 'room', 'reference' => 'r1', 'periods' => ['mon-1', 'mon-2']],
			['id' => 'w-soft', 'strength' => 'soft', 'kind' => 'unavailable', 'appliesTo' => 'room', 'reference' => 'gym', 'periods' => ['tue-1']],
		];
		$lessons = [['key' => 'math-1', 'roomType' => 'class'], ['key' => 'pe-1', 'roomType' => 'gym']];
		$built   = (new PlacementOptions())->build(input: self::input(lessons: $lessons, wishes: $wishes));

		$this->assertSame(expected: [['period' => 'tue-1', 'room' => 'r1', 'periods' => ['tue-1']]], actual: $built['options']['math-1']);
		$this->assertSame(expected: ['w-hard'], actual: $built['blockers']['math-1']);
		$this->assertCount(expectedCount: 3, haystack: $built['options']['pe-1']);
		$this->assertSame(expected: [], actual: $built['blockers']['pe-1']);
	}//end testAHardWishBlocksOptionsAndASoftOneDoesNot()
}//end class
