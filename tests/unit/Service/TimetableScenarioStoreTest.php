<?php

/**
 * TimetableScenarioStore tests.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Planninq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Service;

use OCA\Planninq\Service\TimetableScenarioStore;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * The scenario store when OpenRegister does not answer.
 */
class TimetableScenarioStoreTest extends TestCase {

	/**
	 * A store over an OpenRegister that finds nothing and stores nothing.
	 *
	 * @return TimetableScenarioStore
	 */
	private function store(): TimetableScenarioStore {
		$objects = new class {
			/**
			 * @var array<int,array<string,mixed>>
			 */
			public array $saved = [];

			/**
			 * @param mixed ...$args Anything.
			 *
			 * @return never
			 */
			public function find(mixed ...$args): never {
				throw new RuntimeException('Object not found');
			}

			/**
			 * @param array<string,mixed> $object The object.
			 * @param mixed               ...$args The rest.
			 *
			 * @return null
			 */
			public function saveObject(array $object, mixed ...$args): ?object {
				$this->saved[] = $object;
				return null;
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);

		return new TimetableScenarioStore(container: $container);
	}//end store()

	/**
	 * A scenario OpenRegister cannot find does not exist.
	 *
	 * @return void
	 */
	public function testAnUnknownScenarioLoadsAsNull(): void {
		$this->assertNull($this->store()->load(id: 's-404'));
	}//end testAnUnknownScenarioLoadsAsNull()

	/**
	 * A save OpenRegister answers with nothing is an error.
	 *
	 * @return void
	 */
	public function testASaveWithoutAnAnswerIsAnError(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('OpenRegister did not store the scenario.');

		$this->store()->save(id: 's-1', data: ['title' => 'Try', '@self' => ['id' => 's-1'], 'id' => 's-1']);
	}//end testASaveWithoutAnAnswerIsAnError()

	/**
	 * A store whose search answers these rows, whatever the filters.
	 *
	 * @param array<int,array<string,mixed>> $rows The rows.
	 *
	 * @return TimetableScenarioStore
	 */
	private function storeWith(array $rows): TimetableScenarioStore {
		$objects = new class($rows) {
			public function __construct(private array $rows) {
			}

			public function searchObjectsBySlug(mixed ...$args): array {
				return ['results' => $this->rows];
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);

		return new TimetableScenarioStore(container: $container);
	}//end storeWith()

	/**
	 * Scheduled lessons are re-checked here: only scheduled ones that start inside the window, bounds included.
	 *
	 * @return void
	 */
	public function testScheduledLessonsKeepOnlyScheduledOnesInsideTheWindow(): void {
		$store = $this->storeWith(rows: [
			['id' => 'a', 'status' => 'scheduled', 'startsAt' => '2026-10-05T09:00:00+00:00'],
			['id' => 'b', 'status' => 'draft', 'startsAt' => '2026-10-05T10:00:00+00:00'],
			['id' => 'c', 'status' => 'scheduled', 'startsAt' => '2026-10-12T09:00:00+00:00'],
			['id' => 'd', 'status' => 'scheduled', 'startsAt' => ''],
			['id' => 'e', 'status' => 'scheduled', 'startsAt' => '2026-10-09T17:00:00+00:00'],
		]);

		$lessons = $store->scheduledLessons(from: '2026-10-05T09:00:00+00:00', to: '2026-10-09T17:00:00+00:00');

		$this->assertSame(['a', 'e'], array_column($lessons, 'id'));
	}//end testScheduledLessonsKeepOnlyScheduledOnesInsideTheWindow()

	/**
	 * Lessons from a source keep drafts and scheduled ones of that source inside the window.
	 *
	 * @return void
	 */
	public function testLessonsFromKeepOnlyThatSourceInsideTheWindow(): void {
		$store = $this->storeWith(rows: [
			['id' => 'a', 'sourceSystem' => 'generator', 'status' => 'draft', 'startsAt' => '2026-10-05T09:00:00+00:00'],
			['id' => 'b', 'sourceSystem' => 'manual', 'startsAt' => '2026-10-05T10:00:00+00:00'],
			['id' => 'c', 'sourceSystem' => 'generator', 'status' => 'scheduled', 'startsAt' => '2026-10-04T09:00:00+00:00'],
			['id' => 'd', 'sourceSystem' => 'generator', 'status' => 'scheduled', 'startsAt' => '2026-10-06T09:00:00+00:00'],
		]);

		$lessons = $store->lessonsFrom(source: 'generator', from: '2026-10-05T00:00:00+00:00', to: '2026-10-09T23:59:59+00:00');

		$this->assertSame(['a', 'd'], array_column($lessons, 'id'));
	}//end testLessonsFromKeepOnlyThatSourceInsideTheWindow()
}//end class
