<?php

/**
 * Unit tests for the timetable placement options.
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

/**
 * Pins which period and room pairs a lesson may take and which hard wishes block the others.
 */
#[CoversClass(\OCA\Planninq\Timetabling\PlacementOptions::class)]
#[UsesClass(\OCA\Planninq\Timetabling\SolverInput::class)]
#[UsesClass(\OCA\Planninq\Timetabling\WeekGrid::class)]
#[UsesClass(\OCA\Planninq\Timetabling\WishChecker::class)]
class PlacementOptionsCasesTest extends TestCase {

	/**
	 * Build a solver input.
	 *
	 * @param array<int,string>              $periods Period keys.
	 * @param array<int,array<string,mixed>> $rooms   Rooms.
	 * @param array<int,array<string,mixed>> $lessons Lessons.
	 * @param array<int,array<string,mixed>> $wishes  Wishes.
	 *
	 * @return SolverInput
	 */
	private function input(array $periods, array $rooms, array $lessons, array $wishes=[]): SolverInput {
		return new SolverInput(periods: $periods, rooms: $rooms, lessons: $lessons, wishes: $wishes, source: 'csv');
	}//end input()

	/**
	 * Without wishes a one-period lesson may take every period in every room.
	 *
	 * @return void
	 */
	public function testEveryPeriodAndRoomIsAnOptionWithoutWishes(): void {
		$result = (new PlacementOptions())->build(
			$this->input(
				periods: ['mon-1', 'mon-2'],
				rooms: [['reference' => 'r1'], ['reference' => 'r2']],
				lessons: [['key' => 'l1']]
			)
		);

		$this->assertCount(4, $result['options']['l1']);
		$this->assertSame([], $result['blockers']['l1']);
		$this->assertContains(['period' => 'mon-2', 'room' => 'r2', 'periods' => ['mon-2']], $result['options']['l1']);
	}//end testEveryPeriodAndRoomIsAnOptionWithoutWishes()

	/**
	 * A lesson that needs a room type only gets rooms of that type.
	 *
	 * @return void
	 */
	public function testRoomTypeLimitsTheRooms(): void {
		$result = (new PlacementOptions())->build(
			$this->input(
				periods: ['mon-1'],
				rooms: [['reference' => 'lab', 'type' => 'science'], ['reference' => 'hall', 'type' => 'sport']],
				lessons: [['key' => 'l1', 'roomType' => 'science']]
			)
		);

		$this->assertSame([['period' => 'mon-1', 'room' => 'lab', 'periods' => ['mon-1']]], $result['options']['l1']);
	}//end testRoomTypeLimitsTheRooms()

	/**
	 * A two-period lesson cannot start on the last period of the day.
	 *
	 * @return void
	 */
	public function testLongLessonNeedsEnoughFollowingPeriods(): void {
		$result = (new PlacementOptions())->build(
			$this->input(
				periods: ['mon-1', 'mon-2', 'mon-3'],
				rooms: [['reference' => 'r1']],
				lessons: [['key' => 'l1', 'length' => 2]]
			)
		);

		$this->assertSame(
			[
				['period' => 'mon-1', 'room' => 'r1', 'periods' => ['mon-1', 'mon-2']],
				['period' => 'mon-2', 'room' => 'r1', 'periods' => ['mon-2', 'mon-3']],
			],
			$result['options']['l1']
		);
	}//end testLongLessonNeedsEnoughFollowingPeriods()

	/**
	 * A hard unavailable wish removes its options and names the wish as the blocker.
	 *
	 * @return void
	 */
	public function testHardWishRemovesOptionsAndIsNamedAsBlocker(): void {
		$wish   = ['id' => 'w1', 'appliesTo' => 'room', 'reference' => 'r1', 'kind' => 'unavailable', 'periods' => ['mon-1'], 'strength' => 'hard'];
		$result = (new PlacementOptions())->build(
			$this->input(
				periods: ['mon-1', 'mon-2'],
				rooms: [['reference' => 'r1']],
				lessons: [['key' => 'l1']],
				wishes: [$wish]
			)
		);

		$this->assertSame([['period' => 'mon-2', 'room' => 'r1', 'periods' => ['mon-2']]], $result['options']['l1']);
		$this->assertSame(['w1'], $result['blockers']['l1']);
	}//end testHardWishRemovesOptionsAndIsNamedAsBlocker()

	/**
	 * A soft wish never removes an option.
	 *
	 * @return void
	 */
	public function testSoftWishLeavesTheOptionsAlone(): void {
		$wish   = ['id' => 'w1', 'appliesTo' => 'room', 'reference' => 'r1', 'kind' => 'unavailable', 'periods' => ['mon-1'], 'strength' => 'soft'];
		$result = (new PlacementOptions())->build(
			$this->input(
				periods: ['mon-1', 'mon-2'],
				rooms: [['reference' => 'r1']],
				lessons: [['key' => 'l1']],
				wishes: [$wish]
			)
		);

		$this->assertCount(2, $result['options']['l1']);
		$this->assertSame([], $result['blockers']['l1']);
	}//end testSoftWishLeavesTheOptionsAlone()

	/**
	 * A wish about one room does not touch a lesson in another room.
	 *
	 * @return void
	 */
	public function testWishOnOneRoomKeepsTheOtherRoomsOptions(): void {
		$wish   = ['id' => 'w1', 'appliesTo' => 'room', 'reference' => 'r1', 'kind' => 'avoid', 'periods' => ['mon-1'], 'strength' => 'hard'];
		$result = (new PlacementOptions(wishes: new WishChecker()))->build(
			$this->input(
				periods: ['mon-1'],
				rooms: [['reference' => 'r1'], ['reference' => 'r2']],
				lessons: [['key' => 'l1']],
				wishes: [$wish]
			)
		);

		$this->assertSame([['period' => 'mon-1', 'room' => 'r2', 'periods' => ['mon-1']]], $result['options']['l1']);
		$this->assertSame(['w1'], $result['blockers']['l1']);
		$this->assertInstanceOf(WeekGrid::class, new WeekGrid(periods: ['mon-1']));
	}//end testWishOnOneRoomKeepsTheOtherRoomsOptions()
}//end class
