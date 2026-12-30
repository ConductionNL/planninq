<?php

/**
 * Tests for ProjectCopyRun.
 *
 * The state of one project copy: its plan read with defaults, and dates
 * moved by the copy's shift.
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Service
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
 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/tasks.md#task-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Planninq\Service\ProjectCopyRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 *
 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/tasks.md#task-1.2
 */
#[CoversClass(\OCA\Planninq\Service\ProjectCopyRun::class)]
class ProjectCopyRunTest extends TestCase {

	/**
	 * Dates move by the shift in both directions, across a month end.
	 *
	 * @return void
	 */
	public function testDatesMoveByTheShift(): void {
		$dates = ['startDate' => new DateTimeImmutable('2026-01-30'), 'dueDate' => new DateTimeImmutable('2026-03-01')];

		self::assertSame(
			expected: ['startDate' => '2026-02-02', 'dueDate' => '2026-03-04'],
			actual: $this->copyRun(plan: ['shiftDays' => 3])->shifted(dates: $dates)
		);
		self::assertSame(
			expected: ['startDate' => '2026-01-28', 'dueDate' => '2026-02-27'],
			actual: $this->copyRun(plan: ['shiftDays' => -2])->shifted(dates: $dates)
		);
		self::assertSame(
			expected: ['startDate' => '2026-01-30', 'dueDate' => '2026-03-01'],
			actual: $this->copyRun(plan: ['shiftDays' => 0])->shifted(dates: $dates)
		);
	}//end testDatesMoveByTheShift()

	/**
	 * Without a shift no date is copied: every field is null.
	 *
	 * @return void
	 */
	public function testWithoutAShiftEveryDateIsNull(): void {
		self::assertSame(
			expected: ['startDate' => null, 'dueDate' => null],
			actual: $this->copyRun(plan: [])->shifted(dates: [
				'startDate' => new DateTimeImmutable('2026-01-30'),
				'dueDate' => new DateTimeImmutable('2026-03-01'),
			])
		);
		self::assertSame(expected: [], actual: $this->copyRun(plan: ['shiftDays' => 5])->shifted(dates: []));
	}//end testWithoutAShiftEveryDateIsNull()

	/**
	 * The plan is read with defaults: no parts, no shift, an empty identity,
	 * and a partial identity keeps what it names.
	 *
	 * @return void
	 */
	public function testThePlanIsReadWithDefaults(): void {
		$service = new stdClass();
		$empty = new ProjectCopyRun(objectService: $service, sourceId: 'source-1', plan: []);

		self::assertSame(expected: $service, actual: $empty->objectService);
		self::assertSame(expected: 'source-1', actual: $empty->sourceId);
		self::assertSame(expected: [], actual: $empty->parts);
		self::assertNull(actual: $empty->shiftDays);
		self::assertSame(expected: ['title' => '', 'key' => '', 'owner' => ''], actual: $empty->identity);
		self::assertSame(expected: ['', [], []], actual: [$empty->projectId, $empty->idMap, $empty->created]);

		$full = $this->copyRun(plan: [
			'parts' => ['tasks' => true, 'phases' => false],
			'shiftDays' => 7,
			'identity' => ['title' => 'Copy', 'owner' => 'anna'],
		]);
		self::assertSame(expected: ['tasks' => true, 'phases' => false], actual: $full->parts);
		self::assertSame(expected: 7, actual: $full->shiftDays);
		self::assertSame(expected: ['title' => 'Copy', 'owner' => 'anna', 'key' => ''], actual: $full->identity);
	}//end testThePlanIsReadWithDefaults()

	/**
	 * A day is an existing `YYYY-MM-DD` at midnight, anything else is null.
	 *
	 * @return void
	 */
	public function testADayIsAnExistingIsoDate(): void {
		$this->assertSame(expected: '2026-03-01', actual: ProjectCopyRun::day(value: '2026-03-01')?->format('Y-m-d'));
		$this->assertSame(expected: '00:00:00', actual: ProjectCopyRun::day(value: '2026-03-01')?->format('H:i:s'));
		$this->assertNull(actual: ProjectCopyRun::day(value: '2026-02-30'));
		$this->assertNull(actual: ProjectCopyRun::day(value: '01-03-2026'));
	}//end testADayIsAnExistingIsoDate()

	/**
	 * The shift is the days between the two starts; no new start keeps the dates, an unreadable start copies none.
	 *
	 * @return void
	 */
	public function testTheShiftIsTheDaysBetweenTheStarts(): void {
		$this->assertSame(expected: 14, actual: ProjectCopyRun::shiftDays(sourceStart: '2026-03-01', newStart: '2026-03-15'));
		$this->assertSame(expected: -28, actual: ProjectCopyRun::shiftDays(sourceStart: '2026-03-01', newStart: '2026-02-01'));
		$this->assertSame(expected: 0, actual: ProjectCopyRun::shiftDays(sourceStart: '', newStart: ''));
		$this->assertNull(actual: ProjectCopyRun::shiftDays(sourceStart: '', newStart: '2026-03-15'));
		$this->assertNull(actual: ProjectCopyRun::shiftDays(sourceStart: '2026-03-01', newStart: '2026-02-30'));
		$this->assertSame(expected: 14, actual: $this->copyRun(plan: ['starts' => ['source' => '2026-03-01', 'new' => '2026-03-15']])->shiftDays);
	}//end testTheShiftIsTheDaysBetweenTheStarts()

	/**
	 * Only a row's valid dates are read, as days.
	 *
	 * @return void
	 */
	public function testDatesOfReadsOnlyValidDates(): void {
		$dates = $this->copyRun(plan: [])->datesOf(fields: ['startDate', 'dueDate', 'endDate'], data: ['startDate' => '2026-03-01', 'dueDate' => 'soon', 'title' => 'x']);

		$this->assertSame(expected: ['startDate'], actual: array_keys($dates));
		$this->assertSame(expected: '2026-03-01', actual: $dates['startDate']->format('Y-m-d'));
	}//end testDatesOfReadsOnlyValidDates()

	/**
	 * A run over a stand-in ObjectService.
	 *
	 * @param array<string,mixed> $plan The copy plan.
	 *
	 * @return ProjectCopyRun
	 */
	private function copyRun(array $plan): ProjectCopyRun {
		return new ProjectCopyRun(objectService: new stdClass(), sourceId: 'source-1', plan: $plan);
	}//end copyRun()
}//end class
