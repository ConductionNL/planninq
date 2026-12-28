<?php

/**
 * Tests for PlacementOptions: every start period and room a lesson fits in, the
 * hard wishes that remove options, and the ids of the wishes that did.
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

use OCA\Planninq\Timetabling\PlacementOptions;
use OCA\Planninq\Timetabling\SolverInput;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for PlacementOptions::build().
 *
 * @covers \OCA\Planninq\Timetabling\PlacementOptions
 */
final class PlacementOptionsTest extends TestCase {

	/**
	 * A lesson gets every period and every room of its type when no wish applies.
	 *
	 * @return void
	 */
	public function testALessonGetsEveryPeriodInEveryRoomOfItsType(): void {
		$input  = $this->input(lessons: [$this->lesson(key: 'a', roomType: 'lab')]);
		$result = (new PlacementOptions())->build(input: $input);

		self::assertSame(expected: [['period' => 'mon-1', 'room' => 'lab-1', 'periods' => ['mon-1']], ['period' => 'mon-2', 'room' => 'lab-1', 'periods' => ['mon-2']]], actual: $result['options']['a']);
		self::assertSame(expected: [], actual: $result['blockers']['a']);
	}//end testALessonGetsEveryPeriodInEveryRoomOfItsType()

	/**
	 * A lesson that needs no room type can use every room.
	 *
	 * @return void
	 */
	public function testALessonWithoutARoomTypeUsesEveryRoom(): void {
		$result = (new PlacementOptions())->build(input: $this->input(lessons: [$this->lesson(key: 'a')]));

		self::assertSame(expected: ['lab-1', 'lab-1', 'class-1', 'class-1'], actual: array_column($result['options']['a'], 'room'));
	}//end testALessonWithoutARoomTypeUsesEveryRoom()

	/**
	 * A lesson of two periods only starts where its second period is still in the day.
	 *
	 * @return void
	 */
	public function testALongerLessonOnlyStartsWhereItFits(): void {
		$result = (new PlacementOptions())->build(input: $this->input(lessons: [$this->lesson(key: 'a', roomType: 'class', length: 2)]));

		self::assertSame(expected: [['period' => 'mon-1', 'room' => 'class-1', 'periods' => ['mon-1', 'mon-2']]], actual: $result['options']['a']);
	}//end testALongerLessonOnlyStartsWhereItFits()

	/**
	 * A hard wish removes the options that touch its periods and is named as the blocker; the other options stay.
	 *
	 * @return void
	 */
	public function testAHardWishRemovesItsPeriodsAndIsNamed(): void {
		$wish   = ['id' => 'w-1', 'appliesTo' => 'teacher', 'reference' => 'klaas', 'kind' => 'unavailable', 'periods' => ['mon-1'], 'strength' => 'hard'];
		$input  = $this->input(lessons: [$this->lesson(key: 'a', roomType: 'lab', teacher: 'klaas'), $this->lesson(key: 'b', roomType: 'lab', teacher: 'noor')], wishes: [$wish]);
		$result = (new PlacementOptions())->build(input: $input);

		self::assertSame(expected: ['mon-2'], actual: array_column($result['options']['a'], 'period'));
		self::assertSame(expected: ['w-1'], actual: $result['blockers']['a']);
		self::assertSame(expected: ['mon-1', 'mon-2'], actual: array_column($result['options']['b'], 'period'));
		self::assertSame(expected: [], actual: $result['blockers']['b']);
	}//end testAHardWishRemovesItsPeriodsAndIsNamed()

	/**
	 * A soft wish never removes an option.
	 *
	 * @return void
	 */
	public function testASoftWishRemovesNothing(): void {
		$wish   = ['id' => 'w-2', 'appliesTo' => 'teacher', 'reference' => 'klaas', 'kind' => 'unavailable', 'periods' => ['mon-1'], 'strength' => 'soft'];
		$result = (new PlacementOptions())->build(input: $this->input(lessons: [$this->lesson(key: 'a', roomType: 'lab', teacher: 'klaas')], wishes: [$wish]));

		self::assertSame(expected: ['mon-1', 'mon-2'], actual: array_column($result['options']['a'], 'period'));
		self::assertSame(expected: [], actual: $result['blockers']['a']);
	}//end testASoftWishRemovesNothing()

	/**
	 * A wish that removes several options is named once.
	 *
	 * @return void
	 */
	public function testABlockingWishIsNamedOnce(): void {
		$wish   = ['id' => 'w-3', 'appliesTo' => 'teacher', 'reference' => 'klaas', 'kind' => 'unavailable', 'periods' => ['mon-1', 'mon-2'], 'strength' => 'hard'];
		$result = (new PlacementOptions())->build(input: $this->input(lessons: [$this->lesson(key: 'a', roomType: 'lab', teacher: 'klaas')], wishes: [$wish]));

		self::assertSame(expected: [], actual: $result['options']['a']);
		self::assertSame(expected: ['w-3'], actual: $result['blockers']['a']);
	}//end testABlockingWishIsNamedOnce()

	/**
	 * A grid with two periods on Monday and two rooms.
	 *
	 * @param array<int,array<string,mixed>> $lessons The lessons.
	 * @param array<int,array<string,mixed>> $wishes  The wishes.
	 *
	 * @return SolverInput
	 */
	private function input(array $lessons, array $wishes=[]): SolverInput {
		return new SolverInput(
			periods: ['mon-1', 'mon-2'],
			rooms: [['reference' => 'lab-1', 'capacity' => 20, 'type' => 'lab'], ['reference' => 'class-1', 'capacity' => 30, 'type' => 'class']],
			lessons: $lessons,
			wishes: $wishes,
			source: 'csv',
		);
	}//end input()

	/**
	 * A lesson.
	 *
	 * @param string $key      The lesson key.
	 * @param string $roomType The room type it needs, or none.
	 * @param string $teacher  The teacher.
	 * @param int    $length   The length in periods.
	 *
	 * @return array<string,mixed>
	 */
	private function lesson(string $key, string $roomType='', string $teacher='t', int $length=1): array {
		return ['key' => $key, 'teacher' => $teacher, 'roomType' => $roomType, 'length' => $length];
	}//end lesson()
}//end class
