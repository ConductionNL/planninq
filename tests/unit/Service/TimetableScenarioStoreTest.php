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
}//end class
