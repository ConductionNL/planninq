<?php

/**
 * ObjectFieldMerge tests.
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

use OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions;
use OCA\Planninq\Service\ObjectFieldMerge;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * One bulk write per schema, as the system, counting what OpenRegister wrote.
 */
#[CoversClass(ObjectFieldMerge::class)]
class ObjectFieldMergeTest extends TestCase {

	/**
	 * A bulk save double that records its calls and answers with the statistics it is given.
	 *
	 * @param array<string,int> $statistics The statistics to answer.
	 *
	 * @return object
	 */
	private function objectService(array $statistics): object {
		return new class($statistics) {
			/**
			 * The calls, as [rows, options, rbac, multitenancy].
			 *
			 * @var list<array{0: array, 1: BulkSaveOptions, 2: bool, 3: bool}>
			 */
			public array $calls = [];

			/**
			 * Constructor.
			 *
			 * @param array<string,int> $statistics The statistics to answer.
			 */
			public function __construct(private array $statistics) {
			}

			/**
			 * Record a bulk save.
			 *
			 * @param array           $objects       The rows.
			 * @param BulkSaveOptions $options       The options.
			 * @param bool            $_rbac         Whether RBAC applies.
			 * @param bool            $_multitenancy Whether multitenancy applies.
			 *
			 * @return array
			 */
			public function saveObjects(array $objects, BulkSaveOptions $options, bool $_rbac = true, bool $_multitenancy = true): array {
				$this->calls[] = [$objects, $options, $_rbac, $_multitenancy];
				return ['statistics' => $this->statistics];
			}
		};
	}//end objectService()

	/**
	 * Every object goes in one call, as a row with its id and only the fields to write, with no events, audit or validation.
	 *
	 * @return void
	 */
	public function testTheFieldsGoInOneSystemBulkWrite(): void {
		$objects = $this->objectService(statistics: ['updated' => 2, 'unchanged' => 0]);

		$result = (new ObjectFieldMerge())->merge(objectService: $objects, schema: 'task', fields: ['t-1' => ['members' => ['anna']], 't-2' => ['members' => ['anna']]]);

		$this->assertSame(['written' => 2, 'refused' => 0], $result);
		$this->assertCount(1, $objects->calls);
		[$rows, $options, $rbac, $multitenancy] = $objects->calls[0];
		$this->assertSame([['id' => 't-1', 'members' => ['anna']], ['id' => 't-2', 'members' => ['anna']]], $rows);
		$this->assertSame('planninq', $options->defaults->register);
		$this->assertSame('task', $options->defaults->schema);
		$this->assertFalse($options->validation);
		$this->assertFalse($options->events);
		$this->assertFalse($options->audit);
		$this->assertFalse($rbac);
		$this->assertFalse($multitenancy);
	}//end testTheFieldsGoInOneSystemBulkWrite()

	/**
	 * A row OpenRegister refused counts as refused; one already in step counts as written.
	 *
	 * @return void
	 */
	public function testRefusedRowsAreCounted(): void {
		$objects = $this->objectService(statistics: ['updated' => 1, 'unchanged' => 1, 'invalid' => 1]);

		$result = (new ObjectFieldMerge())->merge(objectService: $objects, schema: 'column', fields: ['a' => ['x' => 1], 'b' => ['x' => 1], 'c' => ['x' => 1]]);

		$this->assertSame(['written' => 2, 'refused' => 1], $result);
	}//end testRefusedRowsAreCounted()

	/**
	 * Nothing to write sends nothing.
	 *
	 * @return void
	 */
	public function testNoFieldsSendNothing(): void {
		$objects = $this->objectService(statistics: []);

		$this->assertSame(['written' => 0, 'refused' => 0], (new ObjectFieldMerge())->merge(objectService: $objects, schema: 'task', fields: []));
		$this->assertSame([], $objects->calls);
	}//end testNoFieldsSendNothing()
}//end class
