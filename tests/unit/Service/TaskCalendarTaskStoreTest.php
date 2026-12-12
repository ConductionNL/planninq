<?php

/**
 * TaskCalendarTaskStore tests.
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

use OCA\Planninq\Service\TaskCalendarTaskStore;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The calendar export's reads and writes when OpenRegister fails.
 */
class TaskCalendarTaskStoreTest extends TestCase {

	/**
	 * An OpenRegister that refuses every read and write.
	 *
	 * @return ContainerInterface
	 */
	private function failingOpenRegister(): ContainerInterface {
		$objects = new class {
			/**
			 * @var array<int,array<string,mixed>>
			 */
			public array $saves = [];

			/**
			 * @param mixed ...$args Anything.
			 *
			 * @return never
			 */
			public function find(mixed ...$args): never {
				throw new \RuntimeException('object not found');
			}

			/**
			 * @param array<string,mixed> $object The object.
			 * @param mixed               ...$args The rest.
			 *
			 * @return never
			 */
			public function saveObject(array $object, mixed ...$args): never {
				$this->saves[] = $object;
				throw new \RuntimeException('save refused');
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);

		return $container;
	}//end failingOpenRegister()

	/**
	 * A project that cannot be read has no title.
	 *
	 * @return void
	 */
	public function testAnUnreadableProjectHasNoTitle(): void {
		$store = new TaskCalendarTaskStore(container: $this->failingOpenRegister(), logger: $this->createMock(LoggerInterface::class));

		$this->assertSame('', $store->projectTitle(projectId: 'p-1'));
	}//end testAnUnreadableProjectHasNoTitle()

	/**
	 * A UID that cannot be stored is logged, not thrown; the stored task loses its id fields.
	 *
	 * @return void
	 */
	public function testAUidThatCannotBeStoredIsLogged(): void {
		$container = $this->failingOpenRegister();
		$logger    = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Planninq: could not store the calendar UID on a task',
			['task' => 't-1', 'exception' => 'save refused']
		);

		(new TaskCalendarTaskStore(container: $container, logger: $logger))->storeUid(taskId: 't-1', task: ['title' => 'Bouw', '@self' => ['id' => 't-1'], 'id' => 't-1'], uid: 'uid-1@planninq');

		$this->assertSame([['title' => 'Bouw', 'calendarEventUid' => 'uid-1@planninq']], $container->get('x')->saves);
	}//end testAUidThatCannotBeStoredIsLogged()
}//end class
