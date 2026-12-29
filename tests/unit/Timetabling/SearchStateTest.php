<?php

/**
<<<<<<< HEAD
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
=======
 * Unit tests for SearchState: placing, clashes, removal, day counts and the placement list.
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Timetabling
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
>>>>>>> origin/tc
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

<<<<<<< HEAD
namespace OCA\Planninq\Tests\Unit\Timetabling;

=======
declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Timetabling;

use OCA\Planninq\Timetabling\PlacementCandidate;
>>>>>>> origin/tc
use OCA\Planninq\Timetabling\SearchState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Planninq\Timetabling\SearchState::class)]
<<<<<<< HEAD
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
=======
#[CoversClass(\OCA\Planninq\Timetabling\PlacementCandidate::class)]
class SearchStateTest extends TestCase {

	/**
	 * Three lessons: math and physics share teacher t1, physics and history share group g2.
	 *
	 * @return SearchState
	 */
	private static function state(): SearchState {
		return new SearchState(
			lessons: [
				'math'    => ['teacher' => 't1', 'group' => 'g1'],
				'physics' => ['teacher' => 't1', 'group' => 'g2'],
				'history' => ['teacher' => 't2', 'group' => 'g2'],
				'free'    => [],
			]
>>>>>>> origin/tc
		);
	}//end state()

	/**
<<<<<<< HEAD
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
=======
	 * An option in a room for one or more periods.
	 *
	 * @param string             $room    The room.
	 * @param array<int, string> $periods The periods it takes; the first is its period.
	 *
	 * @return array<string, mixed>
	 */
	private static function option(string $room, array $periods): array {
		return ['period' => $periods[0], 'periods' => $periods, 'room' => $room];
	}//end option()

	/**
	 * A placed lesson keeps its option, and an unplaced one has none.
	 *
	 * @return void
	 */
	public function testAPlacedLessonKeepsItsOption(): void {
		$state  = self::state();
		$option = self::option(room: 'r1', periods: ['mon-1']);

		self::assertTrue(condition: $state->place(key: 'math', option: $option));
		self::assertSame(expected: $option, actual: $state->option(key: 'math'));
		self::assertNull(actual: $state->option(key: 'physics'));
	}//end testAPlacedLessonKeepsItsOption()

	/**
	 * The same teacher, group or room in the same period clashes; another period does not.
	 *
	 * @return void
	 */
	public function testATeacherGroupOrRoomCannotBeInTwoPlacesAtOnce(): void {
		$state = self::state();
		$state->place(key: 'math', option: self::option(room: 'r1', periods: ['mon-1']));

		self::assertFalse(condition: $state->fits(key: 'physics', option: self::option(room: 'r2', periods: ['mon-1'])), message: 'teacher t1 is busy');
		self::assertFalse(condition: $state->fits(key: 'history', option: self::option(room: 'r1', periods: ['mon-1'])), message: 'room r1 is busy');
		self::assertTrue(condition: $state->fits(key: 'history', option: self::option(room: 'r2', periods: ['mon-1'])), message: 'nothing shared');
		self::assertTrue(condition: $state->fits(key: 'physics', option: self::option(room: 'r2', periods: ['mon-2'])), message: 'another period');

		$state->place(key: 'history', option: self::option(room: 'r2', periods: ['mon-2']));
		self::assertFalse(condition: $state->fits(key: 'physics', option: self::option(room: 'r3', periods: ['mon-2'])), message: 'group g2 is busy');
	}//end testATeacherGroupOrRoomCannotBeInTwoPlacesAtOnce()

	/**
	 * A refused placement changes nothing: the lesson stays unplaced and the day counts stay.
	 *
	 * @return void
	 */
	public function testAClashingPlacementIsRefusedAndLeavesNoTrace(): void {
		$state = self::state();
		$state->place(key: 'math', option: self::option(room: 'r1', periods: ['mon-1']));

		self::assertFalse(condition: $state->place(key: 'physics', option: self::option(room: 'r2', periods: ['mon-1'])));
		self::assertNull(actual: $state->option(key: 'physics'));
		self::assertSame(expected: 0, actual: $state->onDay(field: 'group', reference: 'g2', day: 'mon'));
		self::assertSame(expected: 1, actual: $state->onDay(field: 'teacher', reference: 't1', day: 'mon'));
	}//end testAClashingPlacementIsRefusedAndLeavesNoTrace()

	/**
	 * A double lesson takes every period it spans.
	 *
	 * @return void
	 */
	public function testADoubleLessonTakesEveryPeriodItSpans(): void {
		$state = self::state();
		$state->place(key: 'math', option: self::option(room: 'r1', periods: ['mon-1', 'mon-2']));

		self::assertFalse(condition: $state->fits(key: 'physics', option: self::option(room: 'r2', periods: ['mon-2'])));
		self::assertTrue(condition: $state->fits(key: 'physics', option: self::option(room: 'r2', periods: ['mon-3'])));
	}//end testADoubleLessonTakesEveryPeriodItSpans()

	/**
	 * Removing a lesson frees its teacher, group and room and lowers the day counts.
	 *
	 * @return void
	 */
	public function testRemovingALessonFreesItsSlotAndItsDayCount(): void {
		$state  = self::state();
		$option = self::option(room: 'r1', periods: ['tue-3']);
		$state->place(key: 'math', option: $option);
		$state->place(key: 'physics', option: self::option(room: 'r2', periods: ['tue-4']));
		self::assertSame(expected: 2, actual: $state->onDay(field: 'teacher', reference: 't1', day: 'tue'));

		self::assertSame(expected: $option, actual: $state->remove(key: 'math'));
		self::assertNull(actual: $state->option(key: 'math'));
		self::assertSame(expected: 1, actual: $state->onDay(field: 'teacher', reference: 't1', day: 'tue'));
		self::assertSame(expected: 0, actual: $state->onDay(field: 'group', reference: 'g1', day: 'tue'));
		self::assertTrue(condition: $state->fits(key: 'history', option: self::option(room: 'r1', periods: ['tue-3'])));
	}//end testRemovingALessonFreesItsSlotAndItsDayCount()

	/**
	 * Removing a lesson that was never placed answers null and changes nothing.
	 *
	 * @return void
	 */
	public function testRemovingAnUnplacedLessonIsNull(): void {
		$state = self::state();
		$state->place(key: 'math', option: self::option(room: 'r1', periods: ['wed-1']));

		self::assertNull(actual: $state->remove(key: 'physics'));
		self::assertSame(expected: 1, actual: $state->onDay(field: 'teacher', reference: 't1', day: 'wed'));
	}//end testRemovingAnUnplacedLessonIsNull()

	/**
	 * A lesson without teacher or group only claims its room.
	 *
	 * @return void
	 */
	public function testALessonWithoutTeacherOrGroupOnlyClaimsItsRoom(): void {
		$state = self::state();
		$state->place(key: 'free', option: self::option(room: 'r9', periods: ['thu-1']));

		self::assertTrue(condition: $state->fits(key: 'math', option: self::option(room: 'r1', periods: ['thu-1'])));
		self::assertFalse(condition: $state->fits(key: 'math', option: self::option(room: 'r9', periods: ['thu-1'])));
	}//end testALessonWithoutTeacherOrGroupOnlyClaimsItsRoom()

	/**
	 * The placement list follows the lesson order, skips unplaced lessons and names period and room.
	 *
	 * @return void
	 */
	public function testThePlacementsFollowTheLessonOrder(): void {
		$state = self::state();
		$state->place(key: 'history', option: self::option(room: 'r2', periods: ['fri-2', 'fri-3']));
		$state->place(key: 'math', option: self::option(room: 'r1', periods: ['fri-1']));

		self::assertSame(
			expected: [
				['lesson' => 'math', 'period' => 'fri-1', 'room' => 'r1'],
				['lesson' => 'history', 'period' => 'fri-2', 'room' => 'r2'],
			],
			actual: $state->placements()
		);
	}//end testThePlacementsFollowTheLessonOrder()

	/**
	 * A placement candidate holds the lesson, its wishes and the state it is priced against.
	 *
	 * @return void
	 */
	public function testACandidateHoldsItsLessonWishesAndState(): void {
		$state     = self::state();
		$candidate = new PlacementCandidate(key: 'math', lesson: ['teacher' => 't1'], soft: [['type' => 'compact']], state: $state);

		self::assertSame(expected: 'math', actual: $candidate->key);
		self::assertSame(expected: ['teacher' => 't1'], actual: $candidate->lesson);
		self::assertSame(expected: [['type' => 'compact']], actual: $candidate->soft);
		self::assertSame(expected: $state, actual: $candidate->state);
	}//end testACandidateHoldsItsLessonWishesAndState()
>>>>>>> origin/tc
}//end class
