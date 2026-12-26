<?php

/**
 * ReadsObjectRowId: the id of a row that came back as an entity or as an array.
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
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Service;

use OCA\Planninq\Service\ReadsObjectRowId;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The trait is exercised through a host class that exposes its private reader.
 */
#[CoversTrait(ReadsObjectRowId::class)]
class ReadsObjectRowIdTest extends TestCase {

	/**
	 * The id the trait reads from a row.
	 *
	 * @param mixed $row The row.
	 *
	 * @return string The id.
	 */
	private function idOf(mixed $row): string {
		$host = new class {
			use ReadsObjectRowId;

			/**
			 * Expose the private reader.
			 *
			 * @param mixed $row The row.
			 *
			 * @return string The id.
			 */
			public function read(mixed $row): string {
				return $this->extractId($row);
			}//end read()
		};

		return $host->read($row);
	}//end idOf()

	/**
	 * An entity gives its uuid first, then its id, and an empty uuid does not count.
	 *
	 * @return void
	 */
	public function testAnEntityGivesItsUuidThenItsId(): void {
		$both = new class {
			public function getUuid(): string {
				return 'uuid-1';
			}

			public function getId(): int {
				return 7;
			}
		};
		$emptyUuid = new class {
			public function getUuid(): string {
				return '';
			}

			public function getId(): int {
				return 7;
			}
		};
		$noGetters = new class {
		};

		$this->assertSame('uuid-1', $this->idOf($both));
		$this->assertSame('7', $this->idOf($emptyUuid));
		$this->assertSame('', $this->idOf($noGetters));
	}//end testAnEntityGivesItsUuidThenItsId()

	/**
	 * A getter that throws is skipped, so the next one answers.
	 *
	 * @return void
	 */
	public function testAThrowingGetterIsSkipped(): void {
		$entity = new class {
			public function getUuid(): string {
				throw new RuntimeException('not loaded');
			}

			public function getId(): int {
				return 3;
			}
		};

		$this->assertSame('3', $this->idOf($entity));
	}//end testAThrowingGetterIsSkipped()

	/**
	 * An array row gives its `@self` id first, then its own id, and anything else gives nothing.
	 *
	 * @return void
	 */
	public function testAnArrayGivesItsSelfIdThenItsOwnId(): void {
		$this->assertSame('self-1', $this->idOf(['@self' => ['id' => 'self-1'], 'id' => 'plain']));
		$this->assertSame('plain', $this->idOf(['id' => 'plain']));
		$this->assertSame('', $this->idOf([]));
		$this->assertSame('', $this->idOf('a string'));
		$this->assertSame('', $this->idOf(null));
	}//end testAnArrayGivesItsSelfIdThenItsOwnId()
}//end class
