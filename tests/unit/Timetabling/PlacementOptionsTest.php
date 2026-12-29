<?php

/**
 * Tests for PlacementOptions.
 *
 * Every lesson gets the slots its room type and length allow, minus those a
 * hard wish forbids, and the wishes that took slots away are named.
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

use OCA\Planninq\Timetabling\PlacementOptions;
use OCA\Planninq\Timetabling\SolverInput;
use OCA\Planninq\Timetabling\WishChecker;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/archive/2026-09-30-timetabling-generator/tasks.md#task-5.1
 */
#[CoversClass(\OCA\Planninq\Timetabling\PlacementOptions::class)]
#[UsesClass(\OCA\Planninq\Timetabling\SolverInput::class)]
#[UsesClass(\OCA\Planninq\Timetabling\WeekGrid::class)]
#[UsesClass(\OCA\Planninq\Timetabling\WishChecker::class)]
class PlacementOptionsTest extends TestCase {

	/**
	 * @param array<int,array<string,mixed>> $lessons
	 * @param array<int,array<string,mixed>> $wishes
	 */
	private function input(array $lessons, array $wishes = []): SolverInput {
		return new SolverInput(
			periods: ['mon-1', 'mon-2', 'tue-1'],
			rooms: [
				['reference' => 'r1', 'type' => 'classroom'],
				['reference' => 'r2', 'type' => 'lab'],
			],
			lessons: $lessons,
			wishes: $wishes,
			source: 'test',
		);
	}

	public function testALessonOfOnePeriodGetsEveryPeriodInEveryRoomOfItsType(): void {
		$built = (new PlacementOptions(new WishChecker()))->build($this->input([['key' => 'a', 'roomType' => 'lab']]));

		$this->assertSame(
			[
				['period' => 'mon-1', 'room' => 'r2', 'periods' => ['mon-1']],
				['period' => 'mon-2', 'room' => 'r2', 'periods' => ['mon-2']],
				['period' => 'tue-1', 'room' => 'r2', 'periods' => ['tue-1']],
			],
			$built['options']['a']
		);
		$this->assertSame([], $built['blockers']['a']);
	}

	public function testALessonWithoutARoomTypeMayUseAnyRoom(): void {
		$built = (new PlacementOptions(new WishChecker()))->build($this->input([['key' => 'a']]));

		$this->assertCount(6, $built['options']['a']);
	}

	public function testALongLessonStartsOnlyWhereItsWholeSpanFitsInTheDay(): void {
		$built = (new PlacementOptions(new WishChecker()))->build($this->input([['key' => 'a', 'length' => 2, 'roomType' => 'lab']]));

		$this->assertSame(
			[['period' => 'mon-1', 'room' => 'r2', 'periods' => ['mon-1', 'mon-2']]],
			$built['options']['a']
		);
	}

	public function testAHardWishRemovesTheSlotsItForbidsAndIsNamedAsABlocker(): void {
		$wishes = [
			['id' => 'w1', 'strength' => 'hard', 'kind' => 'unavailable', 'appliesTo' => 'teacher', 'reference' => 't1', 'periods' => ['mon-1']],
			['id' => 'w2', 'strength' => 'soft', 'kind' => 'unavailable', 'appliesTo' => 'teacher', 'reference' => 't1', 'periods' => ['mon-2']],
		];
		$lessons = [['key' => 'a', 'teacher' => 't1', 'roomType' => 'lab'], ['key' => 'b', 'teacher' => 't2', 'roomType' => 'lab']];

		$built = (new PlacementOptions(new WishChecker()))->build($this->input($lessons, $wishes));

		$this->assertSame(['mon-2', 'tue-1'], array_column($built['options']['a'], 'period'));
		$this->assertSame(['w1'], $built['blockers']['a']);
		$this->assertCount(3, $built['options']['b'], 'a lesson the wish does not concern keeps every slot');
		$this->assertSame([], $built['blockers']['b']);
	}
}
