<?php

/**
 * Unit tests for SearchState: placing, clashes, removing, lessons per day and the placement list.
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

use OCA\Planninq\Timetabling\SearchState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SearchState::class)]
class SearchStateTest extends TestCase {

	/**
	 * Three lessons: two share a teacher, two share a group, one has neither.
	 *
	 * @return SearchState
	 */
	private function state(): SearchState {
		return new SearchState(
			lessons: [
				'math-1' => ['key' => 'math-1', 'teacher' => 'ann', 'group' => '1a'],
				'math-2' => ['key' => 'math-2', 'teacher' => 'ann', 'group' => '2b'],
				'art-1'  => ['key' => 'art-1', 'teacher' => 'bob', 'group' => '1a'],
				'free-1' => ['key' => 'free-1'],
			]
		);
	}//end state()

	/**
	 * An option on the given periods and room.
	 *
	 * @param string             $room    The room reference.
	 * @param array<int,string>  $periods The periods the lesson takes; the first is its start.
	 *
	 * @return array{period:string,room:string,periods:array<int,string>}
	 */
	private static function option(string $room, array $periods): array {
		return ['period' => $periods[0], 'room' => $room, 'periods' => $periods];
	}//end option()

	/**
	 * A free option is placed; the same teacher, group or room in an overlapping period is refused.
	 *
	 * @return void
	 */
	public function testAClashOnTeacherGroupOrRoomIsRefused(): void {
		$state = $this->state();

		$this->assertTrue(condition: $state->place(key: 'math-1', option: self::option(room: 'r1', periods: ['mon-1', 'mon-2'])));

		// Same teacher (ann), other group and room, overlapping on mon-2.
		$this->assertFalse(condition: $state->fits(key: 'math-2', option: self::option(room: 'r2', periods: ['mon-2'])));
		// Same group (1a), other teacher and room.
		$this->assertFalse(condition: $state->place(key: 'art-1', option: self::option(room: 'r3', periods: ['mon-1'])));
		// Same room, nobody else in common.
		$this->assertFalse(condition: $state->place(key: 'free-1', option: self::option(room: 'r1', periods: ['mon-2'])));
		// The next period is free for all of them.
		$this->assertTrue(condition: $state->place(key: 'math-2', option: self::option(room: 'r1', periods: ['mon-3'])));
		$this->assertNull(actual: $state->option(key: 'art-1'));
	}//end testAClashOnTeacherGroupOrRoomIsRefused()

	/**
	 * A lesson without a teacher or group only keeps its room busy.
	 *
	 * @return void
	 */
	public function testALessonWithoutTeacherOrGroupOnlyKeepsItsRoomBusy(): void {
		$state = $this->state();

		$this->assertTrue(condition: $state->place(key: 'free-1', option: self::option(room: 'r9', periods: ['tue-1'])));
		$this->assertTrue(condition: $state->fits(key: 'math-1', option: self::option(room: 'r1', periods: ['tue-1'])));
		$this->assertFalse(condition: $state->fits(key: 'math-1', option: self::option(room: 'r9', periods: ['tue-1'])));
	}//end testALessonWithoutTeacherOrGroupOnlyKeepsItsRoomBusy()

	/**
	 * Removing a lesson frees its periods and lowers its day counts; removing it twice gives null.
	 *
	 * @return void
	 */
	public function testRemovingFreesThePeriodsAndTheDayCount(): void {
		$state  = $this->state();
		$option = self::option(room: 'r1', periods: ['mon-1', 'mon-2']);
		$state->place(key: 'math-1', option: $option);
		$state->place(key: 'math-2', option: self::option(room: 'r2', periods: ['mon-3']));

		$this->assertSame(expected: 2, actual: $state->onDay(field: 'teacher', reference: 'ann', day: 'mon'));
		$this->assertSame(expected: 1, actual: $state->onDay(field: 'group', reference: '1a', day: 'mon'));
		$this->assertSame(expected: 0, actual: $state->onDay(field: 'teacher', reference: 'ann', day: 'tue'));

		$this->assertSame(expected: $option, actual: $state->remove(key: 'math-1'));
		$this->assertNull(actual: $state->remove(key: 'math-1'));
		$this->assertNull(actual: $state->option(key: 'math-1'));
		$this->assertSame(expected: 1, actual: $state->onDay(field: 'teacher', reference: 'ann', day: 'mon'));
		$this->assertSame(expected: 0, actual: $state->onDay(field: 'group', reference: '1a', day: 'mon'));
		$this->assertTrue(condition: $state->place(key: 'art-1', option: self::option(room: 'r1', periods: ['mon-1'])));
	}//end testRemovingFreesThePeriodsAndTheDayCount()

	/**
	 * The placement list follows the lesson order, not the order of placing, and leaves out unplaced lessons.
	 *
	 * @return void
	 */
	public function testPlacementsFollowTheLessonOrder(): void {
		$state = $this->state();
		$state->place(key: 'art-1', option: self::option(room: 'r3', periods: ['wed-1']));
		$state->place(key: 'math-1', option: self::option(room: 'r1', periods: ['mon-1', 'mon-2']));

		$this->assertSame(
			expected: [
				['lesson' => 'math-1', 'period' => 'mon-1', 'room' => 'r1'],
				['lesson' => 'art-1', 'period' => 'wed-1', 'room' => 'r3'],
			],
			actual: $state->placements()
		);
	}//end testPlacementsFollowTheLessonOrder()
}//end class
