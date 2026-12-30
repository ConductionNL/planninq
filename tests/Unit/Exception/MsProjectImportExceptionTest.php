<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace Unit\Exception;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\Planninq\Exception\MsProjectImportException;
use PHPUnit\Framework\TestCase;

/**
 * The plan import failure names why a file was refused.
 */
class MsProjectImportExceptionTest extends TestCase {
	/**
	 * It Keeps The Reason And The Message.
	 *
	 * @return void
	 */
	public function testItKeepsTheReasonAndTheMessage(): void {
		$exception = new MsProjectImportException(reason: MsProjectImportException::TOO_LARGE, message: 'The file is too large.');

		$this->assertSame('tooLarge', $exception->getReason());
		$this->assertSame('The file is too large.', $exception->getMessage());
		$this->assertInstanceOf(\RuntimeException::class, $exception);
	}

	/**
	 * The Reasons Are Distinct.
	 *
	 * @return void
	 */
	public function testTheReasonsAreDistinct(): void {
		$reasons = [
			MsProjectImportException::MPP,
			MsProjectImportException::UNSAFE,
			MsProjectImportException::TOO_LARGE,
			MsProjectImportException::TOO_MANY_TASKS,
			MsProjectImportException::NOT_A_PLAN,
		];

		$this->assertSame($reasons, array_values(array_unique($reasons)));
	}
}
