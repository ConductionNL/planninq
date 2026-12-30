<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace Unit\Exception;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\Planninq\Exception\CaseHandoverException;
use PHPUnit\Framework\TestCase;

/**
 * The case hand-over failure carries a machine-readable reason next to its message.
 */
class CaseHandoverExceptionTest extends TestCase {
	/**
	 * It Keeps The Reason And The Message.
	 *
	 * @return void
	 */
	public function testItKeepsTheReasonAndTheMessage(): void {
		$exception = new CaseHandoverException(reason: CaseHandoverException::NO_CASE, message: 'The task has no case.');

		$this->assertSame('noCase', $exception->getReason());
		$this->assertSame('The task has no case.', $exception->getMessage());
		$this->assertInstanceOf(\RuntimeException::class, $exception);
	}

	/**
	 * The Reasons Are Distinct.
	 *
	 * @return void
	 */
	public function testTheReasonsAreDistinct(): void {
		$reasons = [CaseHandoverException::NO_CASE_APP, CaseHandoverException::NO_CASE, CaseHandoverException::CASE_NOT_FOUND];

		$this->assertSame($reasons, array_values(array_unique($reasons)));
	}
}
