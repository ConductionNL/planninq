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
use OCA\Planninq\Service\RandomUuid;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 *
 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/tasks.md#task-1.2
 */
#[CoversClass(\OCA\Planninq\Service\ProjectCopyRun::class)]
#[UsesClass(RandomUuid::class)]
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
	 * Without OpenRegister's bulk save the caller saves the copies itself; with nothing to copy there is nothing to do.
	 *
	 * @return void
	 */
	public function testCreateAllNeedsTheBulkSave(): void {
		$run = $this->copyRun(plan: []);

		$this->assertFalse($run->createAll(schema: 'column', copies: ['old-1' => ['title' => 'To do']]));
		$this->assertTrue($run->createAll(schema: 'column', copies: []));
		$this->assertSame(expected: [], actual: $run->created);
	}//end testCreateAllNeedsTheBulkSave()

	/**
	 * Every copy gets a new uuid, is created in one write and is remembered for the clean-up.
	 *
	 * @return void
	 */
	public function testCreateAllWritesEveryCopyOnce(): void {
		$store = $this->bulkStore(saved: 2);
		$run   = new ProjectCopyRun(objectService: $store, sourceId: 'source-1', plan: []);

		$this->assertTrue($run->createAll(schema: 'column', copies: ['old-1' => ['title' => 'To do'], 'old-2' => ['title' => 'Done']]));

		$this->assertCount(expectedCount: 1, haystack: $store->writes);
		[$rows, $options] = $store->writes[0];
		$this->assertSame(expected: ['planninq', 'column'], actual: [$options->defaults->register, $options->defaults->schema]);
		$this->assertSame(expected: [true, true, true], actual: [$options->validation, $options->events, $options->audit]);
		$this->assertSame(expected: [$run->idMap['old-1'], $run->idMap['old-2']], actual: array_column($rows, 'id'));
		$this->assertSame(expected: ['To do', 'Done'], actual: array_column($rows, 'title'));
		$this->assertNotSame(expected: $run->idMap['old-1'], actual: $run->idMap['old-2']);
		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $run->idMap['old-1']);
		$this->assertSame(expected: [['column', $run->idMap['old-1']], ['column', $run->idMap['old-2']]], actual: $run->created);
	}//end testCreateAllWritesEveryCopyOnce()

	/**
	 * A short bulk write throws, and every copy it was given is left for the clean-up.
	 *
	 * @return void
	 */
	public function testAShortCreateAllThrows(): void {
		$run = new ProjectCopyRun(objectService: $this->bulkStore(saved: 1), sourceId: 'source-1', plan: []);

		try {
			$run->createAll(schema: 'projectPhase', copies: ['old-1' => ['title' => 'Intake'], 'old-2' => ['title' => 'Build']]);
			$this->fail('a short write must throw');
		} catch (\RuntimeException $e) {
			$this->assertStringContainsString(needle: '1 of 2', haystack: $e->getMessage());
		}

		$this->assertCount(expectedCount: 2, haystack: $run->created);
	}//end testAShortCreateAllThrows()

	/**
	 * A stand-in ObjectService whose bulk save records its writes and reports a number created.
	 *
	 * @param int $saved The number of objects each write reports as created.
	 *
	 * @return object
	 */
	private function bulkStore(int $saved): object {
		return new class($saved) {
			/**
			 * Every bulk write, as [rows, options].
			 *
			 * @var list<array{0: array, 1: object}>
			 */
			public array $writes = [];

			/**
			 * Constructor.
			 *
			 * @param int $saved The number each write reports as created.
			 */
			public function __construct(private readonly int $saved) {
			}

			/**
			 * Record the write.
			 *
			 * @param array  $objects       The rows.
			 * @param object $options       The options.
			 * @param bool   $_rbac         Whether RBAC applies.
			 * @param bool   $_multitenancy Whether multitenancy applies.
			 *
			 * @return array
			 */
			public function saveObjects(array $objects, object $options, bool $_rbac = true, bool $_multitenancy = true): array {
				$this->writes[] = [$objects, $options];

				return ['statistics' => ['saved' => $this->saved]];
			}
		};
	}//end bulkStore()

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
