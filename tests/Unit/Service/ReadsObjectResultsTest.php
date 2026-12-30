<?php

/**
 * What the object result reader returns for each shape an ObjectService call can answer with.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of a shared reader, no requirement of its own.
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\Planninq\Service\ReadsObjectResults;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The two readers of the ReadsObjectResults trait, called through a small host class.
 */
#[CoversClass(ReadsObjectResults::class)]
class ReadsObjectResultsTest extends TestCase {

	/**
	 * A host class that exposes the trait's private readers.
	 *
	 * @return object The host.
	 */
	private function host(): object {
		return new class {
			use ReadsObjectResults;

			/**
			 * Rows of an answer.
			 *
			 * @param mixed $results The raw answer.
			 *
			 * @return array The rows.
			 */
			public function rows(mixed $results): array {
				return $this->normaliseResults(results: $results);
			}

			/**
			 * Data of a row.
			 *
			 * @param mixed $row The row.
			 *
			 * @return array The data.
			 */
			public function data(mixed $row): array {
				return $this->extractData(row: $row);
			}
		};
	}//end host()

	/**
	 * Every shape of an ObjectService answer and the list of rows it becomes.
	 *
	 * @return array<string, array{0: mixed, 1: array}> Answer and expected rows.
	 */
	public static function answers(): array {
		return [
			'paginated answer gives its results' => [['results' => [['a' => 1], ['a' => 2]], 'total' => 2], [['a' => 1], ['a' => 2]]],
			'plain list stays as it is'          => [[['a' => 1]], [['a' => 1]]],
			'empty list stays empty'             => [[], []],
			'null gives no rows'                 => [null, []],
			'a string gives no rows'             => ['x', []],
		];
	}//end answers()

	/**
	 * An answer becomes a plain list of rows.
	 *
	 * @param mixed $answer   The raw answer.
	 * @param array $expected The rows.
	 *
	 * @return void
	 */
	#[DataProvider('answers')]
	public function testAnAnswerBecomesAListOfRows(mixed $answer, array $expected): void {
		$this->assertSame(expected: $expected, actual: $this->host()->rows(results: $answer));
	}//end testAnAnswerBecomesAListOfRows()

	/**
	 * A row that is an entity gives its object, a plain array gives itself, anything else gives nothing.
	 *
	 * @return void
	 */
	public function testARowGivesItsData(): void {
		$entity = new class {

			/**
			 * The entity's data.
			 *
			 * @return array The data.
			 */
			public function getObject(): array {
				return ['title' => 'Sprint'];
			}
		};
		$host = $this->host();

		$this->assertSame(expected: ['title' => 'Sprint'], actual: $host->data(row: $entity));
		$this->assertSame(expected: ['title' => 'Plan'], actual: $host->data(row: ['title' => 'Plan']));
		$this->assertSame(expected: [], actual: $host->data(row: new \stdClass()));
		$this->assertSame(expected: [], actual: $host->data(row: 'text'));
	}//end testARowGivesItsData()
}//end class
