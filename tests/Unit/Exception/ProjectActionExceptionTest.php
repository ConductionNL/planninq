<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace Unit\Exception;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\Planninq\Exception\ProjectActionException;
use PHPUnit\Framework\TestCase;

/**
 * A refused project action carries the reason and the HTTP status the controller answers with.
 */
class ProjectActionExceptionTest extends TestCase {
	/**
	 * It Keeps Reason Status And Message.
	 *
	 * @return void
	 */
	public function testItKeepsReasonStatusAndMessage(): void {
		$exception = new ProjectActionException(reason: 'forbidden', status: 403, message: 'Not a member.');

		$this->assertSame('forbidden', $exception->getReason());
		$this->assertSame(403, $exception->getStatus());
		$this->assertSame('Not a member.', $exception->getMessage());
		$this->assertInstanceOf(\RuntimeException::class, $exception);
	}
}
