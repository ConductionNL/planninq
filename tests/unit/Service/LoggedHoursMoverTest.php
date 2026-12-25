<?php

/**
 * Tests for LoggedHoursMover.
 *
 * Which rows still have hours to move, and how a reference reads.
 * The move itself is covered through MoveLoggedHoursToHumaniqTest and
 * LoggedHoursHandoverListenerTest.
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
 * @spec openspec/changes/archive/2026-11-28-plannedtimeentry-reads-humaniqs-hours/specs/time-hours-owner/spec.md#requirement-logged-hours-are-stored-once-on-humaniqs-time-entry
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Service;

require_once __DIR__ . '/../Support/ObjectServiceDouble.php';
require_once __DIR__ . '/../Support/InMemoryObjectService.php';

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Planninq\Service\LoggedHoursMover;
use OCA\Planninq\Tests\Unit\Support\InMemoryObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 *
 * @spec openspec/changes/archive/2026-11-28-plannedtimeentry-reads-humaniqs-hours/specs/time-hours-owner/spec.md#requirement-logged-hours-are-stored-once-on-humaniqs-time-entry
 */
#[CoversClass(\OCA\Planninq\Service\LoggedHoursMover::class)]
#[UsesClass(\OCA\Planninq\Service\ObjectRows::class)]
class LoggedHoursMoverTest extends TestCase {

	/**
	 * A row has hours to move only when it carries minutes and references no humaniq entry.
	 *
	 * @return void
	 */
	public function testOnlyUnreferencedRowsWithMinutesHaveHoursToMove(): void {
		$mover = $this->mover();

		self::assertTrue(condition: $mover->hasHoursToMove(data: ['duration' => 30]));
		self::assertTrue(condition: $mover->hasHoursToMove(data: ['duration' => '15', 'timeEntry' => '  ']));
		self::assertFalse(condition: $mover->hasHoursToMove(data: ['duration' => 30, 'timeEntry' => 'owner-1']));
		self::assertFalse(condition: $mover->hasHoursToMove(data: ['duration' => 30, 'timeEntry' => ['id' => 'owner-1']]));
		self::assertFalse(condition: $mover->hasHoursToMove(data: ['duration' => 0]));
		self::assertFalse(condition: $mover->hasHoursToMove(data: []));
	}//end testOnlyUnreferencedRowsWithMinutesHaveHoursToMove()

	/**
	 * A reference reads as a uuid from a string, a resolved object or its `@self`.
	 *
	 * @return void
	 */
	public function testAReferenceReadsAsItsUuid(): void {
		$mover = $this->mover();

		self::assertSame(expected: 'abc', actual: $mover->referenceId(value: ' abc '));
		self::assertSame(expected: 'abc', actual: $mover->referenceId(value: ['id' => 'abc']));
		self::assertSame(expected: 'self', actual: $mover->referenceId(value: ['@self' => ['id' => 'self'], 'id' => 'abc']));
		self::assertSame(expected: '', actual: $mover->referenceId(value: null));
		self::assertSame(expected: '', actual: $mover->referenceId(value: 42));
	}//end testAReferenceReadsAsItsUuid()

	/**
	 * The minutes on a row become hours to two decimals on the owner's entry.
	 *
	 * @return void
	 */
	public function testMinutesBecomeHoursToTwoDecimals(): void {
		self::assertSame(expected: 0.33, actual: $this->mover()->ownerEntry(data: ['duration' => 20])['hours']);
	}//end testMinutesBecomeHoursToTwoDecimals()

	/**
	 * A row moves through the container's ObjectService: humaniq gets the
	 * entry under the row's derived uuid, then the planninq row is saved
	 * silently, pointing at it.
	 *
	 * @return void
	 */
	public function testMoveRowBooksTheHoursAndPointsTheRowAtThem(): void {
		$objects = new InMemoryObjectService();
		$mover = new LoggedHoursMover(
			container: $this->containerAnswering(service: $objects),
			logger: $this->createMock(type: LoggerInterface::class)
		);

		$moved = $mover->moveRow(row: ['id' => 'row-1', 'data' => ['duration' => 90, 'user' => 'anna', 'task' => 'task-1']]);

		self::assertTrue(condition: $moved);
		self::assertCount(expectedCount: 2, haystack: $objects->saves);
		$owner = LoggedHoursMover::ownerUuid(plannedId: 'row-1');
		self::assertSame(expected: ['humaniq', 'TimeEntry', $owner, false, false], actual: [
			$objects->saves[0]['register'],
			$objects->saves[0]['schema'],
			$objects->saves[0]['uuid'],
			$objects->saves[0]['_rbac'],
			$objects->saves[0]['silent'],
		]);
		self::assertSame(expected: 1.5, actual: $objects->rows['TimeEntry'][$owner]['hours']);
		self::assertSame(expected: ['planninq', 'plannedTimeEntry', 'row-1', true, false], actual: [
			$objects->saves[1]['register'],
			$objects->saves[1]['schema'],
			$objects->saves[1]['uuid'],
			$objects->saves[1]['silent'],
			$objects->saves[1]['_multitenancy'],
		]);
		self::assertSame(expected: $owner, actual: $objects->rows['plannedTimeEntry']['row-1']['timeEntry']);
	}//end testMoveRowBooksTheHoursAndPointsTheRowAtThem()

	/**
	 * Without OpenRegister the row is logged and reported as not moved.
	 *
	 * @return void
	 */
	public function testMoveRowWithoutOpenRegisterLogsAndLeavesTheRow(): void {
		$container = $this->createMock(type: ContainerInterface::class);
		$container->expects($this->once())
			->method('get')
			->with(LoggedHoursMover::OBJECT_SERVICE)
			->willThrowException(new \RuntimeException('no openregister'));
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())
			->method('error')
			->with(
				$this->stringContains(string: 'OpenRegister could not be reached'),
				['object' => 'row-1', 'exception' => 'no openregister']
			);

		$mover = new LoggedHoursMover(container: $container, logger: $logger);

		self::assertFalse(condition: $mover->moveRow(row: ['id' => 'row-1', 'data' => ['duration' => 30]]));
	}//end testMoveRowWithoutOpenRegisterLogsAndLeavesTheRow()

	/**
	 * A humaniq answer without an id is a failure: logged, and the planninq
	 * row is not saved with an empty reference.
	 *
	 * @return void
	 */
	public function testAnOwnerAnswerWithoutAnIdLeavesTheRowUnreferenced(): void {
		$objects = new class extends InMemoryObjectService {
			/**
			 * Store the save as the parent does, then answer no object.
			 *
			 * @param array|object      $object        The object.
			 * @param ObjectSaveOptions $options       The save options.
			 * @param bool              $_rbac         Whether RBAC applies.
			 * @param bool              $_multitenancy Whether multitenancy applies.
			 *
			 * @return object|null
			 */
			public function saveObject(
				array|object $object,
				ObjectSaveOptions $options = new ObjectSaveOptions(),
				bool $_rbac = true,
				bool $_multitenancy = true
			): ?object {
				parent::saveObject(object: $object, options: $options, _rbac: $_rbac, _multitenancy: $_multitenancy);
				return null;
			}
		};
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())
			->method('error')
			->with(
				$this->stringContains(string: 'could not be moved to humaniq'),
				['object' => 'row-2', 'exception' => 'humaniq answered the time entry without an id']
			);

		$mover = new LoggedHoursMover(container: $this->containerAnswering(service: $objects), logger: $logger);

		self::assertFalse(condition: $mover->move(objectService: $objects, row: ['id' => 'row-2', 'data' => ['duration' => 30]]));
		self::assertCount(expectedCount: 1, haystack: $objects->saves);
		self::assertArrayNotHasKey(key: 'plannedTimeEntry', array: $objects->rows);
	}//end testAnOwnerAnswerWithoutAnIdLeavesTheRowUnreferenced()

	/**
	 * The owner entry carries every field, the task as the polymorphic pair
	 * and the project as a plain id, resolved references included.
	 *
	 * @return void
	 */
	public function testTheOwnerEntryNamesTaskAndProject(): void {
		$entry = $this->mover()->ownerEntry(data: [
			'date' => '2026-12-07',
			'duration' => 45,
			'user' => 'bram',
			'description' => 'Overleg',
			'billable' => 1,
			'project' => ['@self' => ['id' => 'project-1']],
			'task' => ' task-1 ',
		]);

		self::assertSame(expected: [
			'date' => '2026-12-07',
			'hours' => 0.75,
			'userId' => 'bram',
			'description' => 'Overleg',
			'billable' => true,
			'projectId' => 'project-1',
			'domainObjectType' => 'planninq:task',
			'domainObjectRef' => 'task-1',
		], actual: $entry);
	}//end testTheOwnerEntryNamesTaskAndProject()

	/**
	 * The derived uuid is stable per row, differs between rows and is shaped
	 * as a version 4 uuid with an RFC 4122 variant.
	 *
	 * @return void
	 */
	public function testTheOwnerUuidIsStableAndVersionFourShaped(): void {
		$uuid = LoggedHoursMover::ownerUuid(plannedId: 'row-1');

		self::assertSame(expected: $uuid, actual: LoggedHoursMover::ownerUuid(plannedId: 'row-1'));
		self::assertNotSame(expected: $uuid, actual: LoggedHoursMover::ownerUuid(plannedId: 'row-2'));
		self::assertMatchesRegularExpression(
			pattern: '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/',
			string: $uuid
		);
		$hex = md5('planninq-hours:row-1');
		self::assertSame(expected: substr($hex, 0, 8) . '-' . substr($hex, 8, 4), actual: substr($uuid, 0, 13));
	}//end testTheOwnerUuidIsStableAndVersionFourShaped()

	/**
	 * A container that answers the given ObjectService.
	 *
	 * @param object $service The ObjectService double.
	 *
	 * @return ContainerInterface
	 */
	private function containerAnswering(object $service): ContainerInterface {
		$container = $this->createMock(type: ContainerInterface::class);
		$container->method('get')->with(LoggedHoursMover::OBJECT_SERVICE)->willReturn($service);
		return $container;
	}//end containerAnswering()

	/**
	 * The mover over a logger double.
	 *
	 * @return LoggedHoursMover
	 */
	private function mover(): LoggedHoursMover {
		return new LoggedHoursMover(
			container: $this->createMock(type: ContainerInterface::class),
			logger: $this->createMock(type: LoggerInterface::class)
		);
	}//end mover()
}//end class
