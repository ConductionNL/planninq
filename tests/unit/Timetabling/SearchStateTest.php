<?php

/**
 * Tests for SearchState.
 *
 * A lesson is placed only where its teacher, group and room are free, and
 * leaves them free again when it is taken away.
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
 *
 * @spec openspec/changes/archive/2026-09-30-timetabling-generator/tasks.md#task-5.1
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Timetabling;

use OCA\Planninq\Timetabling\SearchState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/archive/2026-09-30-timetabling-generator/tasks.md#task-5.1
 */
#[CoversClass(\OCA\Planninq\Timetabling\SearchState::class)]
class SearchStateTest extends TestCase {

	private function state(): SearchState {
		return new SearchState([
			'a' => ['teacher' => 't1', 'group' => 'g1'],
			'b' => ['teacher' => 't1', 'group' => 'g2'],
			'c' => ['teacher' => 't2', 'group' => 'g1'],
			'd' => ['teacher' => 't3', 'group' => 'g3'],
		]);
	}

	/**
	 * @return array{period:string,room:string,periods:array<int,string>}
	 */
	private static function option(string $period, string $room, array $periods = []): array {
		return ['period' => $period, 'room' => $room, 'periods' => ($periods === [] ? [$period] : $periods)];
	}

	public function testALessonIsPlacedWhereEverythingIsFree(): void {
		$state = $this->state();

		$this->assertTrue($state->place('a', self::option('mon-1', 'r1')));
		$this->assertSame(self::option('mon-1', 'r1'), $state->option('a'));
	}

	public function testTheSameTeacherGroupOrRoomCannotBeBookedTwiceInOnePeriod(): void {
		$state = $this->state();
		$state->place('a', self::option('mon-1', 'r1'));

		$this->assertFalse($state->place('b', self::option('mon-1', 'r2')), 'same teacher');
		$this->assertFalse($state->place('c', self::option('mon-1', 'r2')), 'same group');
		$this->assertFalse($state->place('d', self::option('mon-1', 'r1')), 'same room');
		$this->assertNull($state->option('b'));
		$this->assertTrue($state->place('d', self::option('mon-1', 'r2')));
	}

	public function testALongLessonBlocksEveryPeriodItSpans(): void {
		$state = $this->state();
		$state->place('a', self::option('mon-1', 'r1', ['mon-1', 'mon-2']));

		$this->assertFalse($state->fits('d', self::option('mon-2', 'r1')));
		$this->assertTrue($state->fits('d', self::option('mon-3', 'r1')));
	}

	public function testRemovingALessonFreesItsPeriodsAndReturnsItsOption(): void {
		$state = $this->state();
		$option = self::option('mon-1', 'r1');
		$state->place('a', $option);

		$this->assertSame($option, $state->remove('a'));
		$this->assertNull($state->option('a'));
		$this->assertTrue($state->fits('b', self::option('mon-1', 'r1')));
		$this->assertNull($state->remove('a'), 'nothing left to remove');
	}

	public function testLessonsPerDayAreCountedPerTeacherAndGroup(): void {
		$state = $this->state();
		$state->place('a', self::option('mon-1', 'r1'));
		$state->place('b', self::option('mon-2', 'r1'));
		$state->place('c', self::option('tue-1', 'r1'));

		$this->assertSame(2, $state->onDay('teacher', 't1', 'mon'));
		$this->assertSame(1, $state->onDay('group', 'g1', 'mon'));
		$this->assertSame(1, $state->onDay('group', 'g1', 'tue'));
		$this->assertSame(0, $state->onDay('teacher', 't2', 'mon'));

		$state->remove('b');
		$this->assertSame(1, $state->onDay('teacher', 't1', 'mon'));
	}

	public function testPlacementsListOnlyPlacedLessonsInLessonOrder(): void {
		$state = $this->state();
		$state->place('c', self::option('mon-2', 'r2'));
		$state->place('a', self::option('mon-1', 'r1'));

		$this->assertSame(
			[
				['lesson' => 'a', 'period' => 'mon-1', 'room' => 'r1'],
				['lesson' => 'c', 'period' => 'mon-2', 'room' => 'r2'],
			],
			$state->placements()
		);
	}
}
