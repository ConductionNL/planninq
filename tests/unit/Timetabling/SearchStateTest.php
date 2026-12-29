<?php

/**
 * Planninq Search State Test
 *
 * The state of one search: what stands where, and what clashes.
 * A teacher, a group or a room is never in two places in the same period.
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

namespace OCA\Planninq\Tests\Unit\Timetabling;

use OCA\Planninq\Timetabling\SearchState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Planninq\Timetabling\SearchState::class)]
class SearchStateTest extends TestCase {

	/**
	 * Two lessons: the first two share a teacher, the third has its own teacher and group.
	 *
	 * @return SearchState
	 */
	private function state(): SearchState {
		return new SearchState(
			lessons: [
				'a' => ['teacher' => 't1', 'group' => 'g1'],
				'b' => ['teacher' => 't1', 'group' => 'g2'],
				'c' => ['teacher' => 't2', 'group' => 'g3'],
			],
		);
	}//end state()

	/**
	 * Build a placement option.
	 *
	 * @param string $period The first period.
	 * @param string $room   The room reference.
	 *
	 * @return array{period:string,periods:array<int,string>,room:string}
	 */
	private function option(string $period, string $room): array {
		return ['period' => $period, 'periods' => [$period], 'room' => $room];
	}//end option()

	/**
	 * A teacher cannot stand in two places in one period, even in different rooms.
	 *
	 * @return void
	 */
	public function testATeacherIsNeverPlacedTwiceInOnePeriod(): void {
		$state = $this->state();

		self::assertTrue(condition: $state->place(key: 'a', option: $this->option(period: 'mon-1', room: 'r1')));
		self::assertFalse(condition: $state->fits(key: 'b', option: $this->option(period: 'mon-1', room: 'r2')));
		self::assertFalse(condition: $state->place(key: 'b', option: $this->option(period: 'mon-1', room: 'r2')));
		self::assertNull(actual: $state->option(key: 'b'));
		self::assertTrue(condition: $state->place(key: 'b', option: $this->option(period: 'mon-2', room: 'r2')));
	}//end testATeacherIsNeverPlacedTwiceInOnePeriod()

	/**
	 * A room holds one lesson per period, whoever teaches.
	 *
	 * @return void
	 */
	public function testARoomHoldsOneLessonPerPeriod(): void {
		$state = $this->state();

		self::assertTrue(condition: $state->place(key: 'a', option: $this->option(period: 'mon-1', room: 'r1')));
		self::assertFalse(condition: $state->place(key: 'c', option: $this->option(period: 'mon-1', room: 'r1')));
		self::assertTrue(condition: $state->place(key: 'c', option: $this->option(period: 'mon-1', room: 'r2')));
	}//end testARoomHoldsOneLessonPerPeriod()

	/**
	 * Removing a lesson frees its periods, returns its option and lowers the day counts.
	 *
	 * @return void
	 */
	public function testRemovingALessonFreesItsPeriodsAndDayCounts(): void {
		$state  = $this->state();
		$option = $this->option(period: 'mon-1', room: 'r1');
		$state->place(key: 'a', option: $option);
		$state->place(key: 'b', option: $this->option(period: 'mon-2', room: 'r1'));

		self::assertSame(expected: 2, actual: $state->onDay(field: 'teacher', reference: 't1', day: 'mon'));
		self::assertSame(expected: 1, actual: $state->onDay(field: 'group', reference: 'g1', day: 'mon'));
		self::assertSame(expected: $option, actual: $state->remove(key: 'a'));
		self::assertSame(expected: 1, actual: $state->onDay(field: 'teacher', reference: 't1', day: 'mon'));
		self::assertSame(expected: 0, actual: $state->onDay(field: 'group', reference: 'g1', day: 'mon'));
		self::assertTrue(condition: $state->fits(key: 'c', option: $this->option(period: 'mon-1', room: 'r1')));
		self::assertNull(actual: $state->remove(key: 'a'));
	}//end testRemovingALessonFreesItsPeriodsAndDayCounts()

	/**
	 * Placements come back in the order of the lessons, not the order they were placed.
	 *
	 * @return void
	 */
	public function testPlacementsFollowTheLessonOrder(): void {
		$state = $this->state();
		$state->place(key: 'c', option: $this->option(period: 'tue-1', room: 'r3'));
		$state->place(key: 'a', option: $this->option(period: 'mon-1', room: 'r1'));

		self::assertSame(
			expected: [
				['lesson' => 'a', 'period' => 'mon-1', 'room' => 'r1'],
				['lesson' => 'c', 'period' => 'tue-1', 'room' => 'r3'],
			],
			actual: $state->placements(),
		);
	}//end testPlacementsFollowTheLessonOrder()
}//end class
