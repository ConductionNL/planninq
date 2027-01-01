<?php

/**
 * Tests for StatusTimestampListener: the shared stamp-on-entering, clear-on-leaving rule.
 *
 * @category Tests
 * @package  OCA\Planninq\Tests\Unit\Listener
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

namespace OCA\Planninq\Tests\Unit\Listener;

require_once __DIR__ . '/../Support/ObjectServiceDouble.php';
require_once __DIR__ . '/../Support/InMemoryObjectService.php';

use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Planninq\Kernel\Contracts\TaskScopeResolverInterface;
use OCA\Planninq\Listener\StatusTimestampListener;
use OCA\Planninq\Tests\Unit\Support\InMemoryObjectService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A listener stamps its field when a record enters the stamped statuses and clears it when it leaves.
 *
 * @spec openspec/changes/archive/2026-11-24-retention-on-planninq-records/tasks.md#task-1.1
 */
#[CoversClass(StatusTimestampListener::class)]
class StatusTimestampListenerTest extends TestCase {

	private const NOW = '2026-12-29T10:00:00+00:00';

	/**
	 * A listener for schema "thing" that stamps `doneAt` for the statuses "done" and "closed".
	 *
	 * @param string $slug The schema slug the resolver reports for every object.
	 *
	 * @return StatusTimestampListener
	 */
	private function listener(string $slug = 'thing'): StatusTimestampListener {
		$resolver = $this->createStub(type: TaskScopeResolverInterface::class);
		$resolver->method('planninqSchemaSlug')->willReturn($slug);
		$time = $this->createStub(type: ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new \DateTime(self::NOW));

		return new class($resolver, $time) extends StatusTimestampListener {

			/**
			 * @return string
			 */
			protected function schemaSlug(): string {
				return 'thing';
			}

			/**
			 * @return string
			 */
			protected function timestampField(): string {
				return 'doneAt';
			}

			/**
			 * @return array<int,string>
			 */
			protected function stampedStatuses(): array {
				return ['done', 'closed'];
			}
		};
	}//end listener()

	/**
	 * A record with the given status.
	 *
	 * @param string $status The status.
	 *
	 * @return \OCA\OpenRegister\Db\ObjectEntity
	 */
	private function record(string $status): \OCA\OpenRegister\Db\ObjectEntity {
		return InMemoryObjectService::entity(uuid: 'r1', data: ['status' => $status], register: '1', schema: '2');
	}//end record()

	/**
	 * A record created straight in a stamped status is stamped.
	 *
	 * @return void
	 */
	public function testCreatingInAStampedStatusStamps(): void {
		$event = new ObjectCreatingEvent($this->record(status: 'done'));

		$this->listener()->handle($event);

		self::assertSame(expected: ['doneAt' => self::NOW], actual: $event->getModifiedData());
	}//end testCreatingInAStampedStatusStamps()

	/**
	 * A record created in another status is left alone.
	 *
	 * @return void
	 */
	public function testCreatingInAnotherStatusLeavesTheDataAlone(): void {
		$event = new ObjectCreatingEvent($this->record(status: 'open'));

		$this->listener()->handle($event);

		self::assertSame(expected: [], actual: $event->getModifiedData());
	}//end testCreatingInAnotherStatusLeavesTheDataAlone()

	/**
	 * Entering and leaving the stamped statuses stamps and clears the field.
	 *
	 * @param string       $old      The old status.
	 * @param string       $new      The new status.
	 * @param string|null  $expected The stamp the field gets.
	 *
	 * @return void
	 */
	#[DataProvider('transitions')]
	public function testAStatusChangeAcrossTheStampedSetStampsOrClears(string $old, string $new, ?string $expected): void {
		$event = new ObjectUpdatingEvent($this->record(status: $new), $this->record(status: $old));

		$this->listener()->handle($event);

		self::assertSame(expected: ['doneAt' => $expected], actual: $event->getModifiedData());
	}//end testAStatusChangeAcrossTheStampedSetStampsOrClears()

	/**
	 * @return array<string,array{0:string,1:string,2:string|null}>
	 */
	public static function transitions(): array {
		return [
			'entering done'  => ['open', 'done', self::NOW],
			'entering closed' => ['open', 'closed', self::NOW],
			'leaving done'   => ['done', 'open', null],
			'leaving closed' => ['closed', 'open', null],
		];
	}//end transitions()

	/**
	 * A change that stays inside or outside the stamped set keeps the first stamp.
	 *
	 * @param string $old The old status.
	 * @param string $new The new status.
	 *
	 * @return void
	 */
	#[DataProvider('unchangedSides')]
	public function testAStatusChangeThatKeepsTheSideDoesNotTouchTheStamp(string $old, string $new): void {
		$event = new ObjectUpdatingEvent($this->record(status: $new), $this->record(status: $old));

		$this->listener()->handle($event);

		self::assertSame(expected: [], actual: $event->getModifiedData());
	}//end testAStatusChangeThatKeepsTheSideDoesNotTouchTheStamp()

	/**
	 * @return array<string,array{0:string,1:string}>
	 */
	public static function unchangedSides(): array {
		return [
			'done to closed' => ['done', 'closed'],
			'open to busy'   => ['open', 'busy'],
			'done to done'   => ['done', 'done'],
		];
	}//end unchangedSides()

	/**
	 * An update without an old object counts as coming from no status.
	 *
	 * @return void
	 */
	public function testAnUpdateWithoutAnOldObjectStampsAStampedStatus(): void {
		$event = new ObjectUpdatingEvent($this->record(status: 'closed'), null);

		$this->listener()->handle($event);

		self::assertSame(expected: ['doneAt' => self::NOW], actual: $event->getModifiedData());
	}//end testAnUpdateWithoutAnOldObjectStampsAStampedStatus()

	/**
	 * Objects of another schema are not stamped.
	 *
	 * @return void
	 */
	public function testAnObjectOfAnotherSchemaIsIgnored(): void {
		$event = new ObjectCreatingEvent($this->record(status: 'done'));

		$this->listener(slug: 'other')->handle($event);

		self::assertSame(expected: [], actual: $event->getModifiedData());
	}//end testAnObjectOfAnotherSchemaIsIgnored()

	/**
	 * Events that are neither a create nor an update are ignored.
	 *
	 * @return void
	 */
	public function testAnUnrelatedEventIsIgnored(): void {
		$this->listener()->handle(new Event());

		$this->addToAssertionCount(count: 1);
	}//end testAnUnrelatedEventIsIgnored()
}//end class
